<?php

declare(strict_types=1);

namespace App\Assistant\UI\Http;

use App\Assistant\Application\AskChef;
use App\Assistant\Application\AskChefAboutMeal;
use App\Assistant\Application\Audio;
use App\Assistant\Application\Caller;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\ChefUsagePolicy;
use App\Assistant\Application\DraftMeal;
use App\Assistant\Application\MealNotFound;
use App\Assistant\Domain\Action;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\Exchange;
use App\Assistant\Domain\InvalidMealDraft;
use App\Assistant\Domain\SearchMeals;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ask the chef: a recording (multipart, field "audio") or JSON {"text": "…"}; answered with a Chef Reply.
 * With a "mealId" (and the Conversation so far as "history"; in multipart a JSON string) the Ask is about
 * that Meal and is answered in words; without one it searches Meals. At /chef/meal-draft the Ask fills or
 * changes the Meal Draft sent with it ("draft"; in multipart a JSON string), answered with the whole draft.
 */
#[Route('/api')]
final class ChefController
{
    private const int MAX_AUDIO_BYTES = 1024 * 1024;
    private const int MAX_TEXT_LENGTH = 200;
    private const array AUDIO_TYPES = ['audio/webm', 'video/webm', 'audio/mp4', 'video/mp4', 'audio/x-m4a'];
    private const int MAX_EXCHANGES = 20;
    private const int MAX_EXCHANGE_LENGTH = 1000;
    /** A whole recipe may be pasted into an empty draft; a change to a filled one is short. */
    private const int MAX_RECIPE_LENGTH = 4000;
    private const int MAX_CHANGE_LENGTH = 300;

