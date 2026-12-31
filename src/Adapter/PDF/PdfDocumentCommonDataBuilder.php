<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\PDF;

use AddressFormat;
use Configuration;
use Context;
use Hook;
use Product;
use Shop;
use Tools;

/**
 * Builds the header/footer variables shared by every PDF document type
 * (invoice, credit slip, order return, delivery slip...), equivalent to the
 * legacy HTMLTemplate::assignCommonHeaderData()/getFooter() base methods.
 */
final class PdfDocumentCommonDataBuilder
{
    private const MAX_LOGO_HEIGHT = 100;

    /**
     * @return array<string, mixed>
     */
    public function buildHeaderData(Shop $shop, string $title, string $date, string $header): array
    {
        $shopId = (int) $shop->id;
        $logo = $this->getLogo($shopId);

        $width = 0;
        $height = 0;
        if (!empty($logo)) {
            [$width, $height] = getimagesize(_PS_IMG_DIR_ . $logo);
            if ($height > self::MAX_LOGO_HEIGHT) {
                $ratio = self::MAX_LOGO_HEIGHT / $height;
                $height *= $ratio;
                $width *= $ratio;
            }
        }

        return [
            'logo_path' => Tools::getShopProtocol() . Tools::getMediaServer(_PS_IMG_) . _PS_IMG_ . $logo,
            'img_ps_dir' => Tools::getShopProtocol() . Tools::getMediaServer(_PS_IMG_) . _PS_IMG_,
            'img_update_time' => Configuration::get('PS_IMG_UPDATE_TIME'),
            'date' => $date,
            'title' => $title,
            'shop_name' => Configuration::get('PS_SHOP_NAME', null, null, $shopId),
            'shop_details' => Configuration::get('PS_SHOP_DETAILS', null, null, $shopId),
            'width_logo' => $width,
            'height_logo' => $height,
            'header' => $header,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildFooterData(Shop $shop, bool $availableInYourAccount): array
    {
        $shopId = (int) $shop->id;

        return [
            'available_in_your_account' => $availableInYourAccount,
            'shop_details' => Configuration::get('PS_SHOP_DETAILS', null, null, $shopId),
            'shop_address' => AddressFormat::generateAddress($shop->getAddress(), [], ' - ', ' '),
            'shop_fax' => Configuration::get('PS_SHOP_FAX', null, null, $shopId),
            'shop_phone' => Configuration::get('PS_SHOP_PHONE', null, null, $shopId),
            'shop_email' => Configuration::get('PS_SHOP_EMAIL', null, null, $shopId),
            'free_text' => Configuration::get('PS_INVOICE_FREE_TEXT', (int) Context::getContext()->language->id, null, $shopId),
        ];
    }

    /**
     * Same parameters as the legacy HTMLTemplate::assignHookData(): modules may render
     * their own Smarty template with the clone, which does not escape HTML.
     * The modules of the document's shop are executed, in the context of that shop.
     *
     * @param mixed $object
     */
    public function renderDisplayHook(string $hookName, $object, int $shopId): string
    {
        $smarty = clone Context::getContext()->smarty;
        $smarty->escape_html = false;

        return (string) Hook::exec($hookName, ['object' => $object, 'smarty' => $smarty], null, false, true, false, $shopId);
    }

    /**
     * One entry per customization, like the legacy product tabs: its texts, its number of files
     * and the quantity it applies to.
     *
     * @param array<int, array<int, array<string, mixed>>>|null $customizedDatas Order::getProducts() customizedDatas, per address
     *
     * @return array<int, array{texts: array<int, array{name: string, value: string, is_module: bool}>, files_count: int, quantity: int}>
     */
    public function buildCustomizations(?array $customizedDatas): array
    {
        $customizations = [];
        foreach ($customizedDatas ?? [] as $customizationPerAddress) {
            foreach ($customizationPerAddress as $customization) {
                $texts = [];
                foreach ($customization['datas'][Product::CUSTOMIZE_TEXTFIELD] ?? [] as $customizationInfo) {
                    $texts[] = [
                        'name' => (string) $customizationInfo['name'],
                        'value' => (string) $customizationInfo['value'],
                        'is_module' => (bool) ($customizationInfo['id_module'] ?? 0),
                    ];
                }
                $customizations[] = [
                    'texts' => $texts,
                    'files_count' => count($customization['datas'][Product::CUSTOMIZE_FILE] ?? []),
                    'quantity' => (int) ($customization['quantity'] ?? 0),
                ];
            }
        }

        return $customizations;
    }

    private function getLogo(int $shopId): ?string
    {
        $invoiceLogo = Configuration::get('PS_LOGO_INVOICE', null, null, $shopId);
        if ($invoiceLogo && file_exists(_PS_IMG_DIR_ . $invoiceLogo)) {
            return $invoiceLogo;
        }

        $logo = Configuration::get('PS_LOGO', null, null, $shopId);
        if ($logo && file_exists(_PS_IMG_DIR_ . $logo)) {
            return $logo;
        }

        return null;
    }
}
