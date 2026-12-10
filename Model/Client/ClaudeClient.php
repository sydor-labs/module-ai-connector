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
 * Claude structured answers through the Messages API.
 */
class ClaudeClient implements AiClientInterface
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    private const MODELS_ENDPOINT = 'https://api.anthropic.com/v1/models?limit=1000';

    private const API_VERSION = '2023-06-01';

    /**
     * Thinking is spent from the same allowance as the answer, so it is set well above
     * what the analysis alone needs.
     */
    private const MAX_TOKENS = 16000;

    /**
     * Schema keywords structured outputs reject; callers validate them on the answer instead.
     */
    private const UNSUPPORTED_KEYWORDS = [
        'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf',
        'minLength', 'maxLength', 'maxItems', 'uniqueItems', '$schema',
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
            'max_tokens' => self::MAX_TOKENS,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
            'output_config' => [
                'format' => ['type' => 'json_schema', 'schema' => $this->stripUnsupported($schema)],
            ],
        ], $trace, $timeoutSeconds);

        $usage = $response['usage'] ?? [];

        return $this->answerFactory->create([
            'payload' => $this->extractJson($response),
            'model' => $model,
            'requestTokens' => isset($usage['input_tokens']) ? (int)$usage['input_tokens'] : null,
            // Includes thinking: Claude does not count it separately.
            'responseTokens' => isset($usage['output_tokens']) ? (int)$usage['output_tokens'] : null,
        ]);
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function stripUnsupported(array $schema): array
    {
        foreach (self::UNSUPPORTED_KEYWORDS as $keyword) {
            unset($schema[$keyword]);
        }

        // Only 0 and 1 are accepted as a minimum item count.
        if (isset($schema['minItems']) && $schema['minItems'] > 1) {
            unset($schema['minItems']);
        }

        foreach (['properties', '$defs'] as $container) {
            foreach ((array)($schema[$container] ?? []) as $name => $property) {
                $schema[$container][$name] = $this->stripUnsupported((array)$property);
            }
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = $this->stripUnsupported($schema['items']);
        }

        return $schema;
    }

    /**
     * @inheritDoc
     */
    public function listModels(): array
    {
        $models = [];
        $url = self::MODELS_ENDPOINT;
        $headers = $this->getHeaders();

        do {
            $page = $this->transport->get($url, $headers);
            foreach ($page['data'] ?? [] as $model) {
                $id = (string)($model['id'] ?? '');

                if ($id !== '' && !empty($model['capabilities']['structured_outputs']['supported'])) {
                    $models[$id] = (string)($model['display_name'] ?? $id);
                }
            }

            $cursor = !empty($page['has_more']) ? (string)($page['last_id'] ?? '') : '';
            $nextUrl = self::MODELS_ENDPOINT . '&after_id=' . rawurlencode($cursor);
            if ($cursor === '' || $nextUrl === $url) {
                break;
            }
            $url = $nextUrl;
        } while (true);

        return $models;
    }

    /**
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return [
            'x-api-key' => $this->config->getApiKey(Provider::CLAUDE),
            'anthropic-version' => self::API_VERSION,
        ];
    }

    /**
     * A refused or cut-off answer need not be what was asked for, so it is not read.
     *
     * @param array<string, mixed> $response
     * @throws AiException
     */
    private function assertUsable(array $response): void
    {
        $stopReason = (string)($response['stop_reason'] ?? '');

        if ($stopReason === 'refusal') {
            throw new AiException(
                __('Claude declined the request: %1', (string)($response['stop_details']['explanation'] ?? ''))
            );
        }

        if ($stopReason === 'max_tokens') {
            throw new AiException(__('Claude ran out of tokens before finishing the answer.'));
        }
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     * @throws AiException
     */
    private function extractJson(array $response): array
    {
        $this->assertUsable($response);

        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') !== 'text') {
                continue;
            }

            $decoded = json_decode((string)$block['text'], true);

            if (!is_array($decoded)) {
                throw new AiException(__('Claude answered with something that was not the requested JSON.'));
            }

            return $decoded;
        }

        throw new AiException(__('Claude answered without any content.'));
    }
}
