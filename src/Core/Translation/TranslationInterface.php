<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Translation;

/**
 * Interface TranslationInterface defines a translation object (id, key, translation, domain)
 */
interface TranslationInterface
{
    /**
     * Database id
     */
    public function getId(): int;

    /**
     * The translation key (wording)
     */
    public function getKey(): string;

    /**
     * The translated string (message)
     */
    public function getTranslation(): string;

    /**
     * The translation domain name
     */
    public function getDomain(): string;
}
