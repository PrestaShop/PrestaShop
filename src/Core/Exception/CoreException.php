<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Exception;

use Exception;

/**
 * Base class for PrestaShop core exceptions
 */
class CoreException extends Exception implements TranslatedErrorInterface
{
    private ?string $translatedError = null;

    public function getTranslatedError(): ?string
    {
        return $this->translatedError;
    }

    public function setTranslatedError(string $translatedError): static
    {
        $this->translatedError = $translatedError;

        return $this;
    }
}
