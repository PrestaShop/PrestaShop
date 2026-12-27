<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Product\Stock\Query;

use Generator;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\Query\GetProductStockMovements;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopException;
use PrestaShop\PrestaShop\Core\Exception\InvalidArgumentException;

class GetProductStockMovementsTest extends TestCase
{
    #[DataProvider('getValidValues')]
    public function testItIsSuccessfullyConstructed(
        int $productId,
        int $shopId,
        int $offset,
        int $limit
    ): void {
        $query = new GetProductStockMovements(
            $productId,
            $shopId,
            $offset,
            $limit
        );
        Assert::assertSame($productId, $query->getProductId()->getValue());
        Assert::assertSame($offset, $query->getOffset());
        Assert::assertSame($limit, $query->getLimit());
    }

    public static function getValidValues(): Generator
    {
        yield 'nominal case' => [
            'productId' => 1,
            'shopId' => 1,
            'offset' => 0,
            'limit' => 0,
        ];
        yield 'pagination case' => [
            'productId' => 10,
            'shopId' => 10,
            'offset' => 10,
            'limit' => 10,
        ];
    }

    #[DataProvider('getInvalidValues')]
    public function testItThrowsExceptionWhenInvalidValueIsProvided(
        string $exceptionClass,
        int $productId,
        int $shopId,
        int $offset,
        int $limit
    ): void {
        $this->expectException($exceptionClass);

        new GetProductStockMovements(
            $productId,
            $shopId,
            $offset,
            $limit
        );
    }

    public static function getInvalidValues(): Generator
    {
        yield 'productId is negative' => [
            'exceptionClass' => ProductConstraintException::class,
            'productId' => -1,
            'shopId' => 1,
            'offset' => 0,
            'limit' => 0,
        ];
        yield 'productId is 0' => [
            'exceptionClass' => ProductConstraintException::class,
            'productId' => 0,
            'shopId' => 1,
            'offset' => 0,
            'limit' => 0,
        ];
        yield 'shopId is zero' => [
            'exceptionClass' => ShopException::class,
            'productId' => 1,
            'shopId' => 0,
            'offset' => 0,
            'limit' => 0,
        ];
        yield 'shopId is negative' => [
            'exceptionClass' => ShopException::class,
            'productId' => 1,
            'shopId' => -1,
            'offset' => 0,
            'limit' => 0,
        ];
        yield 'offset is negative' => [
            'exceptionClass' => InvalidArgumentException::class,
            'productId' => 1,
            'shopId' => 1,
            'offset' => -1,
            'limit' => 0,
        ];
        yield 'limit is negative' => [
            'exceptionClass' => InvalidArgumentException::class,
            'productId' => 1,
            'shopId' => 1,
            'offset' => 0,
            'limit' => -1,
        ];
    }
}
