<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Prints the shop its PDF hooks are executed in, see PdfTwigRenderingParityTest.
 */
class PdfHookShopTest extends Module
{
    public function __construct()
    {
        $this->name = 'pdfhookshoptest';
        $this->version = '1.0.0';
        $this->author = 'PrestaShop';
        $this->ps_versions_compliancy = ['min' => '9.3.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = 'PDF hook shop test';
    }

    public function hookDisplayInvoiceLegalFreeText(array $params): string
    {
        return 'Legal text of shop ' . Shop::getContextShopID();
    }

    public function hookDisplayPDFInvoice(array $params): string
    {
        return 'Invoice hook of shop ' . Shop::getContextShopID();
    }
}
