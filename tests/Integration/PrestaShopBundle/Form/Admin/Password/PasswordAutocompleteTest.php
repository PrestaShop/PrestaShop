<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Password;

use PrestaShopBundle\Form\Admin\Login\LoginType;
use PrestaShopBundle\Form\Admin\Login\ResetPasswordType;
use PrestaShopBundle\Form\Admin\Type\ChangePasswordType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * The browser must fill an existing password and offer to generate a new one.
 */
class PasswordAutocompleteTest extends KernelTestCase
{
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        global $kernel;
        $kernel = self::$kernel;

        $this->formFactory = self::getContainer()->get('form.factory');
    }

    private function attrOf(string $formType, string ...$path): array
    {
        $form = $this->formFactory->create($formType, null, ['csrf_protection' => false]);

        foreach ($path as $child) {
            $form = $form->get($child);
        }

        return $form->getConfig()->getOption('attr');
    }

    public function testTheCurrentPasswordOfTheChangePasswordFormIsNotOfferedForGeneration(): void
    {
        $attr = $this->attrOf(ChangePasswordType::class, 'old_password');

        $this->assertSame('current-password', $attr['autocomplete'] ?? null);
    }

    /**
     * @dataProvider newPasswordFieldProvider
     */
    public function testANewPasswordFieldAsksTheBrowserForOne(string $formType, array $path): void
    {
        $attr = $this->attrOf($formType, ...$path);

        $this->assertSame('new-password', $attr['autocomplete'] ?? null);
    }

    public static function newPasswordFieldProvider(): iterable
    {
        yield 'change password, new' => [ChangePasswordType::class, ['new_password', 'first']];
        yield 'change password, confirmation' => [ChangePasswordType::class, ['new_password', 'second']];
        yield 'reset password, new' => [ResetPasswordType::class, ['new_password', 'first']];
        yield 'reset password, confirmation' => [ResetPasswordType::class, ['new_password', 'second']];
    }

    public function testTheLoginPasswordIsNotOfferedForGeneration(): void
    {
        $attr = $this->attrOf(LoginType::class, 'passwd');

        $this->assertSame('current-password', $attr['autocomplete'] ?? null);
    }

    /**
     * The other attributes of the fields must be kept.
     */
    public function testTheAttributesAPasswordFieldAlreadyCarriedSurvive(): void
    {
        $attr = $this->attrOf(ChangePasswordType::class, 'new_password', 'first');

        $this->assertArrayHasKey('data-minlength', $attr, 'The existing attributes were replaced instead of extended.');
        $this->assertArrayHasKey('data-maxlength', $attr);
        $this->assertArrayHasKey('data-minscore', $attr);
    }
}
