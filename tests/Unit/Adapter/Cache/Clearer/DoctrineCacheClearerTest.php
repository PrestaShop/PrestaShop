<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Cache\Clearer;

use Doctrine\Common\Cache\Psr6\DoctrineProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\DoctrineCacheClearer;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class DoctrineCacheClearerTest extends TestCase
{
    public function testClearEmptiesThePool(): void
    {
        $pool = new ArrayAdapter();
        $pool->save($pool->getItem('bankwire1-1')->set('cached'));

        (new DoctrineCacheClearer($pool))->clear();

        $this->assertFalse($pool->hasItem('bankwire1-1'));
    }

    public function testDoctrineProviderIsStillAcceptedWithADeprecation(): void
    {
        $pool = new ArrayAdapter();
        $pool->save($pool->getItem('bankwire1-1')->set('cached'));
        $doctrineProvider = DoctrineProvider::wrap($pool);
        $this->assertInstanceOf(DoctrineProvider::class, $doctrineProvider);

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);
        try {
            $clearer = new DoctrineCacheClearer($doctrineProvider);
        } finally {
            restore_error_handler();
        }
        $clearer->clear();

        $this->assertCount(1, $deprecations);
        $this->assertFalse($pool->hasItem('bankwire1-1'));
    }
}
