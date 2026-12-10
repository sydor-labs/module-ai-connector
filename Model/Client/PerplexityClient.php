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
 * Perplexity structured answers through the Agent API.
 */
class PerplexityClient implements AiClientInterface
{
    private const ENDPOINT = 'https://api.perplexity.ai/v1/agent';

    private const MODELS_ENDPOINT = 'https://api.perplexity.ai/v1/models';

    private const MAX_OUTPUT_TOKENS = 8192;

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
        $body = [
            'model' => $model,
            'input' => $user,
            'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
            'tools' => [],
            'store' => false,
            'instructions' => $system,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'answer', 'schema' => $schema],
            ],
        ];

        $response = $this->transport->post(self::ENDPOINT, $this->getHeaders(), $body, $trace, $timeoutSeconds);
        $this->assertComplete($response);
        $decoded = json_decode($this->readText($response), true);

        if (!is_array($decoded)) {
            throw new AiException(__('Perplexity answered with something that was not the requested JSON.'));
        }

        $usage = $response['usage'] ?? [];

        return $this->answerFactory->create([
            'payload' => $decoded,
            'model' => (string)($response['model'] ?? $model),
            'requestTokens' => isset($usage['input_tokens']) ? (int)$usage['input_tokens'] : null,
            'responseTokens' => isset($usage['output_tokens']) ? (int)$usage['output_tokens'] : null,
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

            if ($id !== '') {
                $models[$id] = $id;
            }
        }

        ksort($models, SORT_NATURAL);

        return $models;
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

        if ($status !== 'completed') {
            $reason = (string)($response['error']['message'] ?? $response['incomplete_details']['reason'] ?? $status);

            throw new AiException(__('Perplexity did not finish the answer: %1', $reason));
        }
    }

    /**
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->config->getApiKey(Provider::PERPLEXITY)];
    }
}
