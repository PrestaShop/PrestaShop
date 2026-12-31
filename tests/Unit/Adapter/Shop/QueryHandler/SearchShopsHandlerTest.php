<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Shop\QueryHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Shop\QueryHandler\SearchShopsHandler;
use PrestaShop\PrestaShop\Core\Context\Employee;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Shop\Query\SearchShops;
use PrestaShop\PrestaShop\Core\Domain\Shop\QueryResult\FoundShop;
use PrestaShop\PrestaShop\Core\Domain\Shop\QueryResult\FoundShopGroup;
use PrestaShopBundle\Entity\Repository\ShopGroupRepository;
use PrestaShopBundle\Entity\Repository\ShopRepository;
use PrestaShopBundle\Entity\Shop;
use PrestaShopBundle\Entity\ShopGroup;
use PrestaShopBundle\Entity\ShopUrl;
use ReflectionProperty;

final class SearchShopsHandlerTest extends TestCase
{
    public function testSearchOnlyReturnsShopsAndGroupsTheEmployeeCanAccess(): void
    {
        $handler = $this->createHandler($this->createEmployeeContext(
            profileId: 42,
            associatedShopIds: [1],
            associatedShopGroupIds: [1],
        ));

        $result = $handler->handle(new SearchShops('shop'));

        $this->assertCount(2, $result);
        $this->assertInstanceOf(FoundShopGroup::class, $result[0]);
        $this->assertSame(1, $result[0]->getId());
        $this->assertSame('Group A', $result[0]->getName());
        $this->assertInstanceOf(FoundShop::class, $result[1]);
        $this->assertSame(1, $result[1]->getId());
        $this->assertSame('Shop A', $result[1]->getName());
    }

    public function testSearchHidesShopWhoseGroupTheEmployeeCannotAccess(): void
    {
        $handler = $this->createHandler($this->createEmployeeContext(
            profileId: 42,
            associatedShopIds: [1, 2],
            associatedShopGroupIds: [1],
        ));

        $result = $handler->handle(new SearchShops('shop'));

        $this->assertSame(['Group A', 'Shop A'], array_map(static fn ($found) => $found->getName(), $result));
    }

    public function testSearchReturnsEveryShopAndGroupForSuperAdmin(): void
    {
        $handler = $this->createHandler($this->createEmployeeContext(
            profileId: EmployeeContext::SUPER_ADMIN_PROFILE_ID,
            associatedShopIds: [],
            associatedShopGroupIds: [],
        ));

        $result = $handler->handle(new SearchShops('shop'));

        $this->assertSame(
            ['Group A', 'Group B', 'Shop A', 'Shop B'],
            array_map(static fn ($found) => $found->getName(), $result)
        );
    }

    public function testSearchReturnsNothingWithoutEmployee(): void
    {
        $handler = $this->createHandler(new EmployeeContext(null, [1, 2]));

        $this->assertSame([], $handler->handle(new SearchShops('shop')));
    }

    private function createHandler(EmployeeContext $employeeContext): SearchShopsHandler
    {
        $groupA = $this->createShopGroup(1, 'Group A');
        $groupB = $this->createShopGroup(2, 'Group B');
        $shopA = $this->createShop(1, 'Shop A', $groupA);
        $shopB = $this->createShop(2, 'Shop B', $groupB);
        $groupA->getShops()->add($shopA);
        $groupB->getShops()->add($shopB);

        $shopRepository = $this->getMockBuilder(ShopRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findBySearchTerm'])
            ->getMock();
        $shopRepository->method('findBySearchTerm')->willReturn([$shopA, $shopB]);

        $shopGroupRepository = $this->getMockBuilder(ShopGroupRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findBySearchTerm'])
            ->getMock();
        $shopGroupRepository->method('findBySearchTerm')->willReturn([$groupA, $groupB]);

        return new SearchShopsHandler($shopRepository, $shopGroupRepository, $employeeContext);
    }

    private function createEmployeeContext(int $profileId, array $associatedShopIds, array $associatedShopGroupIds): EmployeeContext
    {
        $employee = new Employee(
            id: 2,
            profileId: $profileId,
            languageId: 1,
            firstName: 'Test',
            lastName: 'Employee',
            email: 'employee@example.com',
            password: '',
            imageUrl: '',
            defaultTabId: 1,
            defaultShopId: 1,
            associatedShopIds: $associatedShopIds,
            associatedShopGroupIds: $associatedShopGroupIds,
        );

        return new EmployeeContext($employee, [1, 2]);
    }

    private function createShopGroup(int $id, string $name): ShopGroup
    {
        $shopGroup = new ShopGroup();
        $this->setId($shopGroup, $id);
        $shopGroup->setName($name);
        $shopGroup->setColor('#000000');

        return $shopGroup;
    }

    private function createShop(int $id, string $name, ShopGroup $shopGroup): Shop
    {
        $shop = new Shop();
        $this->setId($shop, $id);
        $shop->setName($name);
        $shop->setColor('#ffffff');
        $shop->setShopGroup($shopGroup);

        $shopUrl = new ShopUrl();
        $shopUrl->setMain(true);
        $shopUrl->setActive(true);
        $shop->getShopUrls()->add($shopUrl);

        return $shop;
    }

    private function setId(object $entity, int $id): void
    {
        $idProperty = new ReflectionProperty($entity, 'id');
        $idProperty->setAccessible(true);
        $idProperty->setValue($entity, $id);
    }
}
