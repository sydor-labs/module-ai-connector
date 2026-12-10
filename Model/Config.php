<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Sydor\AiConnector\Model\Source\Provider;

/**
 * Credentials for the shared AI provider clients.
 */
class Config
{
    private const XML_PATH_API_KEY = 'ai_connector/%s/api_key';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    private $encryptor;

    /**
     * @var Provider
     */
    private $provider;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        Provider $provider
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->provider = $provider;
    }

    /**
     * The key for a provider, decrypted. Empty when none is stored.
     */
    public function getApiKey(string $provider): string
    {
        $stored = $this->getStoredApiKey($provider);

        return $stored === '' ? '' : trim((string)$this->encryptor->decrypt($stored));
    }

    /**
     * The key as saved, still encrypted: enough to tell whether one is set.
     */
    public function getStoredApiKey(string $provider): string
    {
        return trim((string)$this->scopeConfig->getValue(sprintf(self::XML_PATH_API_KEY, $provider)));
    }

    public function isConfigured(string $provider): bool
    {
        return $this->getMissingSettings($provider) === [];
    }

    /**
     * @return string[] Human-readable names of what is missing.
     */
    public function getMissingSettings(string $provider): array
    {
        $label = (string)$this->provider->getLabel($provider);
        $missing = [];

        if ($this->getStoredApiKey($provider) === '') {
            $missing[] = (string)__('%1 API Key', $label);
        }

        return $missing;
    }

    /**
     * Providers with everything they need, in the order they are listed.
     *
     * @return string[]
     */
    public function getConfiguredProviders(): array
    {
        return array_values(array_filter($this->provider->getCodes(), [$this, 'isConfigured']));
    }
}
