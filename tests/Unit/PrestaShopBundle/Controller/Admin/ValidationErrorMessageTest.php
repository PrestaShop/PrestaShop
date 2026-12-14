<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Controller\Admin;

use Exception;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\AddCategoryValidationException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotAddCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerValidationException;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Controller\Admin\Sell\Catalog\CategoryController;
use PrestaShopBundle\Controller\Admin\Sell\Customer\CustomerController;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBag;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ValidationErrorMessageTest extends TestCase
{
    /**
     * Check the operation and field details shown when saving a customer.
     */
    public function testCustomerValidationError(): void
    {
        // The customer controller maps translated field errors separately from technical failures.
        $controller = new CustomerController();
        $error = new CustomerValidationException('Property Customer->email is not valid');
        self::assertInstanceOf(CustomerException::class, $error);
        self::assertSame('An error occurred while saving the customer. Property Customer->email is not valid', $this->resolveMessage($controller, $error));
        self::assertStringNotContainsString('Database details', $this->resolveMessage($controller, new CustomerException('Database details')));
    }

    /**
     * Check that category validation and persistence failures have distinct messages.
     */
    public function testCategoryValidationError(): void
    {
        // Both failures belong to the same category creation operation.
        $controller = new CategoryController();
        $error = new AddCategoryValidationException('Property Category->name is empty.');
        self::assertInstanceOf(CannotAddCategoryException::class, $error);
        self::assertSame('An error occurred while creating the category. Property Category->name is empty.', $this->resolveMessage($controller, $error));
        self::assertSame('An error occurred while creating the category.', $this->resolveMessage($controller, new CannotAddCategoryException('Database details')));
    }

    /**
     * Resolve the controller's local exception mapping with debug mode disabled.
     */
    private function resolveMessage(PrestaShopAdminController $controller, Exception $error): string
    {
        // Set up the services used to translate messages and handle unmapped errors.
        $container = new Container();
        $container->set(TranslatorInterface::class, new Translator('en'));
        $container->setParameter('kernel.debug', false);
        $container->set('parameter_bag', new ContainerBag($container));
        $controller->setContainer($container);

        // Resolve the message through the same methods as the form actions.
        $messages = (new ReflectionMethod($controller, 'getErrorMessages'))->invoke($controller, $error);

        return (new ReflectionMethod($controller, 'getErrorMessageForException'))->invoke($controller, $error, $messages);
    }
}
