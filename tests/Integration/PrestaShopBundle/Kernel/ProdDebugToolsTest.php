<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Kernel;

use AdminAPIKernel;
use AdminKernel;
use AppKernel;
use FrontKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The profiler and the toolbar give access to the shop files and to the data of past requests. Only the dev and test
 * environments may load them: in prod (debug mode off) they must not exist at all, whatever the kernel.
 */
class ProdDebugToolsTest extends TestCase
{
    /**
     * @param class-string<AppKernel> $kernelClass
     */
    #[DataProvider('getKernelClasses')]
    public function testDebugToolsAreNotLoadedInProd(string $kernelClass): void
    {
        $kernel = new $kernelClass('prod', false);
        $kernel->boot();

        try {
            $this->assertArrayNotHasKey('WebProfilerBundle', $kernel->getBundles());
            $this->assertFalse($kernel->getContainer()->has('profiler'));

            $debugRoutes = array_filter(
                array_keys($kernel->getContainer()->get('router')->getRouteCollection()->all()),
                fn (string $route): bool => (bool) preg_match('/^_(wdt|profiler|preview_error)/', $route)
            );
            $this->assertSame([], $debugRoutes);
        } finally {
            $kernel->shutdown();
        }
    }

    public static function getKernelClasses(): iterable
    {
        yield [AdminKernel::class];
        yield [AdminAPIKernel::class];
        yield [FrontKernel::class];
    }
}
