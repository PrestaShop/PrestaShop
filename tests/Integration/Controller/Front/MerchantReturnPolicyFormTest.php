<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Controller\Front;

use PrestaShop\PrestaShop\Core\Context\LanguageContextBuilder;
use PrestaShop\PrestaShop\Core\Context\ShopContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Form\Admin\Sell\CustomerService\OrderReturn\OrderReturnOptionsType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class MerchantReturnPolicyFormTest extends KernelTestCase
{
    public function testPolicyFieldsRemainAvailableWithRmaDisabled(): void
    {
        self::bootKernel();
        self::getContainer()->get(ShopContextBuilder::class)->setShopId(1)->setShopConstraint(ShopConstraint::shop(1));
        self::getContainer()->get(LanguageContextBuilder::class)->setLanguageId(1);
        $request = Request::create('https://example.invalid/admin/returns');
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($request);
        $form = self::getContainer()->get('form.factory')->create(OrderReturnOptionsType::class, [
            'enable_order_return' => false,
            'order_return_period_in_days' => 14,
            'order_return_prefix' => [1 => 'RE'],
            'merchant_return_policy_url' => [1 => 'https://example.invalid/returns'],
            'merchant_return_countries' => ['CA', 'US'],
        ], ['csrf_protection' => false]);
        $view = $form->createView();
        self::assertArrayHasKey('merchant_return_policy_url', $view->children);
        self::assertArrayHasKey('merchant_return_countries', $view->children);
        self::assertFalse($form->get('merchant_return_policy_url')->isDisabled());
        self::assertSame(['CA', 'US'], $form->get('merchant_return_countries')->getData());
        $form->submit(['merchant_return_policy_url' => [1 => 'javascript:alert(1)'], 'merchant_return_countries' => ['ZZ']], false);
        self::assertFalse($form->isValid());
        self::assertGreaterThan(0, count($form->getErrors(true)));
    }

    protected function tearDown(): void
    {
        self::getContainer()->get('request_stack')->pop();
        parent::tearDown();
    }
}
