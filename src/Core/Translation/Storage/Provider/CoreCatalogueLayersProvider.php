<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Translation\Storage\Provider;

use PrestaShop\PrestaShop\Core\Translation\Exception\TranslationFilesNotFoundException;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\ExtraPropertyTranslationExtractor;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\MailThemeExtractor;
use PrestaShop\PrestaShop\Core\Translation\Storage\Loader\DatabaseTranslationLoader;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Definition\CoreDomainProviderDefinition;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Finder\DefaultCatalogueFinder;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Finder\FileTranslatedCatalogueFinder;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Finder\UserTranslatedCatalogueFinder;
use Symfony\Component\Translation\MessageCatalogue;

/**
 * Returns the 3 layers of translation catalogues related to the Core interface translations.
 * The files pattern depends on the desired Type
 * The default catalogue is in app/Resources/translations/default, in any file starting with "files pattern"
 * The file catalogue is in app/Resources/translations/LOCALE, in any file starting with "files pattern"
 * The user catalogue is stored in DB, domain starting with "files pattern" and theme is NULL.
 *
 * @see CatalogueLayersProviderInterface to understand the 3 layers.
 */
class CoreCatalogueLayersProvider implements CatalogueLayersProviderInterface
{
    /**
     * We need a connection to DB to load user translated catalogue.
     *
     * @var DatabaseTranslationLoader
     */
    private $databaseTranslationLoader;

    /**
     * This is the directory where Default and FileTranslated translations are stored.
     *   - Default catalogue is within resourceDirectory/default
     *   - FileTranslated catalogue is in resourceDirectory/locale
     *
     * @var string
     */
    private $resourceDirectory;

    /**
     * @var DefaultCatalogueFinder
     */
    private $defaultCatalogueFinder;

    /**
     * @var FileTranslatedCatalogueFinder
     */
    private $fileTranslatedCatalogueFinder;

    /**
     * @var UserTranslatedCatalogueFinder
     */
    private $userTranslatedCatalogueFinder;

    /**
     * @var array
     */
    private $filenameFilters;

    /**
     * @var array
     */
    private $translationDomains;

    /**
     * @var ExtraPropertyTranslationExtractor
     */
    private $extraPropertyTranslationExtractor;

    /**
     * Optional to preserve direct construction by existing callers.
     */
    private ?MailThemeExtractor $mailThemeExtractor;

    /**
     * The requested domain, when loading a single-domain catalogue.
     */
    private ?string $domainName;

    /**
     * @param DatabaseTranslationLoader $databaseTranslationLoader
     * @param string $resourceDirectory
     * @param array<int, string> $filenameFilters
     * @param array<int, string> $translationDomains
     * @param ExtraPropertyTranslationExtractor $extraPropertyTranslationExtractor
     * @param MailThemeExtractor|null $mailThemeExtractor
     * @param string|null $domainName
     */
    public function __construct(
        DatabaseTranslationLoader $databaseTranslationLoader,
        string $resourceDirectory,
        array $filenameFilters,
        array $translationDomains,
        ExtraPropertyTranslationExtractor $extraPropertyTranslationExtractor,
        ?MailThemeExtractor $mailThemeExtractor = null,
        ?string $domainName = null,
    ) {
        $this->databaseTranslationLoader = $databaseTranslationLoader;
        $this->resourceDirectory = $resourceDirectory;
        $this->filenameFilters = $filenameFilters;
        $this->translationDomains = $translationDomains;
        $this->extraPropertyTranslationExtractor = $extraPropertyTranslationExtractor;
        $this->mailThemeExtractor = $mailThemeExtractor;
        $this->domainName = $domainName;
    }

