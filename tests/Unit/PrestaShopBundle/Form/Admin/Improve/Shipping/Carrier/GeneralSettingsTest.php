<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Improve\Shipping\Carrier;

use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Adapter\Group\GroupDataProvider;
use PrestaShop\PrestaShop\Core\Configuration\UploadSizeConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\GroupByIdChoiceProvider;
use PrestaShopBundle\Form\Admin\Improve\Shipping\Carrier\GeneralSettings;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

final class GeneralSettingsTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        return [new HttpFoundationExtension(), new ValidatorExtension(Validation::createValidator())];
    }

    /**
     * Check the logo field with the original filename supplied by the browser.
     */
    #[DataProvider('logoProvider')]
    public function testLogoUpload(string $fixture, string $filename, int $error, bool $valid): void
    {
        // Build the logo field with the carrier form's upload constraints.
        $logo = $this->buildField('logo');

        // Submit the logo as a file in the POST request.
        $file = new UploadedFile(_PS_ROOT_DIR_ . '/tests/Resources/dummyFile/' . $fixture, $filename, null, $error, true);
        $logo->handleRequest(Request::create('/', 'POST', files: ['logo' => $file]));
        self::assertTrue($logo->isSubmitted());
        self::assertSame($valid, $logo->isValid());
    }

    /**
     * @return array<string, array{string, string, int, bool}>
     */
    public static function logoProvider(): array
    {
        return [
            'PNG named JPG' => ['app_icon.png', 'logo.jpg', UPLOAD_ERR_OK, true],
            'JPEG named PNG' => ['logo.jpg', 'logo.png', UPLOAD_ERR_OK, true],
            'unsupported extension' => ['app_icon.png', 'logo.bmp', UPLOAD_ERR_OK, false],
            'invalid image contents' => ['test_text_file.txt', 'logo.png', UPLOAD_ERR_OK, false],
            'PHP upload limit exceeded' => ['logo.jpg', 'logo.jpg', UPLOAD_ERR_INI_SIZE, false],
        ];
    }

    public function testDeliveryTypeOffersTheFourValuesInOrder(): void
    {
        $choices = $this->buildField('delivery_type')->createView()->vars['choices'];

        self::assertSame([
            'unspecified' => 'Unspecified',
            'address_delivery' => 'Address delivery',
            'store_pickup' => 'Store pickup',
            'pickup_point' => 'Pickup point (relay, locker, post office or carrier depot)',
        ], array_column($choices, 'label', 'value'));
    }

    #[DataProvider('deliveryTypeProvider')]
    public function testDeliveryTypeAcceptsEachValue(string $value): void
    {
        $deliveryType = $this->buildField('delivery_type');
        $deliveryType->submit($value);

        self::assertTrue($deliveryType->isValid());
        self::assertSame($value, $deliveryType->getData());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deliveryTypeProvider(): iterable
    {
        foreach (DeliveryType::AVAILABLE_VALUES as $value) {
            yield $value => [$value];
        }
    }

    public function testDeliveryTypeRejectsUnknownValue(): void
    {
        $deliveryType = $this->buildField('delivery_type');
        $deliveryType->submit('bogus');

        self::assertFalse($deliveryType->isValid());
    }

    public function testDeliveryTypeRejectsEmptyValue(): void
    {
        $deliveryType = $this->buildField('delivery_type');
        $deliveryType->submit(null);

        self::assertFalse($deliveryType->isValid());
    }

    private function buildField(string $name): FormInterface
    {
        $groups = $this->createStub(GroupDataProvider::class);
        $groups->method('getGroups')->willReturn([]);
        $uploadSizeConfiguration = $this->createStub(UploadSizeConfigurationInterface::class);
        $uploadSizeConfiguration->method('getMaxUploadSizeInBytes')->willReturn(8 * 1024 * 1024);
        $settings = new GeneralSettings(new IdentityTranslator(), [], new GroupByIdChoiceProvider($groups, 1), $uploadSizeConfiguration);
        $settings->buildForm($this->builder, []);

        return $this->builder->get($name)->getForm();
    }
}
