<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\MailTemplate;

use Configuration;
use Mail;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use Smarty;
use Tools;

/**
 * Renders the Smarty partials used in order emails and mail previews.
 */
class MailPartialTemplateRenderer
{
    /** @var Smarty */
    private $smarty;

    /**
     * @param Smarty $smarty
     */
    public function __construct(Smarty $smarty)
    {
        $this->smarty = $smarty;
    }

    /**
     * Render a partial for a format enabled in the shop's mail settings.
     */
    public function renderForMailType(string $name, int $mailType, LanguageInterface $language, array $variables): string
    {
        $configuration = Configuration::get('PS_MAIL_TYPE');

        // Check whether the shop generates a text part
        if ($mailType === Mail::TYPE_TEXT && !in_array($configuration, [Mail::TYPE_TEXT, Mail::TYPE_BOTH])) {
            return '';
        }

        // Check whether the shop generates an HTML part
        if ($mailType === Mail::TYPE_HTML && !in_array($configuration, [Mail::TYPE_HTML, Mail::TYPE_BOTH, Mail::TYPE_BOTH_AUTOMATIC_TEXT])) {
            return '';
        }

        // Render the requested format in the order language
        return $this->render($name, $language, $variables);
    }

    /**
     * Fetch the content of $partialTemplateName inside the folder
     * current_theme/mails/current_iso_lang/ if found, otherwise in
     * mails/current_iso_lang.
     *
     * @param string $partialTemplateName template name with extension
     * @param LanguageInterface $language
     * @param array $variables sent to smarty as 'list'
     * @param bool $cleanComments
     *
     * @return string
     */
    public function render($partialTemplateName, LanguageInterface $language, array $variables = [], $cleanComments = false)
    {
        $potentialPaths = [
            _PS_THEME_DIR_ . 'mails' . DIRECTORY_SEPARATOR . $language->getIsoCode() . DIRECTORY_SEPARATOR . $partialTemplateName,
            _PS_MAIL_DIR_ . $language->getIsoCode() . DIRECTORY_SEPARATOR . $partialTemplateName,
            _PS_THEME_DIR_ . 'mails' . DIRECTORY_SEPARATOR . 'en' . DIRECTORY_SEPARATOR . $partialTemplateName,
            _PS_MAIL_DIR_ . 'en' . DIRECTORY_SEPARATOR . $partialTemplateName,
            _PS_MAIL_DIR_ . '_partials' . DIRECTORY_SEPARATOR . $partialTemplateName,
        ];

        foreach ($potentialPaths as $path) {
            if (Tools::file_exists_cache($path)) {
                $this->smarty->assign('list', $variables);
                $content = $this->smarty->fetch($path);
                if ($cleanComments) {
                    $content = preg_replace('/\s?<!--.*?-->\s?/s', '', $content);
                }

                return $content;
            }
        }

        return '';
    }
}
