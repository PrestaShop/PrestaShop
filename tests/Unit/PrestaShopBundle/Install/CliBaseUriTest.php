<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Install;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class CliBaseUriTest extends TestCase
{
    /** @dataProvider baseUris */
    public function testInstallerDefinesBaseUri(array $installerArgs, string $expected): void
    {
        $script = <<<'PHP'
            $_SERVER['REQUEST_URI'] = '/install/index_cli.php';
            require 'install-dev/classes/datas.php';
            Datas::getInstance()->getAndCheckArgs($argv);
            require 'install-dev/init.php';
            ob_end_clean();
            echo __PS_BASE_URI__;
            PHP;
        $installer = new Process([PHP_BINARY, '-r', $script, '--', ...$installerArgs], dirname(__DIR__, 4));
        $installer->mustRun();

        self::assertSame($expected, $installer->getOutput());
    }

    public static function baseUris(): iterable
    {
        yield 'default root' => [[], '/'];
        yield 'explicit root' => [['--base_uri=/'], '/'];
        yield 'subdirectory' => [['--base_uri=/shop/nested/'], '/shop/nested/'];
    }
}
