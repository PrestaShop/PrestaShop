<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Db;
use OrderDetail;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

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
