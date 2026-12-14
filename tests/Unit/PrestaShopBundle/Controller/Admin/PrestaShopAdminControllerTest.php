<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Controller\Admin;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotAddCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerException;
use PrestaShop\PrestaShop\Core\Exception\TranslatedException;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use ReflectionMethod;
use RuntimeException;

final class PrestaShopAdminControllerTest extends TestCase
{
    /**
     * Check how translated field errors interact with domain exception messages.
     */
    public function testFieldValidationMessages(): void
    {
        // Resolve messages without a Symfony container or debug mode.
        $controller = new PrestaShopAdminController();
        $resolve = new ReflectionMethod($controller, 'getErrorMessageForException');

        // A customer error can identify the invalid field without a controller mapping.
        $error = new TranslatedException('Property Customer->email is not valid');
        $exception = new CustomerException('Customer contains invalid field values', 0, $error);
        self::assertSame($error->getMessage(), $resolve->invoke($controller, $exception));

        // A category error includes both the failed operation and the invalid field.
        $error = new TranslatedException('Property Category->name is empty.');
        $exception = new CannotAddCategoryException('Invalid language data for creating category.', 0, $error);
        $messages = [CannotAddCategoryException::class => 'An error occurred while creating the category.'];
        self::assertSame('An error occurred while creating the category. Property Category->name is empty.', $resolve->invoke($controller, $exception, $messages));

        // Technical details stay private when the controller maps a specific error code.
        $exception = new CustomerException('Internal error', 1, new RuntimeException('Database details'));
        $messages = [CustomerException::class => [1 => 'Could not save the customer.']];
        self::assertSame('Could not save the customer.', $resolve->invoke($controller, $exception, $messages));
    }
}
