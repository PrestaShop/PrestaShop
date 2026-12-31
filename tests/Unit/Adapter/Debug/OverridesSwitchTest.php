<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Debug;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Debug\OverridesSwitch;
use Symfony\Component\Filesystem\Filesystem;

class OverridesSwitchTest extends TestCase
{
    private const ENABLED = "<?php\nif (!defined('_PS_DISABLE_OVERRIDES_')) {\n    define('_PS_DISABLE_OVERRIDES_', false);\n}\n";
    private const DISABLED = "<?php\nif (!defined('_PS_DISABLE_OVERRIDES_')) {\n    define('_PS_DISABLE_OVERRIDES_', true);\n}\n";

    private string $configDir;

    private OverridesSwitch $overridesSwitch;

    protected function setUp(): void
    {
        $this->configDir = sys_get_temp_dir() . '/' . uniqid('ps_config_');
        mkdir($this->configDir);
        $this->overridesSwitch = new OverridesSwitch($this->configDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->configDir);
    }

    public function testItDisablesAndEnablesOverridesInTheMainFile(): void
    {
        $this->write('defines.inc.php', self::ENABLED);
        $this->assertFalse($this->overridesSwitch->areOverridesDisabled());

        $this->assertTrue($this->overridesSwitch->disableOverrides(true));
        $this->assertTrue($this->overridesSwitch->areOverridesDisabled());
        $this->assertSame(self::DISABLED, $this->read('defines.inc.php'));

        $this->assertTrue($this->overridesSwitch->disableOverrides(false));
        $this->assertFalse($this->overridesSwitch->areOverridesDisabled());
        $this->assertSame(self::ENABLED, $this->read('defines.inc.php'));
    }

    public function testTheCustomFileTakesPrecedence(): void
    {
        $this->write('defines.inc.php', self::ENABLED);
        $this->write('defines_custom.inc.php', "<?php\ndefine('_PS_DISABLE_OVERRIDES_', false);\n");

        $this->assertTrue($this->overridesSwitch->disableOverrides(true));

        $this->assertTrue($this->overridesSwitch->areOverridesDisabled());
        $this->assertSame(self::ENABLED, $this->read('defines.inc.php'));
        $this->assertSame("<?php\ndefine('_PS_DISABLE_OVERRIDES_', true);\n", $this->read('defines_custom.inc.php'));
    }

    public function testACustomFileWithoutTheConstantIsLeftUntouched(): void
    {
        $custom = "<?php\n// define('_PS_DISABLE_OVERRIDES_', false);\n";
        $this->write('defines.inc.php', self::ENABLED);
        $this->write('defines_custom.inc.php', $custom);

        $this->assertTrue($this->overridesSwitch->disableOverrides(true));

        $this->assertSame(self::DISABLED, $this->read('defines.inc.php'));
        $this->assertSame($custom, $this->read('defines_custom.inc.php'));
    }

    public function testItFailsWhenTheConstantIsMissing(): void
    {
        $this->write('defines.inc.php', "<?php\n");

        $this->assertFalse($this->overridesSwitch->areOverridesDisabled());
        $this->assertFalse($this->overridesSwitch->disableOverrides(true));
    }

    public function testNothingIsWrittenWhenTheValueDoesNotChange(): void
    {
        $this->write('defines.inc.php', self::ENABLED);
        chmod($this->configDir . '/defines.inc.php', 0444);

        $this->assertTrue($this->overridesSwitch->disableOverrides(false));
    }

    private function write(string $file, string $content): void
    {
        file_put_contents($this->configDir . '/' . $file, $content);
    }

    private function read(string $file): string
    {
        return file_get_contents($this->configDir . '/' . $file);
    }
}
