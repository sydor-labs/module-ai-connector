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
 * Gemini structured answers through the generateContent API.
 */
class GeminiClient implements AiClientInterface
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private const MODELS_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200';

    private const MAX_TOKENS = 4096;

    /**
     * Only Gemini models are offered: the listing also carries Gemma, which does not
     * accept a response schema.
     */
    private const PREFIX = 'gemini-';

    /**
     * Gemini variants built for something other than answering in text.
     */
    private const EXCLUDED = ['embedding', 'imagen', 'image', 'tts', 'audio', 'live', 'transcribe', 'computer-use'];

    /**
     * Keywords Gemini's schema dialect does not accept. Its schema is OpenAPI-derived
     * rather than JSON Schema, so anything outside that subset is rejected outright.
     */
    private const UNSUPPORTED = ['additionalProperties', '$schema', 'const'];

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
        $url = $this->getEndpoint($model);

        $response = $this->transport->post($url, $this->getHeaders(), [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
            'generationConfig' => [
                'maxOutputTokens' => self::MAX_TOKENS,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->translate($schema),
            ],
        ], $trace, $timeoutSeconds);

        $usage = $response['usageMetadata'] ?? [];

        return $this->answerFactory->create([
            'payload' => $this->extract($response),
            'model' => $model,
            'requestTokens' => isset($usage['promptTokenCount']) ? (int)$usage['promptTokenCount'] : null,
            'responseTokens' => isset($usage['candidatesTokenCount'])
                ? (int)$usage['candidatesTokenCount']
                : null,
            'thinkingTokens' => isset($usage['thoughtsTokenCount']) ? (int)$usage['thoughtsTokenCount'] : null,
        ]);
    }

    private function getEndpoint(string $model): string
    {
        return sprintf(self::ENDPOINT, rawurlencode($model));
    }

    /**
     * The key travels in a header rather than the query string, so it never appears in
     * a logged URL.
     *
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return ['x-goog-api-key' => $this->config->getApiKey(Provider::GEMINI)];
    }

    /**
     * Rewrites the schema into the subset Gemini accepts.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function translate(array $schema): array
    {
        foreach (self::UNSUPPORTED as $keyword) {
            unset($schema[$keyword]);
        }

        // A nullable field is a type union elsewhere and a flag here.
        if (isset($schema['type']) && is_array($schema['type'])) {
            $types = array_values(array_filter($schema['type'], static function ($type): bool {
                return $type !== 'null';
            }));

            $schema['type'] = $types[0] ?? 'string';
            $schema['nullable'] = true;
        }

        if (isset($schema['properties']) && is_array($schema['properties'])) {
            foreach ($schema['properties'] as $name => $property) {
                $schema['properties'][$name] = $this->translate($property);
            }
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = $this->translate($schema['items']);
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
            foreach ($page['models'] ?? [] as $model) {
                $id = str_replace('models/', '', (string)($model['name'] ?? ''));
                $methods = $model['supportedGenerationMethods'] ?? [];

                if (in_array('generateContent', $methods, true) && !$this->isExcluded($id)) {
                    $models[$id] = (string)($model['displayName'] ?? $id);
                }
            }

            $token = (string)($page['nextPageToken'] ?? '');
            $nextUrl = self::MODELS_ENDPOINT . '&pageToken=' . rawurlencode($token);
            if ($token === '' || $nextUrl === $url) {
                break;
            }
            $url = $nextUrl;
        } while (true);

        return $models;
    }

    /**
     * Whether the model is of a kind this module cannot use.
     */
    private function isExcluded(string $id): bool
    {
        if (strpos($id, self::PREFIX) !== 0) {
            return true;
        }

        foreach (self::EXCLUDED as $term) {
            if (strpos($id, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     * @throws AiException
     */
    private function extract(array $response): array
    {
        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (!is_string($text)) {
            $reason = $response['candidates'][0]['finishReason'] ?? '';

            throw new AiException(
                $reason === ''
                    ? __('Gemini answered without any content.')
                    : __('Gemini stopped early: %1', $reason)
            );
        }

        $decoded = json_decode($text, true);

        if (!is_array($decoded)) {
            throw new AiException(__('Gemini answered with something that was not the requested JSON.'));
        }

        return $decoded;
    }
}
