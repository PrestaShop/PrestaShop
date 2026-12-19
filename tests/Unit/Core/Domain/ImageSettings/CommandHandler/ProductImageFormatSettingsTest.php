<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\ImageSettings\CommandHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Admin\ImageConfiguration;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\EditImageSettingsHandler;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryHandler\GetImageSettingsForEditingHandler;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings\ImageSettingsFormDataProvider;

final class ProductImageFormatSettingsTest extends TestCase
{
    public function testSavingAndReloadingProductFormatExclusions(): void
    {
        $values = ['PS_IMAGE_FORMAT' => 'webp,avif', 'PS_IMAGE_QUALITY' => 'jpg'];
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('get')->willReturnCallback(static function (string $key) use (&$values) {
            return $values[$key] ?? null;
        });
        $configuration->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$values) {
            $values[$key] = $value;
        });
        $settings = new ImageConfiguration($configuration);
        $queryBus = $this->createStub(CommandBusInterface::class);
        $queryBus->method('handle')->willReturnCallback([new GetImageSettingsForEditingHandler($settings), 'handle']);
        $commandBus = $this->createStub(CommandBusInterface::class);
        $commandBus->method('handle')->willReturnCallback([new EditImageSettingsHandler($settings), 'handle']);
        $provider = new ImageSettingsFormDataProvider($queryBus, $commandBus);
        $data = $provider->getData();
        self::assertSame([], $data['exclude-webp']);
        self::assertSame([], $data['exclude-avif']);

        $data['exclude-webp'] = [7];
        $data['exclude-avif'] = [8];
        $provider->setData($data);
        self::assertSame([7], $provider->getData()['exclude-webp']);
        self::assertSame([8], $provider->getData()['exclude-avif']);
        self::assertSame(['jpg', 'avif'], (new ImageFormatConfiguration($configuration))->getProductGenerationFormats(7));

        unset($data['exclude-webp'], $data['exclude-avif']);
        $provider->setData($data);
        self::assertSame([7], $provider->getData()['exclude-webp']);

        $provider->setData($data + ['exclude-webp' => [], 'exclude-avif' => []]);
        self::assertSame([], $provider->getData()['exclude-avif']);
    }
}
