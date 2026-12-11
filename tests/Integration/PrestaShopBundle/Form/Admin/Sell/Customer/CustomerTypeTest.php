<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Sell\Customer;

use PrestaShop\PrestaShop\Core\Context\LanguageContextBuilder;
use PrestaShop\PrestaShop\Core\Context\ShopContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Form\Admin\Sell\Customer\CustomerType;
use Tests\Integration\PrestaShopBundle\Form\FormListenerTestCase;

class CustomerTypeTest extends FormListenerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        /** @var ShopContextBuilder $shopContextBuilder */
        $shopContextBuilder = self::getContainer()->get('test_shop_context_builder');
        $shopContextBuilder->setShopId(1);
        $shopContextBuilder->setShopConstraint(ShopConstraint::shop(1));

        /** @var LanguageContextBuilder $languageContextBuilder */
        $languageContextBuilder = self::getContainer()->get('test_language_context_builder');
        $languageContextBuilder->setLanguageId(1);
    }

    /**
     * The customer password object refuses a password above 72 bytes, so the form must refuse it too,
     * with a single message, instead of letting the command fail with the minimum length message.
     *
     * @dataProvider getPasswords
     */
    public function testPasswordLength(string $password, array $expectedErrors): void
    {
        $form = $this->createForm(CustomerType::class);
        $form->submit(['password' => $password], false);

        $errors = [];
        foreach ($form->get('password')->getErrors() as $error) {
            $errors[] = $error->getMessage();
        }

        $this->assertSame($expectedErrors, $errors);
    }

    public static function getPasswords(): iterable
    {
        $tooLong = ['This field cannot be longer than 72 characters'];

        yield '37 characters in 74 bytes' => [str_repeat('é', 37), $tooLong];
        yield '56 characters in 102 bytes' => ['Съешь же ещё этих мягких французских булок, да выпей чаю', $tooLong];
        yield '100 characters in 100 bytes' => [str_repeat('Kw8-Pr4-Zt', 10), $tooLong];
        yield '36 characters in 72 bytes' => [str_repeat('é', 36), []];
        yield '72 characters in 72 bytes' => [str_repeat('Kw8-Pr4-Z', 8), []];
        yield '30 characters in 55 bytes' => ['Съешь же ещё этих мягких булок', []];
        yield '5 characters' => ['Ab3x9', ['This field cannot be shorter than 8 characters']];
    }
}
