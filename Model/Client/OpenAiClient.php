<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model\Client;

use Sydor\AiConnector\Api\AiClientInterface;
use Sydor\AiConnector\Api\Data\AnswerInterface;
use Sydor\AiConnector\Exception\AiException;
use Sydor\AiConnector\Model\AnswerFactory;
use Sydor\AiConnector\Model\Config;
use Sydor\AiConnector\Model\Source\Provider;

/**
 * OpenAI structured answers through the Responses API.
 */
class OpenAiClient implements AiClientInterface
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    private const MODELS_ENDPOINT = 'https://api.openai.com/v1/models';

    private const MAX_OUTPUT_TOKENS = 16000;

    /**
     * Families that answer text through the Responses API.
     */
    private const PREFIXES = ['gpt-', 'o1', 'o3', 'o4', 'o5'];

    /**
     * Variants built for something other than answering in text.
     */
    private const EXCLUDED = [
        'audio', 'realtime', 'image', 'tts', 'transcribe', 'embedding', 'moderation', 'search', 'instruct', 'codex',
    ];

    /**
     * @var HttpTransport
     */
    private $transport;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var AnswerFactory
     */
    private $answerFactory;

    public function __construct(
        HttpTransport $transport,
        Config $config,
        AnswerFactory $answerFactory
    ) {
        $this->transport = $transport;
        $this->config = $config;
        $this->answerFactory = $answerFactory;
    }

    /**
     * @inheritDoc
     */
    public function ask(
        string $system,
        string $user,
        array $schema,
        RequestTrace $trace,
        string $model,
        ?int $timeoutSeconds = null
    ): AnswerInterface {
        $response = $this->transport->post(self::ENDPOINT, $this->getHeaders(), [
            'model' => $model,
            'instructions' => $system,
            'input' => $user,
            'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
            // Not strict: strict mode demands every property be required, which the
            // shared schemas do not promise.
            'text' => [
                'format' => ['type' => 'json_schema', 'name' => 'answer', 'schema' => $schema, 'strict' => false],
            ],
            'store' => false,
        ], $trace, $timeoutSeconds);

        $this->assertComplete($response);
        $decoded = json_decode($this->readText($response), true);

        if (!is_array($decoded)) {
            throw new AiException(__('OpenAI answered with something that was not the requested JSON.'));
        }

        $usage = $response['usage'] ?? [];

        return $this->answerFactory->create([
            'payload' => $decoded,
            'model' => (string)($response['model'] ?? $model),
            'requestTokens' => isset($usage['input_tokens']) ? (int)$usage['input_tokens'] : null,
            'responseTokens' => isset($usage['output_tokens']) ? (int)$usage['output_tokens'] : null,
            'thinkingTokens' => isset($usage['output_tokens_details']['reasoning_tokens'])
                ? (int)$usage['output_tokens_details']['reasoning_tokens']
                : null,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function listModels(): array
    {
        $models = [];

        foreach ($this->transport->get(self::MODELS_ENDPOINT, $this->getHeaders())['data'] ?? [] as $model) {
            $id = (string)($model['id'] ?? '');

            if ($id !== '' && $this->isTextModel($id)) {
                $models[$id] = $id;
            }
        }

        krsort($models, SORT_NATURAL);

        return $models;
    }

    private function isTextModel(string $id): bool
    {
        $known = false;

        foreach (self::PREFIXES as $prefix) {
            $known = $known || strpos($id, $prefix) === 0;
        }

        if (!$known) {
            return false;
        }

        foreach (self::EXCLUDED as $term) {
            if (strpos($id, $term) !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function readText(array $response): string
    {
        $text = '';

        foreach ($response['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string)($part['text'] ?? '');
                } elseif (($part['type'] ?? '') === 'refusal') {
                    throw new AiException(__('OpenAI declined the request: %1', (string)($part['refusal'] ?? '')));
                }
            }
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $response
     * @throws AiException
     */
    private function assertComplete(array $response): void
    {
        $status = (string)($response['status'] ?? 'completed');

        if ($status === 'completed') {
            return;
        }

        $reason = (string)($response['incomplete_details']['reason'] ?? $response['error']['message'] ?? $status);

        throw new AiException(__('OpenAI did not finish the answer: %1', $reason));
    }

    /**
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->config->getApiKey(Provider::OPENAI)];
    }
}
