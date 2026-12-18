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
        $previous = new RuntimeException('Database details');
        $exception = new CustomerException('Customer contains invalid field values', 0, $previous);
        $exception->setTranslatedError('Property Customer->email is not valid');
        self::assertSame('Property Customer->email is not valid', $resolve->invoke($controller, $exception));
        self::assertSame($previous, $exception->getPrevious());
        self::assertSame('Customer contains invalid field values', $exception->getMessage());

        // A category error includes both the failed operation and the invalid field.
        $exception = (new CannotAddCategoryException('Invalid language data for creating category.'))->setTranslatedError('Property Category->name is empty.');
        $messages = [CannotAddCategoryException::class => 'An error occurred while creating the category.'];
        self::assertSame('An error occurred while creating the category. Property Category->name is empty.', $resolve->invoke($controller, $exception, $messages));

        // Only the mapped message is displayed when the cause has its own translated message.
        $exception = new CustomerException('Internal error', 1, new TranslatedException('Details of the underlying error'));
        $messages = [CustomerException::class => [1 => 'Could not save the customer.']];
        self::assertSame('Could not save the customer.', $resolve->invoke($controller, $exception, $messages));
    }
}
