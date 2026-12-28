<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\OrderReturn\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\OrderReturn\Configuration\OrderReturnOptionsConfiguration;
use PrestaShopBundle\Form\Admin\Sell\CustomerService\OrderReturn\OrderReturnOptionsType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Tests\TestCase\AbstractConfigurationTestCase;

class OrderReturnOptionsConfigurationTest extends AbstractConfigurationTestCase
{
    private const SHOP_ID = 42;

    private const VALID_CONFIGURATION = [
        OrderReturnOptionsType::FIELD_ENABLE_ORDER_RETURN => true,
        OrderReturnOptionsType::FIELD_ORDER_RETURN_PERIOD_IN_DAYS => 123,
        OrderReturnOptionsType::FIELD_ORDER_RETURN_PREFIX => ['#RE'],
        OrderReturnOptionsType::FIELD_MERCHANT_RETURN_POLICY_URL => [1 => 'https://example.invalid/returns'],
        OrderReturnOptionsType::FIELD_MERCHANT_RETURN_COUNTRIES => ['CA', 'US'],
    ];

    /**
     * @param ShopConstraint $shopConstraint
     */
    #[DataProvider('provideShopConstraints')]
    public function testGetConfiguration(ShopConstraint $shopConstraint): void
    {
        $orderReturnOptionsConfiguration = new OrderReturnOptionsConfiguration(
            $this->mockConfiguration,
            $this->mockShopConfiguration,
            $this->mockMultistoreFeature
        );

        $this->mockShopConfiguration
            ->method('getShopConstraint')
            ->willReturn($shopConstraint);

        $this->mockConfiguration
            ->method('get')
            ->willReturnMap(
                [
                    ['PS_MERCHANT_RETURN_POLICY_URL', [], $shopConstraint, self::VALID_CONFIGURATION[OrderReturnOptionsType::FIELD_MERCHANT_RETURN_POLICY_URL]],
                    ['PS_MERCHANT_RETURN_COUNTRIES', '', $shopConstraint, '["CA","US"]'],
                    [
                        'PS_ORDER_RETURN',
                        null,
                        $shopConstraint,
                        self::VALID_CONFIGURATION[OrderReturnOptionsType::FIELD_ENABLE_ORDER_RETURN],
                    ],
                    [
                        'PS_ORDER_RETURN_NB_DAYS',
                        null,
                        $shopConstraint,
                        self::VALID_CONFIGURATION[OrderReturnOptionsType::FIELD_ORDER_RETURN_PERIOD_IN_DAYS],
                    ],
                    [
                        'PS_RETURN_PREFIX',
                        null,
                        $shopConstraint,
                        self::VALID_CONFIGURATION[OrderReturnOptionsType::FIELD_ORDER_RETURN_PREFIX],
                    ],
                ]
            );

        $result = $orderReturnOptionsConfiguration->getConfiguration();
        $this->assertSame(
            self::VALID_CONFIGURATION,
            $result
        );
    }

    /**
     * @param string $exception
     * @param array $values
     */
    #[DataProvider('provideInvalidConfiguration')]
    public function testUpdateConfigurationWithInvalidConfiguration(string $exception, array $values): void
    {
        $orderReturnOptionsConfiguration = new OrderReturnOptionsConfiguration(
            $this->mockConfiguration,
            $this->mockShopConfiguration,
            $this->mockMultistoreFeature
        );

        $this->expectException($exception);
        $orderReturnOptionsConfiguration->updateConfiguration($values);
    }

    /**
     * @return array[]
     */
    public function provideInvalidConfiguration(): array
    {
        return [
            [
                UndefinedOptionsException::class,
                ['does_not_exist' => 'does_not_exist'],
            ],
            [
                InvalidOptionsException::class,
                array_merge(
                    self::VALID_CONFIGURATION,
                    [OrderReturnOptionsType::FIELD_ENABLE_ORDER_RETURN => 'wrong_type']
                ),
            ],
            [
                InvalidOptionsException::class,
                array_merge(
                    self::VALID_CONFIGURATION,
                    [OrderReturnOptionsType::FIELD_ORDER_RETURN_PERIOD_IN_DAYS => 'wrong_type']
                ),
            ],
            [
                InvalidOptionsException::class,
                array_merge(
                    self::VALID_CONFIGURATION,
                    [OrderReturnOptionsType::FIELD_ORDER_RETURN_PREFIX => 'wrong_type']
                ),
            ],
        ];
    }

    public function testSuccessfulUpdate(): void
    {
        $orderReturnOptionsConfiguration = new OrderReturnOptionsConfiguration(
            $this->mockConfiguration,
            $this->mockShopConfiguration,
            $this->mockMultistoreFeature
        );

        $written = [];
        $this->mockConfiguration->method('set')->willReturnCallback(function ($key, $value) use (&$written) {
            $written[$key] = $value;
        });
        $res = $orderReturnOptionsConfiguration->updateConfiguration(self::VALID_CONFIGURATION);

        $this->assertSame([], $res);
        $this->assertSame('["CA","US"]', $written['PS_MERCHANT_RETURN_COUNTRIES']);
        $this->assertSame([1 => 'https://example.invalid/returns'], $written['PS_MERCHANT_RETURN_POLICY_URL']);
    }

    /**
     * @return array[]
     */
    public function provideShopConstraints(): array
    {
        return [
            [ShopConstraint::shop(self::SHOP_ID)],
            [ShopConstraint::shopGroup(self::SHOP_ID)],
            [ShopConstraint::allShops()],
        ];
    }
}
