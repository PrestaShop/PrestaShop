<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Translation;

use Symfony\Component\Translation\Exception\NotFoundResourceException;

/**
 * Trait TranslatorLanguageTrait used to check if a language has been loaded and reset a language
 */
trait TranslatorLanguageTrait
{
    /** @var array<string, bool> Locales that must be rebuilt from their registered resources */
    private array $invalidatedLocales = [];

    protected function loadCatalogue(string $locale): void
    {
        if (isset($this->invalidatedLocales[$locale])) {
            // A language pack can change during the request, before the deferred Symfony cache clear.
            // Rebuild this catalogue without reading its previously compiled cache.
            $this->initializeCatalogue($locale);
            unset($this->invalidatedLocales[$locale]);

            return;
        }

        parent::loadCatalogue($locale);
    }

    /**
     * The "db" loader returns the translations of every domain at once, so they are merged once
     * the catalogue is built instead of being registered as one resource per domain, which ran
     * the same query once per domain.
     */
    protected function addDatabaseTranslations(string $locale): void
    {
        $databaseLoader = $this->getLoaders()['db'] ?? null;
        if (null === $databaseLoader) {
            return;
        }

        // A catalogue without any file resource was not loaded for this locale (Context::getTranslatorFromLocale()
        // probes a new translator, trans() may target another locale): it must stay empty, not be cached DB-only
        if ([] === $this->catalogues[$locale]->getResources()) {
            return;
        }

        try {
            $this->catalogues[$locale]->addCatalogue($databaseLoader->load($locale . '.db', $locale));
        } catch (NotFoundResourceException) {
            // Locale without a language in database, like a fallback locale or the installer one
        }
    }

    /**
     * @param string $locale Locale code for the catalogue to check if loaded
     *
     * @return bool
     */
    public function isLanguageLoaded($locale)
    {
        return !empty($this->catalogues[$locale]);
    }

    /**
     * @param string $locale Locale code for the catalogue to be cleared
     */
    public function clearLanguage($locale)
    {
        unset($this->catalogues[$locale]);
    }

    /**
     * Rebuilds the catalogue from registered resources on its next access.
     */
    public function reloadLanguage(string $locale): void
    {
        $this->clearLanguage($locale);
        $this->invalidatedLocales[$locale] = true;
    }
}
