<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use PrestaShop\PrestaShop\Adapter\Feature\Repository\FeatureRepository;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Store\Repository\StoreRepository;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Query\FeatureQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\StoreQueryBuilder;
use PrestaShop\PrestaShop\Core\Search\Filters\FeatureFilters;
use PrestaShop\PrestaShop\Core\Search\Filters\StoreFilters;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ShopCollectionQueryBuilderTest extends KernelTestCase
{
    private const CONTEXT_LANG_ID = 1;
    private const DEFAULT_SHOP_ID = 1;
    private const OTHER_SHOP_ID = 999;

    /**
     * @dataProvider provideQueryBuilders
     */
    public function testListIsLimitedToTheShopsOfTheCollection(string $queryBuilderClass, string $repositoryClass, string $filtersClass): void
    {
        self::bootKernel();
        $queryBuilder = new $queryBuilderClass(
            self::getContainer()->get('doctrine.dbal.default_connection'),
            self::getContainer()->getParameter('database_prefix'),
            new DoctrineSearchCriteriaApplicator(),
            self::CONTEXT_LANG_ID,
            self::getContainer()->get($repositoryClass),
        );
        $count = static fn (ShopConstraint $shopConstraint): int => (int) $queryBuilder
            ->getCountQueryBuilder(new $filtersClass($shopConstraint, $filtersClass::getDefaults()))
            ->executeQuery()
            ->fetchOne();

        $defaultShopCount = $count(ShopConstraint::shop(self::DEFAULT_SHOP_ID));
        $this->assertGreaterThan(0, $defaultShopCount);
        $this->assertSame($defaultShopCount, $count(ShopCollection::shops([self::DEFAULT_SHOP_ID, self::OTHER_SHOP_ID])));
        $this->assertSame(0, $count(ShopCollection::shops([self::OTHER_SHOP_ID])));
    }

    public static function provideQueryBuilders(): iterable
    {
        yield 'features' => [FeatureQueryBuilder::class, FeatureRepository::class, FeatureFilters::class];
        yield 'stores' => [StoreQueryBuilder::class, StoreRepository::class, StoreFilters::class];
    }
}
