<?php
declare(strict_types=1);

namespace Sydor\AiConnector\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * A request to a provider that could not be completed or understood.
 */
class AiException extends LocalizedException
{
}
