<?php

declare(strict_types=1);

namespace App\Assistant\UI\Http;

use App\Assistant\Application\AskChef;
use App\Assistant\Application\Audio;
use App\Assistant\Application\Caller;
use App\Assistant\Application\ChefBusy;
use App\Assistant\Application\ChefUnavailable;
use App\Assistant\Application\ChefUsagePolicy;
use App\Assistant\Domain\Action;
use App\Assistant\Domain\ChefReply;
use App\Assistant\Domain\SearchMeals;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Ask the chef: a recording (multipart, field "audio") or JSON {"text": "…"}; answered with a Chef Reply. */
#[Route('/api')]
final class ChefController
{
    private const int MAX_AUDIO_BYTES = 1024 * 1024;
    private const int MAX_TEXT_LENGTH = 200;
    private const array AUDIO_TYPES = ['audio/webm', 'video/webm', 'audio/mp4', 'video/mp4', 'audio/x-m4a'];

    #[Route('/chef', name: 'app_chef_ask', methods: ['POST'])]
    public function ask(Request $request, ChefUsagePolicy $policy, AskChef $askChef, ?LoggerInterface $logger = null): JsonResponse
    {
        $ask = self::readAsk($request);
        if ($ask instanceof JsonResponse) {
            return $ask;
        }

        if (!$policy->allow(new Caller($request->getClientIp() ?? 'unknown'))) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            return new JsonResponse(self::view($askChef($ask)));
        } catch (ChefBusy) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        } catch (ChefUnavailable $e) {
            $logger?->warning('The chef is unavailable: {reason}', ['reason' => $e->getMessage()]);

            return self::error('The chef is unavailable.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /** The Ask in the request, or the error response for a request that isn't one. */
    private static function readAsk(Request $request): Audio|string|JsonResponse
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

            return self::badRequest();
        }

        if ('json' === $request->getContentTypeFormat()) {
            $body = json_decode($request->getContent(), true);
            $text = \is_array($body) ? ($body['text'] ?? null) : null;
            if (\is_string($text)) {
                $text = trim($text);
                $length = mb_strlen($text);
                if ($length >= 1 && $length <= self::MAX_TEXT_LENGTH) {
                    return $text;
                }
            }
        }

        return self::badRequest();
    }

    /** @return array{heard: string, actions: list<array<string, mixed>>, message: ?string} */
    private static function view(ChefReply $reply): array
    {
        return [
            'heard' => $reply->heard(),
            'actions' => array_values(array_filter(array_map(self::action(...), $reply->actions()))),
            'message' => $reply->message(),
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

    private static function badRequest(): JsonResponse
    {
        return self::error('Send an audio file or a text of 1 to 200 characters.', Response::HTTP_BAD_REQUEST);
    }

    private static function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
