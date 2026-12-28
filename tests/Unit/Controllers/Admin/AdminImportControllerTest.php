<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Controllers\Admin;

use AdminImportController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class AdminImportControllerTest extends TestCase
{
    /**
     * @dataProvider latin1Provider
     */
    public function testUtf8EncodeArrayConvertsLatin1ToUtf8(string|array $latin1, string|array $expected): void
    {
        $controller = (new ReflectionClass(AdminImportController::class))->newInstanceWithoutConstructor();

        $this->assertSame($expected, $controller->utf8EncodeArray($latin1));
    }

    public static function latin1Provider(): iterable
    {
        yield 'string' => ["Caf\xE9", 'Café'];
        yield 'array' => [["\xC9t\xE9", 'plain', ''], ['Été', 'plain', '']];
    }
}
