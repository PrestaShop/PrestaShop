<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\OrderState\Validate;

use Language;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Exception\OrderStateConstraintException;
use PrestaShop\PrestaShop\Core\Email\LegacyEmailTemplateLister;
use PrestaShop\PrestaShop\Core\MailTemplate\Layout\LayoutInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCatalogInterface;

final class OrderStateValidator
{
    public function __construct(
        private readonly ThemeCatalogInterface $themeCatalog,
        private readonly ShopConfigurationInterface $configuration,
        private readonly LegacyEmailTemplateLister $legacyTemplateLister,
    ) {
    }

    /**
     * Ensures each template is one the back office form offers for its language (a layout of the mail theme or a
     * legacy template), otherwise the order status change fails when it sends the e-mail. Empty templates are left
     * to the required fields check.
     *
     * @param array<int, string> $localizedTemplates Template names indexed by language id
     *
     * @throws OrderStateConstraintException
     */
    public function assertTemplatesExist(array $localizedTemplates): void
    {
        $layoutNames = null;
        foreach ($localizedTemplates as $languageId => $template) {
            if ('' === (string) $template) {
                continue;
            }

            $layoutNames ??= $this->getMailThemeLayoutNames();
            $isoCode = (string) Language::getIsoById((int) $languageId);
            $legacyTemplateNames = array_map(strval(...), array_keys($this->legacyTemplateLister->getLegacyTemplates($isoCode)));
            if (!in_array($template, $layoutNames, true) && !in_array($template, $legacyTemplateNames, true)) {
                throw new OrderStateConstraintException(
                    sprintf('Mail template "%s" does not exist for the language "%s".', $template, $isoCode),
                    OrderStateConstraintException::INVALID_TEMPLATE
                );
            }
        }
    }

    /**
     * @return string[]
     */
    private function getMailThemeLayoutNames(): array
    {
        $mailTheme = $this->themeCatalog->getByName($this->configuration->get('PS_MAIL_THEME', 'modern'));

        return array_map(
            static fn (LayoutInterface $layout): string => (string) $layout->getName(),
            iterator_to_array($mailTheme->getLayouts(), false)
        );
    }
}
