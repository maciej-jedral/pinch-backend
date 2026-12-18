<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Groq;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Groq's OpenAI-compatible API, shared by every context's Groq adapters: the key, the timeouts, and its
 * failures as GroqUnavailable or GroqBusy, which each adapter maps to its own port's exceptions. Nothing
 * from Groq's answer reaches an exception message shown to clients.
 */
final readonly class GroqApi
{
    private const string BASE_URL = 'https://api.groq.com/openai/v1/';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(GROQ_API_KEY)%')]
        private string $apiKey,
    ) {}

    /**
     * @param array<string, mixed> $options HttpClient options: json, or headers and body
     *
     * @return array<mixed> the decoded JSON answer
     *
     * @throws GroqUnavailable without a key, on a failure or an answer that isn't JSON
     * @throws GroqBusy        when Groq refuses for its rate limit
     */
    public function post(string $path, array $options): array
    {
        if ('' === $this->apiKey) {
            throw new GroqUnavailable('GROQ_API_KEY is not set.');
        }

        try {
            $response = $this->httpClient->request('POST', self::BASE_URL . $path, [
                'auth_bearer' => $this->apiKey,
                'timeout' => 15,
                'max_duration' => 30,
            ] + $options);
            $status = $response->getStatusCode();
            if (429 === $status) {
                throw new GroqBusy('Groq is rate limiting.');
            }
            if ($status >= 300) {
                // For the log only: the controller never shows an exception message to a client.
                throw new GroqUnavailable(\sprintf('Groq answered %d to %s: %s', $status, $path, mb_substr($response->getContent(false), 0, 300)));
            }

            return $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new GroqUnavailable(\sprintf('Groq failed on %s: %s', $path, $e->getMessage()), previous: $e);
        }
    }
}
