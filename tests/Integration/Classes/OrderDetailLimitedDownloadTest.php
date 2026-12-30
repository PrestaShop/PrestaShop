<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Db;
use InvalidArgumentException;
use OrderDetail;
use PDO;
use PrestaShopException;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;
use Throwable;

final class OrderDetailLimitedDownloadTest extends SymfonyIntegrationTestCase
{
    private int $orderDetailId;

    public static function tearDownAfterClass(): void
    {
        try {
            DatabaseDump::restoreTables(['order_detail']);
        } finally {
            parent::tearDownAfterClass();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->orderDetailId = (int) Db::getInstance()->getValue(
            'SELECT `id_order_detail` FROM `' . _DB_PREFIX_ . 'order_detail` ORDER BY `id_order_detail` ASC'
        );
        self::assertGreaterThan(0, $this->orderDetailId, 'The test needs at least one order detail in the fixtures');
        $this->setDownloadCount(0);
    }

    public function testClaimStopsAtTheLimit(): void
    {
        self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 2));
        self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 2));
        self::assertFalse(OrderDetail::claimLimitedDownload($this->orderDetailId, 2));
        self::assertSame(2, $this->getDownloadCount());
    }

    public function testClaimIsRefusedWhenTheLimitIsAlreadyReached(): void
    {
        $this->setDownloadCount(1);

        self::assertFalse(OrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, $this->getDownloadCount());
    }

    public function testClaimTreatsAnEmptyCountAsZero(): void
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'order_detail` SET `download_nb` = NULL WHERE `id_order_detail` = ' . $this->orderDetailId
        );

        self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, $this->getDownloadCount());
    }

    public function testIncrementDownloadIsUnchanged(): void
    {
        $this->setDownloadCount(5);

        self::assertTrue(OrderDetail::incrementDownload($this->orderDetailId));
        self::assertSame(6, $this->getDownloadCount());
    }

    public function testClaimCallsTheExistingIncrementOverride(): void
    {
        TrackingDownloadOrderDetail::$calls = 0;

        self::assertTrue(TrackingDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, TrackingDownloadOrderDetail::$calls);
        self::assertSame(1, $this->getDownloadCount());

        self::assertFalse(TrackingDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, TrackingDownloadOrderDetail::$calls);
    }

    public function testOverrideReturningNothingIsAccepted(): void
    {
        self::assertTrue(VoidDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, $this->getDownloadCount());
        self::assertFalse(VoidDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, $this->getDownloadCount());
    }

    public function testFailedIncrementDoesNotLeaveTheCounterLocked(): void
    {
        try {
            FailingDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1);
            self::fail('A failed increment must not authorize the download.');
        } catch (PrestaShopException $exception) {
            self::assertStringContainsString('Could not record', $exception->getMessage());
        }

        self::assertSame(0, $this->getDownloadCount());
        self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 1));
    }

    public function testThrowingOverrideDoesNotLeaveTheCounterLocked(): void
    {
        try {
            ThrowingDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1);
            self::fail('The override exception must propagate.');
        } catch (PrestaShopException $exception) {
            self::assertSame('Download override failed.', $exception->getMessage());
        }

        self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 1));
    }

    public function testClaimRejectsAnInvalidLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OrderDetail::claimLimitedDownload($this->orderDetailId, 0);
    }

    public function testClaimLeavesTheCallersTransactionOpen(): void
    {
        $connection = Db::getInstance()->getLink();
        $connection->query('START TRANSACTION');
        $connection->query('SAVEPOINT ps_download_test_outer');

        try {
            self::assertTrue(OrderDetail::claimLimitedDownload($this->orderDetailId, 1));
            self::assertSame(1, $this->getDownloadCount());

            self::assertNotFalse($connection->query('ROLLBACK TO SAVEPOINT ps_download_test_outer'));
        } finally {
            $connection->query('ROLLBACK');
        }
    }

    public function testIncrementOverrideMayManageItsOwnTransaction(): void
    {
        self::assertTrue(TransactionalDownloadOrderDetail::claimLimitedDownload($this->orderDetailId, 1));
        self::assertSame(1, $this->getDownloadCount());
    }

    private function setDownloadCount(int $count): void
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'order_detail` SET `download_nb` = ' . $count
            . ' WHERE `id_order_detail` = ' . $this->orderDetailId
        );
    }

    private function getDownloadCount(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `download_nb` FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order_detail` = ' . $this->orderDetailId
        );
    }
}

final class TrackingDownloadOrderDetail extends OrderDetail
{
    public static int $calls = 0;

    public static function incrementDownload($id_order_detail, $increment = 1)
    {
        ++self::$calls;

        return parent::incrementDownload($id_order_detail, $increment);
    }
}

final class VoidDownloadOrderDetail extends OrderDetail
{
    public static function incrementDownload($id_order_detail, $increment = 1)
    {
        parent::incrementDownload($id_order_detail, $increment);
    }
}

final class FailingDownloadOrderDetail extends OrderDetail
{
    public static function incrementDownload($id_order_detail, $increment = 1)
    {
        return false;
    }
}

final class ThrowingDownloadOrderDetail extends OrderDetail
{
    public static function incrementDownload($id_order_detail, $increment = 1)
    {
        throw new PrestaShopException('Download override failed.');
    }
}

final class TransactionalDownloadOrderDetail extends OrderDetail
{
    public static function incrementDownload($id_order_detail, $increment = 1)
    {
        $connection = Db::getInstance()->getLink();
        if ($connection instanceof PDO) {
            $connection->beginTransaction();
        } else {
            $connection->begin_transaction();
        }

        try {
            $result = parent::incrementDownload($id_order_detail, $increment);
            $connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }
}
