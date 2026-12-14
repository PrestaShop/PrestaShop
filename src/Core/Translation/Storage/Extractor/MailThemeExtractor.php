<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Translation\Storage\Extractor;

use Closure;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCatalogInterface;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\CatalogueLayersProviderInterface;
use PrestaShop\TranslationToolsBundle\Translation\Extractor\TwigExtractor;
use Psr\Log\LoggerInterface;
use Symfony\Component\Translation\Exception\InvalidArgumentException;
use Symfony\Component\Translation\MessageCatalogue;
use Throwable;
use Twig\Error\Error;

/**
 * Extracts wordings from all available mail themes, including themes contributed by modules.
 */
final class MailThemeExtractor
{
    /**
     * Successfully discovered source wordings are independent of the requested locale.
     */
    private ?MessageCatalogue $catalogue = null;

    /**
     * The factory provides a fresh extractor and its own Twig environment for each file.
     *
     * @param Closure(): TwigExtractor $twigExtractorFactory
     */
    public function __construct(
        private readonly ThemeCatalogInterface $themeCatalog,
        private readonly TwigTemplateResourcesResolver $resourcesResolver,
        private readonly Closure $twigExtractorFactory,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Returns a fresh catalogue so filtering or merging cannot alter the memoized wordings.
     * Domains remain dot-separated; the caller is responsible for normalizing and filtering them.
     */
    public function extract(string $locale): MessageCatalogue
    {
        if (null === $this->catalogue) {
            $this->catalogue = $this->buildCatalogue();
            if (null === $this->catalogue) {
                return new MessageCatalogue($locale);
            }
        }

        $catalogue = new MessageCatalogue($locale, $this->catalogue->all());
        foreach ($this->catalogue->getMetadata('', '') as $domain => $messages) {
            foreach ($messages as $key => $metadata) {
                $catalogue->setMetadata((string) $key, $metadata, $domain);
            }
        }

        return $catalogue;
    }

    /**
     * Returns null on discovery failure so a later call can retry.
     */
    private function buildCatalogue(): ?MessageCatalogue
    {
        $templates = [];
        try {
            foreach ($this->themeCatalog->listThemes() as $theme) {
                foreach ($theme->getLayouts() as $layout) {
                    foreach ([$layout->getHtmlPath(), $layout->getTxtPath()] as $template) {
                        if (null !== $template && '' !== $template) {
                            $templates[$template] = $template;
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Cannot discover mail themes and layouts for translation extraction.', [
                'exception' => $exception,
            ]);

            return null;
        }

        $catalogue = new MessageCatalogue(CatalogueLayersProviderInterface::DEFAULT_LOCALE);
        foreach ($this->resourcesResolver->resolve($templates) as $filename) {
            // Keep a failed resource from contributing a partially extracted catalogue.
            $resourceCatalogue = new MessageCatalogue($catalogue->getLocale());
            try {
                $twigExtractor = ($this->twigExtractorFactory)();
                $twigExtractor->extract($filename, $resourceCatalogue);
                $catalogue->addCatalogue($resourceCatalogue);
            } catch (Error|InvalidArgumentException $exception) {
                $this->logger->warning('Cannot extract translations from a mail theme template.', [
                    'template' => $filename,
                    'exception' => $exception,
                ]);
            }
        }

        return $catalogue;
    }
}
