<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Api;

use Sydor\AiConnector\Api\Data\AnswerInterface;
use Sydor\AiConnector\Model\Client\RequestTrace;

/**
 * Access to a provider's structured answers and model catalog.
 */
interface AiClientInterface
{
    /**
     * @param array<string, mixed> $schema The shape the answer must take.
     * @param RequestTrace $trace Filled with what the requests took, failed ones included.
     * @param string $model The model ID supplied by the calling module.
     * @param int|null $timeoutSeconds Timeout per API attempt, or null for the transport default.
     * @throws \Sydor\AiConnector\Exception\AiException
     */
    public function ask(
        string $system,
        string $user,
        array $schema,
        RequestTrace $trace,
        string $model,
        ?int $timeoutSeconds = null
    ): AnswerInterface;

    /**
     * The models this provider currently offers, as id => label.
     *
     * @return array<string, string>
     * @throws \Sydor\AiConnector\Exception\AiException
     */
    public function listModels(): array;
}
