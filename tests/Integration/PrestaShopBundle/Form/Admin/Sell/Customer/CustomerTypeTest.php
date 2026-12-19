<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Sell\Customer;

use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Form\Admin\Sell\Customer\CustomerType;
use Tests\Integration\PrestaShopBundle\Form\FormListenerTestCase;

final class CustomerTypeTest extends FormListenerTestCase
{
    /**
     * Check the local part length limit on the customer email field.
     */
    public function testEmailLocalPartLength(): void
    {
        // Load the shop and language used for customer group choices.
        $shopContextBuilder = self::getContainer()->get('test_shop_context_builder');
        $shopContextBuilder->setShopId(1);
        $shopContextBuilder->setShopConstraint(ShopConstraint::shop(1));
        self::getContainer()->get('test_language_context_builder')->setLanguageId(1);

        // A 64-byte local part is valid.
        $form = $this->createForm(CustomerType::class);
        $form->submit(['email' => str_repeat('a', 64) . '@example.com'], false);
        self::assertCount(0, $form->get('email')->getErrors());

        // The form must report a longer local part on the email field.
        $form = $this->createForm(CustomerType::class);
        $form->submit(['email' => str_repeat('a', 65) . '@example.com'], false);
        self::assertCount(1, $form->get('email')->getErrors());
    }
}
