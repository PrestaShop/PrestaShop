<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Profile\Permission\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;

class UpdateProfilePermissionsCommandTest extends TestCase
{
    private const TAB = ['tabId' => 10, 'create' => false, 'read' => true, 'update' => true, 'delete' => false];
    private const MODULE = ['moduleId' => 3, 'read' => false, 'update' => true, 'delete' => false];

    public function testListsAreNullByDefault(): void
    {
        $command = new UpdateProfilePermissionsCommand(4);

        $this->assertSame(4, $command->getProfileId()->getValue());
        $this->assertNull($command->getTabPermissions());
        $this->assertNull($command->getModulePermissions());
    }

    public function testRowsAreConverted(): void
    {
        $command = (new UpdateProfilePermissionsCommand(4))
            ->setTabPermissions([self::TAB])
            ->setModulePermissions([self::MODULE])
        ;

        $this->assertCount(1, $command->getTabPermissions());
        $this->assertSame(10, $command->getTabPermissions()[0]->getTabId()->getValue());
        $this->assertSame(['create' => false, 'read' => true, 'update' => true, 'delete' => false], $command->getTabPermissions()[0]->getPermissions());
        $this->assertCount(1, $command->getModulePermissions());
        $this->assertSame(3, $command->getModulePermissions()[0]->getModuleId()->getValue());
        $this->assertSame(['read' => false, 'update' => true, 'delete' => false], $command->getModulePermissions()[0]->getPermissions());
    }

    public function testRowsOfTheQueryCanBeSentBack(): void
    {
        // They also contain the class name or the technical name
        $command = (new UpdateProfilePermissionsCommand(4))
            ->setTabPermissions([self::TAB + ['className' => 'AdminProducts']])
            ->setModulePermissions([self::MODULE + ['technicalName' => 'ps_banner']])
        ;

        $this->assertArrayNotHasKey('className', $command->getTabPermissions()[0]->getPermissions());
        $this->assertArrayNotHasKey('technicalName', $command->getModulePermissions()[0]->getPermissions());
    }

    #[DataProvider('getInvalidTabRows')]
    public function testInvalidTabRowsAreRefused(array $rows, int $expectedCode): void
    {
        $this->expectException(ProfileConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        (new UpdateProfilePermissionsCommand(4))->setTabPermissions($rows);
    }

    public static function getInvalidTabRows(): iterable
    {
        yield 'not a row' => [['read'], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'missing id' => [[array_diff_key(self::TAB, ['tabId' => 0])], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'id is not an integer' => [[['tabId' => '10'] + self::TAB], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'id is not positive' => [[['tabId' => -1] + self::TAB], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'missing permission' => [[array_diff_key(self::TAB, ['delete' => 0])], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'permission is not a boolean' => [[['read' => 1] + self::TAB], ProfileConstraintException::INVALID_TAB_PERMISSION];
        yield 'duplicated tab' => [[self::TAB, self::TAB], ProfileConstraintException::DUPLICATED_TAB_PERMISSION];
    }

    #[DataProvider('getInvalidModuleRows')]
    public function testInvalidModuleRowsAreRefused(array $rows, int $expectedCode): void
    {
        $this->expectException(ProfileConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        (new UpdateProfilePermissionsCommand(4))->setModulePermissions($rows);
    }

    public static function getInvalidModuleRows(): iterable
    {
        yield 'not a row' => [['read'], ProfileConstraintException::INVALID_MODULE_PERMISSION];
        yield 'missing id' => [[array_diff_key(self::MODULE, ['moduleId' => 0])], ProfileConstraintException::INVALID_MODULE_PERMISSION];
        yield 'missing permission' => [[array_diff_key(self::MODULE, ['delete' => 0])], ProfileConstraintException::INVALID_MODULE_PERMISSION];
        yield 'permission is null' => [[['read' => null] + self::MODULE], ProfileConstraintException::INVALID_MODULE_PERMISSION];
        yield 'duplicated module' => [[self::MODULE, self::MODULE], ProfileConstraintException::DUPLICATED_MODULE_PERMISSION];
    }
}
