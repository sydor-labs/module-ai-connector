<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model\Client;

use Magento\Framework\HTTP\Client\CurlFactory;
use Sydor\AiConnector\Exception\AiException;

/**
 * One JSON request to a provider, with its failures turned into something readable.
 */
class HttpTransport
{
    /**
     * Long enough for a model to think about a page, short enough not to hang the admin.
     */
    private const TIMEOUT_SECONDS = 120;

    private const GET_TIMEOUT_SECONDS = 15;

    /**
     * Statuses that mean the service was busy rather than the request was wrong.
     */
    private const RETRYABLE = [429, 500, 502, 503, 504, 529];

    /**
     * Attempts past the first.
     */
    private const MAX_RETRIES = 2;

    /**
     * Seconds before the first retry, doubled for each one after. Long enough to leave
     * the minute a per-minute rate limit is counted against.
     */
    private const RETRY_DELAY = 20;

    /**
     * Longest wait a service may ask for before it is easier to fail.
     */
    private const MAX_RETRY_DELAY = 60;

    /**
     * @var CurlFactory
     */
    private $curlFactory;

    public function __construct(CurlFactory $curlFactory)
    {
        $this->curlFactory = $curlFactory;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $body
     * @return array<string, mixed> The decoded response.
     * @throws AiException
     */
    public function post(
        string $url,
        array $headers,
        array $body,
        RequestTrace $trace,
        ?int $timeoutSeconds = null
    ): array {
        $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            throw new AiException(__('The request could not be encoded.'));
        }

        return $this->send($url, $payload, $headers, $trace, $timeoutSeconds ?? self::TIMEOUT_SECONDS);
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, mixed> The decoded response.
     * @throws AiException
     */
    public function get(string $url, array $headers): array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(self::GET_TIMEOUT_SECONDS);

        foreach ($headers as $name => $value) {
            $curl->addHeader($name, $value);
        }

        try {
            $curl->get($url);
        } catch (\Exception $e) {
            throw new AiException(__('Could not reach the service: %1', $e->getMessage()), $e);
        }

        return $this->read($curl->getStatus(), (string)$curl->getBody());
    }

    /**
     * One request, retried while the service reports itself busy.
     *
     * @param array<string, string> $headers
     * @return array<string, mixed>
     * @throws AiException
     */
    private function send(
        string $url,
        string $payload,
        array $headers,
        RequestTrace $trace,
        int $timeoutSeconds,
        int $attempt = 0
    ): array {
        $curl = $this->curlFactory->create();
        $curl->setTimeout($timeoutSeconds);
        $curl->addHeader('Content-Type', 'application/json');

        foreach ($headers as $name => $value) {
            $curl->addHeader($name, $value);
        }

        $startedAt = hrtime(true);

        try {
            $curl->post($url, $payload);
        } catch (\Exception $e) {
            throw new AiException(__('Could not reach the service: %1', $e->getMessage()), $e);
        } finally {
            $trace->addRequest(hrtime(true) - $startedAt);
        }

        $status = $curl->getStatus();
        $body = (string)$curl->getBody();

        if (in_array($status, self::RETRYABLE, true) && $attempt < self::MAX_RETRIES) {
            sleep($this->getRetryDelay($body, $attempt));
            $trace->addRetry();

            return $this->send($url, $payload, $headers, $trace, $timeoutSeconds, $attempt + 1);
        }

        return $this->read($status, $body);
    }

    /**
     * How long to wait before trying again.
     */
    private function getRetryDelay(string $body, int $attempt): int
    {
        $stated = $this->findStatedDelay($body);

        if ($stated !== null) {
            return min($stated, self::MAX_RETRY_DELAY);
        }

        return self::RETRY_DELAY * (2 ** $attempt);
    }

    /**
     * The delay a rate-limited response asks for, in seconds.
     */
    private function findStatedDelay(string $body): ?int
    {
        // Google nests "retryDelay" among the error details, not at a fixed place.
        if (preg_match('/"retryDelay"\s*:\s*"(\d+)(?:\.\d+)?s"/', $body, $matches) !== 1) {
            return null;
        }

        // A stated zero still means "not yet".
        return max(1, (int)$matches[1]);
    }

    /**
     * @return array<string, mixed>
     * @throws AiException
     */
    private function read(int $status, string $body): array
    {
        $decoded = json_decode($body, true);

        if ($status < 200 || $status >= 300) {
            throw new AiException(
                __('The service answered %1: %2', $status, $this->explain($decoded, $body, $status)),
                null,
                $status
            );
        }

        if (!is_array($decoded)) {
            throw new AiException(__('The service answered with something that was not JSON.'));
        }

        return $decoded;
    }

    /**
     * The message out of an error body, whatever the provider calls it.
     *
     * @param mixed $decoded
     */
    private function explain($decoded, string $body, int $status): string
    {
        // Neither status means what it says: a 503 about demand is usually a free-tier
        // request queued behind paid traffic, and 429 can be an empty billing balance.
        if ($status === 503 || $status === 429) {
            $message = $this->readMessage($decoded, $body);
            $advice = stripos($message, 'credit') !== false || stripos($message, 'prepay') !== false
                ? __(
                    'Enabling billing moves the key off the free tier, so a zero balance'
                    . ' stops every request rather than falling back to the free allowance.'
                    . ' Topping up the billing account restores service.'
                )
                : __(
                    'A free-tier key is served after paid traffic and allows only a few'
                    . ' requests a minute, so this is usually the quota rather than an'
                    . ' outage — enabling billing on the key resolves it.'
                );

            return (string)__('%1 %2', $message, $advice);
        }

        return $this->readMessage($decoded, $body);
    }

    /**
     * Whatever the provider put where its error message goes.
     *
     * @param mixed $decoded
     */
    private function readMessage($decoded, string $body): string
    {
        if (is_array($decoded)) {
            // All three nest the message under "error", though Gemini's is the whole
            // response rather than a field of it.
            $message = $decoded['error']['message'] ?? $decoded['message'] ?? null;

            if (is_string($message) && trim($message) !== '') {
                return $message;
            }
        }

        // Nothing recognisable: a prefix of the raw body says more than a blank.
        return mb_substr(trim($body), 0, 200);
    }
}
