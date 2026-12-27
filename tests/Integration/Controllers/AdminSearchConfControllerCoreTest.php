<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Controllers;

use AdminSearchConfControllerCore;
use Employee;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Integration\Utility\ContextMockerTrait;

class AdminSearchConfControllerCoreTest extends KernelTestCase
{
    use ContextMockerTrait;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::mockContext();
    }

    #[DataProvider('aliasPermissions')]
    public function testAddAliasButtonVisibility(bool $canView, bool $canAdd, bool $expected): void
    {
        // Initialize the search settings page with the employee's permissions for Aliases.
        $employee = $this->getMockBuilder(Employee::class)->setConstructorArgs([1])->onlyMethods(['can'])->getMock();
        $employee->method('can')->willReturnMap([['view', 'AdminAliases', $canView], ['add', 'AdminAliases', $canAdd]]);
        self::getMockedContext()->employee = $employee;

        // Check the button offered in the search settings toolbar.
        $controller = new AdminSearchConfControllerCore();
        $controller->initPageHeaderToolbar();
        self::assertSame($expected, isset($controller->page_header_toolbar_btn['new_alias']));
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function aliasPermissions(): array
    {
        return [
            'no alias access' => [false, false, false],
            'read-only aliases' => [true, false, false],
            'create without page access' => [false, true, false],
            'view and create aliases' => [true, true, true],
        ];
    }
}
