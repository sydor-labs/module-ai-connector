<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model\Client;

/**
 * What asking a model took: the time spent in requests and how many were retries.
 *
 * Filled as the requests are made, so it still holds what was spent when one fails.
 */
class RequestTrace
{
    /**
     * @var int
     */
    private $requests = 0;

    /**
     * @var int
     */
    private $elapsedNs = 0;

    /**
     * @var int
     */
    private $retries = 0;

    public function addRequest(int $elapsedNs): void
    {
        $this->requests++;
        $this->elapsedNs += $elapsedNs;
    }

    public function addRetry(): void
    {
        $this->retries++;
    }

    /**
     * Time spent in requests, retries included and the waits between them not, or null
     * when none was made.
     */
    public function getModelTimeMs(): ?int
    {
        return $this->requests === 0 ? null : intdiv($this->elapsedNs, 1000000);
    }

    public function getRetries(): int
    {
        return $this->retries;
    }
}
