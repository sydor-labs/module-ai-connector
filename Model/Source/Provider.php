<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * The AI services modules can be configured to ask.
 */
class Provider implements OptionSourceInterface
{
    public const GEMINI = 'gemini';

    public const CLAUDE = 'claude';

    public const OPENAI = 'openai';

    public const PERPLEXITY = 'perplexity';

    /**
     * @return array<string, Phrase>
     */
    public function getLabels(): array
    {
        return [
            self::GEMINI => __('Google (Gemini)'),
            self::CLAUDE => __('Anthropic (Claude)'),
            self::OPENAI => __('OpenAI (GPT)'),
            self::PERPLEXITY => __('Perplexity'),
        ];
    }

    public function getLabel(string $provider): Phrase
    {
        return $this->getLabels()[$provider] ?? __('Unknown (%1)', $provider);
    }

    /**
     * @return string[]
     */
    public function getCodes(): array
    {
        return array_keys($this->getLabels());
    }

    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        $options = [];

        foreach ($this->getLabels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
