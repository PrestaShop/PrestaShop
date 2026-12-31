<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use PHPUnit\Framework\TestCase;
use WebserviceOutputJSON;

class WebserviceOutputJSONTest extends TestCase
{
    private const NODE = [
        'objectNodeName' => 'stock_available',
        'objectsNodeName' => 'stock_availables',
    ];

    public function testSingleResourceKeepsZeroAndEmptyFields(): void
    {
        $fields = ['id' => 1085, 'quantity' => 0, 'depends_on_stock' => '0', 'location' => '', 'active' => false];
        $output = new WebserviceOutputJSON();
        foreach ($fields as $name => $value) {
            $output->renderField(['sqlId' => $name, 'value' => $value]);
        }
        $output->renderNodeFooter('stock_available', self::NODE);

        $this->assertSame(['stock_available' => $fields], json_decode($output->overrideContent(''), true));
    }

    public function testEmptyListDoesNotIncludeANullResource(): void
    {
        $_GET['display'] = 'full';
        $output = new WebserviceOutputJSON();
        $output->renderNodeFooter('stock_available', self::NODE);

        $this->assertSame(['stock_availables' => []], json_decode($output->overrideContent(''), true));
    }
}
