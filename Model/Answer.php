<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model;

use Sydor\AiConnector\Api\Data\AnswerInterface;

/**
 * @see AnswerInterface
 */
class Answer implements AnswerInterface
{
    /**
     * @var array<string, mixed>
     */
    private $payload;

    /**
     * @var string
     */
    private $model;

    /**
     * @var int|null
     */
    private $requestTokens;

    /**
     * @var int|null
     */
    private $responseTokens;

    /**
     * @var int|null
     */
    private $thinkingTokens;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        array $payload,
        string $model,
        ?int $requestTokens = null,
        ?int $responseTokens = null,
        ?int $thinkingTokens = null
    ) {
        $this->payload = $payload;
        $this->model = $model;
        $this->requestTokens = $requestTokens;
        $this->responseTokens = $responseTokens;
        $this->thinkingTokens = $thinkingTokens;
    }

    /**
     * @inheritDoc
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getRequestTokens(): ?int
    {
        return $this->requestTokens;
    }

    public function getResponseTokens(): ?int
    {
        return $this->responseTokens;
    }

    public function getThinkingTokens(): ?int
    {
        return $this->thinkingTokens;
    }
}
