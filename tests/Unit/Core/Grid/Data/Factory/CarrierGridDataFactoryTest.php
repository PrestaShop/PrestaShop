<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CarrierGridDataFactory;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Image\ImageProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class CarrierGridDataFactoryTest extends TestCase
{
    public function testItAddsTheTranslatedNameOfEachDeliveryType(): void
    {
        $names = [];
        foreach (DeliveryType::AVAILABLE_VALUES as $deliveryType) {
            $names[$deliveryType] = $this->getModifiedRecord(['delivery_type' => $deliveryType])['delivery_type_name'];
        }

        // The translator stub adds the brackets, so a raw value or an untranslated wording fails.
        $this->assertSame([
            'unspecified' => '[Unspecified]',
            'address_delivery' => '[Address delivery]',
            'store_pickup' => '[Store pickup]',
            'pickup_point' => '[Pickup point (relay, locker, post office or carrier depot)]',
        ], $names);
    }

    public function testItKeepsAnUnknownDeliveryTypeUnchanged(): void
    {
        $record = $this->getModifiedRecord(['delivery_type' => 'drone']);

        $this->assertSame('drone', $record['delivery_type_name']);
    }

    public function testItAddsTheLogoAndReplacesTheNameZeroWithTheShopName(): void
    {
        $record = $this->getModifiedRecord(['name' => '0']);

        $this->assertSame('/img/s/7.jpg', $record['logo']);
        $this->assertSame('My shop', $record['name']);
    }

    private function getModifiedRecord(array $record): array
    {
        $record += ['id_carrier' => 7, 'name' => 'Carrier name', 'delivery_type' => 'unspecified'];

        $innerFactory = $this->createStub(GridDataFactoryInterface::class);
        $innerFactory->method('getData')->willReturn(new GridData(new RecordCollection([$record]), 1, ''));

        $logoProvider = $this->createStub(ImageProviderInterface::class);
        $logoProvider->method('getPath')->willReturnCallback(fn (int $carrierId): string => '/img/s/' . $carrierId . '.jpg');

        $configuration = $this->createStub(ConfigurationInterface::class);
        $configuration->method('get')->willReturn('My #shop;');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn (string $id): string => '[' . $id . ']');

        $factory = new CarrierGridDataFactory($innerFactory, $logoProvider, $configuration, $translator);

        return $factory->getData($this->createStub(SearchCriteriaInterface::class))->getRecords()->all()[0];
    }
}
