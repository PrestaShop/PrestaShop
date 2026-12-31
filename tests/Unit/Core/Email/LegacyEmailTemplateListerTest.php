<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Email;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Email\LegacyEmailTemplateLister;
use Symfony\Component\Filesystem\Filesystem;

class LegacyEmailTemplateListerTest extends TestCase
{
    private Filesystem $filesystem;
    private string $rootDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->rootDir = sys_get_temp_dir() . '/' . uniqid('legacy_email_templates_', true);
        $this->filesystem->mkdir([
            $this->rootDir . '/mails',
            $this->rootDir . '/modules',
            $this->rootDir . '/themes',
        ]);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->rootDir);

        parent::tearDown();
    }

    public function testTemplatesOfCoreModulesAndThemesAreListed(): void
    {
        $this->addTemplate('mails/en/core_template');
        $this->addTemplate('modules/my_module/mails/en/module_template');
        $this->addTemplate('themes/parent_theme/mails/en/parent_theme_template');
        $this->addTemplate('themes/child_theme/mails/en/child_theme_template');

        $templateNames = array_keys($this->getLegacyTemplates('en'));
        sort($templateNames);

        $this->assertSame(
            ['child_theme_template', 'core_template', 'module_template', 'parent_theme_template'],
            $templateNames
        );
    }

    public function testThemeTemplatesAreListedOnlyForTheirLanguage(): void
    {
        $this->addTemplate('themes/my_theme/mails/en/theme_template');

        $this->assertArrayHasKey('theme_template', $this->getLegacyTemplates('en'));
        $this->assertSame([], $this->getLegacyTemplates('fr'));
    }

    private function addTemplate(string $path): void
    {
        $this->filesystem->dumpFile($this->rootDir . '/' . $path . '.html', 'content');
        $this->filesystem->dumpFile($this->rootDir . '/' . $path . '.txt', 'content');
    }

    private function getLegacyTemplates(string $isoCode): array
    {
        $lister = new LegacyEmailTemplateLister(
            $this->rootDir . '/mails',
            $this->rootDir . '/modules',
            $this->rootDir . '/themes'
        );

        return $lister->getLegacyTemplates($isoCode);
    }
}
