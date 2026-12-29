<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Grid\Data\Factory;

use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Image\ImageProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gets data for carrier grid
 */
class CarrierGridDataFactory implements GridDataFactoryInterface
{
    /**
     * @var GridDataFactoryInterface
     */
    private $carrierDataFactory;

    /**
     * @var ImageProviderInterface
     */
    private $carrierLogoProvider;

    /**
     * @var ConfigurationInterface
     */
    private $configuration;

    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @param GridDataFactoryInterface $carrierDataFactory
     * @param ImageProviderInterface $carrierLogoProvider
     * @param ConfigurationInterface $configuration
     * @param TranslatorInterface $translator
     */
    public function __construct(
        GridDataFactoryInterface $carrierDataFactory,
        ImageProviderInterface $carrierLogoProvider,
        ConfigurationInterface $configuration,
        TranslatorInterface $translator
    ) {
        $this->carrierDataFactory = $carrierDataFactory;
        $this->carrierLogoProvider = $carrierLogoProvider;
        $this->configuration = $configuration;
        $this->translator = $translator;
    }

    /**
     * {@inheritdoc}
     */
    public function getData(SearchCriteriaInterface $searchCriteria)
    {
        $carrierData = $this->carrierDataFactory->getData($searchCriteria);
        $modifiedRecords = $this->applyModifications($carrierData->getRecords()->all());

        return new GridData(
            new RecordCollection($modifiedRecords),
            $carrierData->getRecordsTotal(),
            $carrierData->getQuery()
        );
    }

    /**
     * Add the logo and the translated delivery type to each carrier, and replace the name "0" with the shop name.
     *
     * @param array $carriers
     *
     * @return array
     */
    private function applyModifications(array $carriers): array
    {
        $carrierDefaultName = str_replace(
            ['#', ';'],
            '',
            $this->configuration->get('PS_SHOP_NAME')
        );

        foreach ($carriers as $i => $carrier) {
            $carriers[$i]['logo'] = $this->carrierLogoProvider->getPath($carrier['id_carrier']);
            $carriers[$i]['delivery_type_name'] = $this->getDeliveryTypeName($carrier['delivery_type']);

            if ($carrier['name'] === '0') {
                $carriers[$i]['name'] = $carrierDefaultName;
            }
        }

        return $carriers;
    }

    private function getDeliveryTypeName(string $deliveryType): string
    {
        $deliveryTypeNames = [
            DeliveryType::UNSPECIFIED => $this->translator->trans('Unspecified', [], 'Admin.Shipping.Feature'),
            DeliveryType::ADDRESS_DELIVERY => $this->translator->trans('Address delivery', [], 'Admin.Shipping.Feature'),
            DeliveryType::STORE_PICKUP => $this->translator->trans('Store pickup', [], 'Admin.Shipping.Feature'),
            DeliveryType::PICKUP_POINT => $this->translator->trans('Pickup point (relay, locker, post office or carrier depot)', [], 'Admin.Shipping.Feature'),
        ];

        return $deliveryTypeNames[$deliveryType] ?? $deliveryType;
    }
}
