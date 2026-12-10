<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Model\Client;

use Sydor\AiConnector\Api\AiClientInterface;
use Sydor\AiConnector\Exception\AiException;

/**
 * The client for a provider code.
 */
class ClientPool
{
    /**
     * @var AiClientInterface[]
     */
    private $clients;

    /**
     * @param AiClientInterface[] $clients Keyed by provider.
     */
    public function __construct(array $clients = [])
    {
        $this->clients = $clients;
    }

    /**
     * @throws AiException When the provider has no client.
     */
    public function get(string $provider): AiClientInterface
    {
        if (!isset($this->clients[$provider])) {
            throw new AiException(__('No AI client is registered for %1.', $provider));
        }

        return $this->clients[$provider];
    }

    public function has(string $provider): bool
    {
        return isset($this->clients[$provider]);
    }
}