    #[Route('/chef', name: 'app_chef_ask', methods: ['POST'])]
    public function ask(Request $request, ChefUsagePolicy $policy, AskChef $askChef, AskChefAboutMeal $askChefAboutMeal, ?LoggerInterface $logger = null): JsonResponse
    {
        $ask = self::readAsk($request, self::MAX_TEXT_LENGTH);
        if ($ask instanceof JsonResponse) {
            return $ask;
        }
        $about = self::readMeal($request);
        if ($about instanceof JsonResponse) {
            return $about;
        }

        if (!$policy->allow(new Caller($request->getClientIp() ?? 'unknown'))) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $reply = null === $about ? $askChef($ask) : $askChefAboutMeal($about['mealId'], $ask, $about['conversation']);

            return new JsonResponse(self::view($reply));
        } catch (MealNotFound) {
            return self::error('No Meal has this id.', Response::HTTP_NOT_FOUND);
        } catch (ChefBusy) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        } catch (ChefUnavailable $e) {
            $logger?->warning('The chef is unavailable: {reason}', ['reason' => $e->getMessage()]);

            return self::error('The chef is unavailable.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    #[Route('/chef/meal-draft', name: 'app_chef_meal_draft', methods: ['POST'])]
    public function draft(Request $request, ChefUsagePolicy $policy, DraftMeal $draftMeal, ?LoggerInterface $logger = null): JsonResponse
    {
        try {
            if ('json' === $request->getContentTypeFormat()) {
                $body = json_decode($request->getContent(), true);
                $draft = MealDraftJson::read(\is_array($body) ? ($body['draft'] ?? null) : null);
            } else {
                $draft = MealDraftJson::read(json_decode((string) $request->request->get('draft'), true));
            }
        } catch (InvalidMealDraft $e) {
            return self::error($e->getMessage(), Response::HTTP_BAD_REQUEST);
        }
        $ask = self::readAsk($request, $draft->isEmpty() ? self::MAX_RECIPE_LENGTH : self::MAX_CHANGE_LENGTH);
        if ($ask instanceof JsonResponse) {
            return $ask;
        }

        if (!$policy->allow(new Caller($request->getClientIp() ?? 'unknown'))) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            return new JsonResponse(MealDraftJson::reply($draftMeal($ask, $draft)));
        } catch (ChefBusy) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        } catch (ChefUnavailable $e) {
            $logger?->warning('The chef is unavailable: {reason}', ['reason' => $e->getMessage()]);

            return self::error('The chef is unavailable.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /** The Ask in the request, or the error response for a request that isn't one. */
    private static function readAsk(Request $request, int $maxTextLength): Audio|string|JsonResponse
    {
        $audio = $request->files->get('audio');
        if ($audio instanceof UploadedFile) {
            if (\in_array($audio->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)
                || ($audio->isValid() && $audio->getSize() > self::MAX_AUDIO_BYTES)) {
                return self::error('The recording is too long.', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
            }
            $type = strtolower(trim(explode(';', $audio->getClientMimeType())[0]));
            if ($audio->isValid() && \in_array($type, self::AUDIO_TYPES, true)) {
                return new Audio((string) file_get_contents($audio->getPathname()), $audio->getClientMimeType());
            }

            return self::badRequest($maxTextLength);
        }

        if ('json' === $request->getContentTypeFormat()) {
            $body = json_decode($request->getContent(), true);
            $text = \is_array($body) ? ($body['text'] ?? null) : null;
            if (\is_string($text)) {
                $text = trim($text);
                $length = mb_strlen($text);
                if ($length >= 1 && $length <= $maxTextLength) {
                    return $text;
                }
            }
        }

        return self::badRequest($maxTextLength);
    }

    /**
     * The Meal the Ask is about and the Conversation so far; null for a search; the error response for
     * fields that aren't valid.
     *
     * @return array{mealId: string, conversation: list<Exchange>}|JsonResponse|null
     */
    private static function readMeal(Request $request): array|JsonResponse|null
    {
        if ('json' === $request->getContentTypeFormat()) {
            $body = json_decode($request->getContent(), true);
            $mealId = \is_array($body) ? ($body['mealId'] ?? null) : null;
            $history = \is_array($body) ? ($body['history'] ?? []) : [];
        } else {
            $mealId = $request->request->get('mealId');
            $history = $request->request->get('history');
            $history = null === $history ? [] : json_decode((string) $history, true);
        }

        if (null === $mealId) {
            return null;
        }
        if (!\is_string($mealId) || '' === $mealId || !\is_array($history) || !array_is_list($history) || \count($history) > self::MAX_EXCHANGES) {
            return self::badMeal();
        }

        $conversation = [];
        foreach ($history as $exchange) {
            $heard = \is_array($exchange) ? ($exchange['heard'] ?? null) : null;
            $message = \is_array($exchange) ? ($exchange['message'] ?? null) : null;
            if (!\is_string($heard) || !\is_string($message)
                || mb_strlen($heard) > self::MAX_EXCHANGE_LENGTH || mb_strlen($message) > self::MAX_EXCHANGE_LENGTH) {
                return self::badMeal();
            }
            $conversation[] = new Exchange($heard, $message);
        }

        return ['mealId' => $mealId, 'conversation' => $conversation];
    }

    /** @return array{heard: string, actions: list<array<string, mixed>>, message: ?string, language: ?string} */
    private static function view(ChefReply $reply): array
    {
        return [
            'heard' => $reply->heard(),
            'actions' => array_values(array_filter(array_map(self::action(...), $reply->actions()))),
            'message' => $reply->message(),
            'language' => $reply->language(),
        ];
    }

    /** @return ?array<string, mixed> null for an Action this endpoint doesn't know how to show */
    private static function action(Action $action): ?array
    {
        return match (true) {
            $action instanceof SearchMeals => ['type' => 'searchMeals', 'mealIds' => $action->mealIds()],
            default => null,
        };
    }

    private static function badRequest(int $maxTextLength): JsonResponse
    {
        return self::error(\sprintf('Send an audio file or a text of 1 to %d characters.', $maxTextLength), Response::HTTP_BAD_REQUEST);
    }

    private static function badMeal(): JsonResponse
    {
        return self::error('Send a Meal id and at most 20 earlier exchanges (heard, message) of up to 1000 characters each.', Response::HTTP_BAD_REQUEST);
    }

    private static function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
