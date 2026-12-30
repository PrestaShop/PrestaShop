<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Db;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SpecificPrice;

class SpecificPriceTest extends TestCase
{
    private const CUSTOMER_ID = 1;
    private const PRODUCT_ID = 1;

    private ?SpecificPrice $specificPrice = null;

    protected function tearDown(): void
    {
        $this->specificPrice?->delete();
        parent::tearDown();
    }

    /**
     * The values of a field are only listed when there are fewer of them than the threshold. Their number is read
     * from EXPLAIN, whose default format has no "rows" column since MySQL 9.5 (TREE).
     */
    public function testFilterOutFieldThresholdDoesNotDependOnDefaultExplainFormat(): void
    {
        $db = Db::getInstance();
        $variables = $db->executeS('SHOW SESSION VARIABLES LIKE "explain_format"', true, false);
        if (empty($variables)) {
            $this->markTestSkipped('This database server has no explain_format variable.');
        }

        $this->specificPrice = $this->createCustomerSpecificPrice();
        $filterOutField = new ReflectionMethod(SpecificPrice::class, 'filterOutField');

        $db->execute('SET SESSION explain_format = "TREE"');
        try {
            $belowThreshold = $filterOutField->invoke(null, 'id_customer', self::CUSTOMER_ID + 1, 1000);
            $thresholdReached = $filterOutField->invoke(null, 'id_customer', self::CUSTOMER_ID + 1, 1);
        } finally {
            $db->execute('SET SESSION explain_format = "' . pSQL($variables[0]['Value']) . '"');
        }

        $this->assertSame('AND `id_customer` = 0 ', $belowThreshold);
        $this->assertStringContainsString((string) (self::CUSTOMER_ID + 1), $thresholdReached);
    }

    private function createCustomerSpecificPrice(): SpecificPrice
    {
        $specificPrice = new SpecificPrice();
        $specificPrice->id_product = self::PRODUCT_ID;
        $specificPrice->id_shop = 0;
        $specificPrice->id_currency = 0;
        $specificPrice->id_country = 0;
        $specificPrice->id_group = 0;
        $specificPrice->id_customer = self::CUSTOMER_ID;
        $specificPrice->price = -1;
        $specificPrice->from_quantity = 1;
        $specificPrice->reduction = 0.1;
        $specificPrice->reduction_type = 'percentage';
        $specificPrice->from = '0000-00-00 00:00:00';
        $specificPrice->to = '0000-00-00 00:00:00';
        $specificPrice->add();

        return $specificPrice;
    }
}
