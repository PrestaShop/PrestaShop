<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Exception;

/**
 * Provides a translated error message that can be displayed to the user.
 */
interface TranslatedErrorInterface
{
    /**
     * Get the translated error, if one is available.
     */
    public function getTranslatedError(): ?string;

    /**
     * Set the translated error and return the exception.
     */
    public function setTranslatedError(string $translatedError): static;
}