    /**
     * {@inheritdoc}
     *
     * @throws TranslationFilesNotFoundException
     */
    public function getDefaultCatalogue(string $locale): MessageCatalogue
    {
        // A core domain may exist only through the extra property registry (no XLF file is shipped
        // for it), so a missing default file is not an error here: fall back to an empty catalogue
        // and let the registry wordings below populate it.
        try {
            $defaultCatalogue = $this->getDefaultCatalogueFinder()->getCatalogue($locale);
        } catch (TranslationFilesNotFoundException) {
            $defaultCatalogue = new MessageCatalogue($locale);
        }

        // add the label/description wordings declared in the extra property registry (by the core
        // or by modules) whose normalized domain belongs to this catalogue type, so they become
        // translatable too
        $extraPropertyCatalogue = (new CatalogueDomainConverter())->normalizeAndFilter(
            $this->extraPropertyTranslationExtractor->extract($locale),
            $this->filenameFilters
        );
        foreach ($extraPropertyCatalogue->getDomains() as $domain) {
            $defaultCatalogue->add($extraPropertyCatalogue->all($domain), $domain);
        }

        if (null !== $this->mailThemeExtractor && $this->supportsMailBodyTranslations()) {
            $mailThemeCatalogue = (new CatalogueDomainConverter())->normalizeAndFilter(
                $this->mailThemeExtractor->extract($locale),
                $this->filenameFilters
            );
            foreach ($mailThemeCatalogue->getDomains() as $domain) {
                $newMessages = array_diff_key(
                    $mailThemeCatalogue->all($domain),
                    $defaultCatalogue->all($domain)
                );
                $defaultCatalogue->add($newMessages, $domain);
            }
        }

        return $defaultCatalogue;
    }

    /**
     * Check catalogue filters and the requested mail-body subdomain before scanning themes.
     */
    private function supportsMailBodyTranslations(): bool
    {
        if (null !== $this->domainName) {
            $mailBodyDefinition = new CoreDomainProviderDefinition('EmailsBody');
            foreach ($mailBodyDefinition->getFilenameFilters() as $filter) {
                if (preg_match($filter, $this->domainName)) {
                    return true;
                }
            }
        }

        foreach ($this->filenameFilters as $filter) {
            if (preg_match($filter, 'EmailsBody')) {
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function getFileTranslatedCatalogue(string $locale): MessageCatalogue
    {
        // A registry-only core domain has no XLF translation file; that is not an error, it simply
        // has no file-provided translations yet (its wordings come from the registry and the DB).
        try {
            return $this->getFileTranslatedCatalogueFinder()->getCatalogue($locale);
        } catch (TranslationFilesNotFoundException) {
            return new MessageCatalogue($locale);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getUserTranslatedCatalogue(string $locale): MessageCatalogue
    {
        return $this->getUserTranslatedCatalogueFinder()->getCatalogue($locale);
    }

    /**
     * @return DefaultCatalogueFinder
     *
     * @throws TranslationFilesNotFoundException
     */
    private function getDefaultCatalogueFinder(): DefaultCatalogueFinder
    {
        if (null === $this->defaultCatalogueFinder) {
            $this->defaultCatalogueFinder = new DefaultCatalogueFinder(
                $this->resourceDirectory . DIRECTORY_SEPARATOR . 'default',
                $this->filenameFilters
            );
        }

        return $this->defaultCatalogueFinder;
    }

    /**
     * @return FileTranslatedCatalogueFinder
     *
     * @throws TranslationFilesNotFoundException
     */
    private function getFileTranslatedCatalogueFinder(): FileTranslatedCatalogueFinder
    {
        if (null === $this->fileTranslatedCatalogueFinder) {
            $this->fileTranslatedCatalogueFinder = new FileTranslatedCatalogueFinder(
                $this->resourceDirectory,
                $this->filenameFilters
            );
        }

        return $this->fileTranslatedCatalogueFinder;
    }

    /**
     * @return UserTranslatedCatalogueFinder
     */
    private function getUserTranslatedCatalogueFinder(): UserTranslatedCatalogueFinder
    {
        if (null === $this->userTranslatedCatalogueFinder) {
            $this->userTranslatedCatalogueFinder = new UserTranslatedCatalogueFinder(
                $this->databaseTranslationLoader,
                $this->translationDomains
            );
        }

        return $this->userTranslatedCatalogueFinder;
    }
}
