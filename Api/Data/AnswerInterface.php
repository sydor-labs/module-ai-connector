<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Api\Data;

/**
 * What a provider returned, in the one shape the modules asking reads.
 */
interface AnswerInterface
{
    /**
     * The decoded answer, still as the provider gave it.
     *
     * @return array<string, mixed>
     */
    public function getPayload(): array;

    public function getModel(): string;

    public function getRequestTokens(): ?int;

    public function getResponseTokens(): ?int;

    public function getThinkingTokens(): ?int;
}
