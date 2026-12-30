<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Core\Module\Parser;

use Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;
use PrestaShop\PrestaShop\Core\Module\Parser\ModuleParser;
use PrestaShop\PrestaShop\Core\Module\Parser\ModuleParserException;
use PrestaShop\PrestaShop\Core\Version;

class ModuleParserTest extends TestCase
{
    private const PARSED_MODULES_FOLDER = __DIR__ . '/../../../Resources/parsed-modules/';

    /** @var string[] */
    private array $temporaryFiles = [];

    /** @var string[] */
    private array $temporaryDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (file_exists($file)) {
                @chmod($file, 0644);
                @unlink($file);
            }
        }
        $this->temporaryFiles = [];

        foreach (array_reverse($this->temporaryDirs) as $dir) {
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
        $this->temporaryDirs = [];

        parent::tearDown();
    }

    /**
     * @dataProvider getModules
     */
    public function testParseModule(string $moduleClassPath, array $expectedInfos, ?array $extractedModuleProperties = null): void
    {
        if (null !== $extractedModuleProperties) {
            $parser = new ModuleParser($extractedModuleProperties);
        } else {
            $parser = new ModuleParser();
        }
        $moduleInfos = $parser->parseModule($moduleClassPath);
        $this->assertEquals($expectedInfos, $moduleInfos);
    }

    public static function getModules(): iterable
    {
        yield 'all hard-coded in constructor' => [
            self::PARSED_MODULES_FOLDER . 'all-hard-coded.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'core version from _PS_VERSION_ defined const' => [
            self::PARSED_MODULES_FOLDER . 'defined-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => _PS_VERSION_,
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'core version from FQCN \PrestaShop\PrestaShop\Core\Version::VERSION' => [
            self::PARSED_MODULES_FOLDER . 'fqcn-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => Version::VERSION,
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'core version from FQCN PrestaShop\PrestaShop\Core\Version::VERSION, no initial backslash' => [
            self::PARSED_MODULES_FOLDER . 'cs-fixed-fqcn-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => Version::VERSION,
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'core version from Version object with use statement' => [
            self::PARSED_MODULES_FOLDER . 'use-statement-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => Version::VERSION,
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'module values from module const accessed via self' => [
            self::PARSED_MODULES_FOLDER . 'module-self-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.1.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'module values from module const accessed via static' => [
            self::PARSED_MODULES_FOLDER . 'module-static-const.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.1.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'translated values' => [
            self::PARSED_MODULES_FOLDER . 'translated-values.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'module with const arrays' => [
            self::PARSED_MODULES_FOLDER . 'module-const-array.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
        ];

        yield 'all hard-coded in constructor, limit extracted properties, without hooks' => [
            self::PARSED_MODULES_FOLDER . 'all-hard-coded.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
            ],
            [
                'name',
                'tab',
                'version',
                'ps_versions_compliancy',
            ],
        ];

        yield 'all hard-coded in constructor, limit extracted properties with hooks' => [
            self::PARSED_MODULES_FOLDER . 'all-hard-coded.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
            ],
            [
                'name',
                'tab',
                'version',
                'ps_versions_compliancy',
                'hooks',
            ],
        ];

        yield 'all hard-coded in constructor, no limitations with empty array' => [
            self::PARSED_MODULES_FOLDER . 'all-hard-coded.php',
            [
                'name' => 'bankwire',
                'tab' => 'payments_gateways',
                'version' => '2.0.0',
                'ps_versions_compliancy' => [
                    'min' => '1.7',
                    'max' => '8.2.0',
                ],
                'author' => 'PrestaShop',
                'displayName' => 'Bank wire',
                'description' => 'Accept payments for your products via bank wire transfer.',
                'author_uri' => '',
                'dependencies' => [],
                'description_full' => '',
                'is_configurable' => false,
                'need_instance' => true,
                'limited_countries' => [],
                'hooks' => [
                    'paymentReturn',
                    'paymentOptions',
                    'displayHome',
                ],
                // Additional properties
                'is_eu_compatible' => 1,
                'currencies' => true,
                'currencies_mode' => 'checkbox',
                'bootstrap' => true,
                'confirmUninstall' => 'Are you sure about removing these details?',
                'controllers' => [
                    'payment',
                    'validation',
                ],
            ],
            // Empty array means all the properties set in the constructor are extracted
            [],
        ];
    }

    public function testNoConstructor(): void
    {
        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module constructor not found');

        $parser = new ModuleParser();
        $parser->parseModule(self::PARSED_MODULES_FOLDER . 'no-constructor.php');
    }

    public function testPropertiesStringExpected(): void
    {
        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('List of extracted properties is expected to be an array of string');

        new ModuleParser([1, 2]);
    }

    public function testModuleFileNotFound(): void
    {
        $moduleClassPath = self::PARSED_MODULES_FOLDER . 'no-found.php';
        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module file not found: ' . $moduleClassPath);

        $parser = new ModuleParser();
        $parser->parseModule($moduleClassPath);
    }

    public function testCannotParseInvalid(): void
    {
        // This one was not named with php extension or PHPSTan goes crazy
        $moduleClassPath = self::PARSED_MODULES_FOLDER . 'cannot-parse.php.txt';
        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Could not parse module file: ' . $moduleClassPath);

        $parser = new ModuleParser();
        $parser->parseModule($moduleClassPath);
    }

    public function testCannotParseEmpty(): void
    {
        $moduleClassPath = self::PARSED_MODULES_FOLDER . 'empty.php';
        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Could not parse module file: ' . $moduleClassPath);

        $parser = new ModuleParser();
        $parser->parseModule($moduleClassPath);
    }

    public function testDirectoryPathThrowsModuleParserException(): void
    {
        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Could not read module file: ' . self::PARSED_MODULES_FOLDER);

        $parser->parseModule(self::PARSED_MODULES_FOLDER);
    }

    public function testDumpModuleNodesDirectoryPathThrowsModuleParserException(): void
    {
        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Could not read module file: ' . self::PARSED_MODULES_FOLDER);

        $parser->dumpModuleNodes(self::PARSED_MODULES_FOLDER);
    }

    public function testUnreadableFileThrowsModuleParserException(): void
    {
        $file = $this->createTemporaryModuleFile('<?php class UnreadableMod { public function __construct() {} }');
        if (!@chmod($file, 0000)) {
            $this->markTestSkipped('Unable to remove read permissions on temporary file.');
        }

        if (is_readable($file)) {
            $this->markTestSkipped('Current user can still read chmod 0000 files (e.g. root).');
        }

        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Could not read module file: ' . $file);

        $parser->parseModule($file);
    }

    public function testNullBytePathThrowsModuleParserException(): void
    {
        $path = self::PARSED_MODULES_FOLDER . "invalid\0path.php";
        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module file not found: ' . $path);

        $parser->parseModule($path);
    }

    public function testDoesNotTriggerAutoloaderForUnusedUseImports(): void
    {
        $autoloadedClasses = [];
        $autoloader = static function (string $class) use (&$autoloadedClasses): void {
            if (str_starts_with($class, 'Tests\\ModuleParserSpy\\')) {
                $autoloadedClasses[] = $class;
                throw new Error('Unexpected autoload for ' . $class);
            }
        };

        spl_autoload_register($autoloader);

        try {
            $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
use Tests\ModuleParserSpy\UnusedDependency;
use Tests\ModuleParserSpy\{AnotherUnused as AliasUnused};

class SpyMod extends Module
{
    public function __construct()
    {
        $this->name = 'spymod';
        $this->version = '1.2.3';
    }
}
PHP
            );

            $parser = new ModuleParser();
            $infos = $parser->parseModule($file);

            $this->assertSame([], $autoloadedClasses);
            $this->assertSame('spymod', $infos['name']);
            $this->assertSame('1.2.3', $infos['version']);
        } finally {
            spl_autoload_unregister($autoloader);
        }
    }

    public function testBrokenAutoloaderDuringExternalClassConstFetchDoesNotCrash(): void
    {
        $autoloader = static function (string $class): void {
            if ($class === 'Tests\\ModuleParserBroken\\ExplodingDependency') {
                throw new Error('Simulated missing parent class during autoload');
            }
        };

        spl_autoload_register($autoloader);

        try {
            $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
use Tests\ModuleParserBroken\ExplodingDependency;

class SafeMod extends Module
{
    public function __construct()
    {
        $this->name = 'safemod';
        $this->version = '2.0.0';
        $this->author_uri = ExplodingDependency::URI;
    }
}
PHP
            );

            $parser = new ModuleParser();
            $infos = $parser->parseModule($file);

            $this->assertSame('safemod', $infos['name']);
            $this->assertSame('2.0.0', $infos['version']);
            $this->assertSame('', $infos['author_uri']);
        } finally {
            spl_autoload_unregister($autoloader);
        }
    }

    /**
     * @dataProvider provideUseAliasCases
     */
    public function testGroupUseAndAliasedNamespaceImports(string $code, ?string $expectedVersion): void
    {
        $file = $this->createTemporaryModuleFile($code);
        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame($expectedVersion, $infos['version'] ?? null);
    }

    public static function provideUseAliasCases(): iterable
    {
        yield 'group use import' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\{Version};

class GroupUseMod extends Module
{
    public function __construct()
    {
        $this->version = Version::VERSION;
    }
}
PHP,
            Version::VERSION,
        ];

        yield 'group use with alias and case-insensitive reference' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\{Version as PsVersion};

class GroupAliasMod extends Module
{
    public function __construct()
    {
        $this->version = psversion::VERSION;
    }
}
PHP,
            Version::VERSION,
        ];

        yield 'namespace prefix alias import' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core;

class PrefixAliasMod extends Module
{
    public function __construct()
    {
        $this->version = Core\Version::VERSION;
    }
}
PHP,
            Version::VERSION,
        ];

        yield 'mixed group use skips function and const imports' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\{function Core\ignoredFn, const Core\IGNORED_CONST, Core\Version};

class MixedGroupUseMod extends Module
{
    public function __construct()
    {
        $this->version = Version::VERSION;
    }
}
PHP,
            Version::VERSION,
        ];

        yield 'use function and use const do not overwrite class alias' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\Version;
use function strlen as Version;
use const PHP_EOL as Version;

class NonClassUseMod extends Module
{
    public function __construct()
    {
        $this->version = Version::VERSION;
    }
}
PHP,
            Version::VERSION,
        ];

        yield 'fully qualified name is not shadowed by class alias' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\Version as NonExistentGlobalClass;

class FqcnMod extends Module
{
    public function __construct()
    {
        $this->version = \NonExistentGlobalClass::VERSION;
    }
}
PHP,
            null,
        ];

        yield 'external interface constant resolves cleanly' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;

class InterfaceConstMod extends Module
{
    public function __construct()
    {
        $this->version = LocaleInterface::NUMBERING_SYSTEM_LATIN;
    }
}
PHP,
            LocaleInterface::NUMBERING_SYSTEM_LATIN,
        ];
    }

    /**
     * @dataProvider provideDynamicClassConstCases
     */
    public function testDynamicClassConstExpressionsDoNotCrash(string $code, ?string $expectedVersion): void
    {
        $keywordAutoloadCalls = [];
        $autoloader = static function (string $class) use (&$keywordAutoloadCalls): void {
            if (in_array(strtolower($class), ['self', 'static', 'parent'], true)) {
                $keywordAutoloadCalls[] = $class;
            }
        };

        spl_autoload_register($autoloader);

        try {
            $file = $this->createTemporaryModuleFile($code);
            $parser = new ModuleParser();
            $infos = $parser->parseModule($file);

            $this->assertSame([], $keywordAutoloadCalls);
            $this->assertSame($expectedVersion, $infos['version'] ?? null);
        } finally {
            spl_autoload_unregister($autoloader);
        }
    }

    public static function provideDynamicClassConstCases(): iterable
    {
        yield '$this::CONST resolves module constant' => [
            <<<'PHP'
<?php
class ThisConstMod extends Module
{
    public const VERSION = '2.4.0';

    public function __construct()
    {
        $this->version = $this::VERSION;
    }
}
PHP,
            '2.4.0',
        ];

        yield '$other::CONST degrades to null without crashing' => [
            <<<'PHP'
<?php
class OtherVarConstMod extends Module
{
    public function __construct()
    {
        $this->version = $other::VERSION;
    }
}
PHP,
            null,
        ];

        yield 'dynamic constant name on self does not crash' => [
            <<<'PHP'
<?php
class DynamicSelfConstMod extends Module
{
    public function __construct()
    {
        $this->version = self::{$constName};
    }
}
PHP,
            null,
        ];

        yield 'dynamic constant name on external class does not crash' => [
            <<<'PHP'
<?php
class DynamicExternalConstMod extends Module
{
    public function __construct()
    {
        $this->version = \PrestaShop\PrestaShop\Core\Version::{$constName};
    }
}
PHP,
            null,
        ];

        yield 'uppercase SELF keyword resolves without autoloading' => [
            <<<'PHP'
<?php
class UpperSelfMod extends Module
{
    public const VERSION = '3.1.0';

    public function __construct()
    {
        $this->version = SELF::VERSION;
    }
}
PHP,
            '3.1.0',
        ];

        yield 'uppercase STATIC keyword resolves without autoloading' => [
            <<<'PHP'
<?php
class UpperStaticMod extends Module
{
    public const VERSION = '3.2.0';

    public function __construct()
    {
        $this->version = STATIC::VERSION;
    }
}
PHP,
            '3.2.0',
        ];

        yield 'parent keyword returns null without autoloading' => [
            <<<'PHP'
<?php
class ParentConstMod extends Module
{
    public function __construct()
    {
        $this->version = parent::VERSION;
    }
}
PHP,
            null,
        ];

        yield '::class fetch returns null cleanly' => [
            <<<'PHP'
<?php
use PrestaShop\PrestaShop\Core\Version;

class ClassPseudoConstMod extends Module
{
    public function __construct()
    {
        $this->version = Version::class;
    }
}
PHP,
            null,
        ];
    }

    /**
     * @dataProvider provideMethodCallCases
     */
    public function testDynamicMethodCallsFirstClassCallablesAndArguments(string $code, string $expectedDisplayName): void
    {
        $file = $this->createTemporaryModuleFile($code);
        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame($expectedDisplayName, $infos['displayName']);
    }

    public static function provideMethodCallCases(): iterable
    {
        yield 'PHP 8.1 first-class callable on trans does not crash' => [
            <<<'PHP'
<?php
class FirstClassCallableMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->trans(...);
    }
}
PHP,
            '',
        ];

        yield 'dynamic expression method name does not crash' => [
            <<<'PHP'
<?php
class DynamicExprMethodMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->{$a . $b}('Ignored');
    }
}
PHP,
            '',
        ];

        yield 'dynamic variable named $trans is not treated as trans()' => [
            <<<'PHP'
<?php
class DynamicVarMethodMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->$trans('Wrong');
    }
}
PHP,
            '',
        ];

        yield 'case-insensitive Trans() and L() method names' => [
            <<<'PHP'
<?php
class CaseMethodMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->Trans('Upper Trans', [], 'Modules.Test.Admin');
    }
}
PHP,
            'Upper Trans',
        ];

        yield 'named arguments on trans() resolve id parameter' => [
            <<<'PHP'
<?php
class NamedTransMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->trans(domain: 'Modules.Test.Admin', id: 'Named Display');
    }
}
PHP,
            'Named Display',
        ];

        yield 'named arguments on l() resolve string parameter' => [
            <<<'PHP'
<?php
class NamedLMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->l(locale: 'en', string: 'Legacy Named');
    }
}
PHP,
            'Legacy Named',
        ];

        yield 'named arguments without id return default empty string' => [
            <<<'PHP'
<?php
class MissingNamedArgMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->trans(domain: 'Modules.Test.Admin');
    }
}
PHP,
            '',
        ];

        yield 'unpacked arguments on trans() are ignored' => [
            <<<'PHP'
<?php
class UnpackArgMod extends Module
{
    public function __construct()
    {
        $this->displayName = $this->trans(...['Not A String', []]);
    }
}
PHP,
            '',
        ];
    }

    public function testAnonymousClassDoesNotShadowModuleConstructorOrLeakHooks(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class RealModule extends Module
{
    public function __construct()
    {
        $this->name = 'realmodule';
        $this->version = '1.4.0';
    }

    public function getHelper(): object
    {
        return new class() {
            public function __construct()
            {
            }

            public function hookInjectedFromAnonymousClass(): void
            {
            }
        };
    }

    public function hookDisplayHome(): void
    {
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('realmodule', $infos['name']);
        $this->assertSame('1.4.0', $infos['version']);
        $this->assertSame(['displayHome'], $infos['hooks']);
    }

    public function testHelperClassAndTopLevelConstantsDoNotShadowModule(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
const VERSION = '8.8.8';

class HelperBefore
{
    public const VERSION = '9.9.9';

    public function __construct()
    {
        $this->version = self::VERSION;
    }

    public function hookFromHelper(): void
    {
    }
}

class targetmod extends Module
{
    public const VERSION = '1.5.0';

    public function __construct()
    {
        $this->name = 'targetmod';
        $this->version = self::VERSION;
    }

    public function hookDisplayFooter(): void
    {
    }
}

class HelperAfter
{
    public const VERSION = '7.7.7';

    public function __construct()
    {
    }
}
PHP,
            'targetmod.php'
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('targetmod', $infos['name']);
        $this->assertSame('1.5.0', $infos['version']);
        $this->assertSame(['displayFooter'], $infos['hooks']);
    }

    public function testClassDeclaredInsideConditionalGuardIsParsed(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
if (!class_exists('GuardedMod')) {
    class GuardedMod extends Module
    {
        public function __construct()
        {
            $this->name = 'guardedmod';
            $this->version = '1.0.5';
        }
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('guardedmod', $infos['name']);
        $this->assertSame('1.0.5', $infos['version']);
    }

    public function testClassDeclaredInsideBracedDeclareBlockIsParsed(): void
    {
        $topLevelFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
declare(ticks=1) {
    class DeclareBlockMod extends Module
    {
        public function __construct()
        {
            $this->name = 'declareblockmod';
            $this->version = '1.0.6';
        }
    }
}
PHP
        );

        $namespacedFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
namespace MyVendor\DeclareBlockNs;

use PrestaShop\PrestaShop\Core\Version;

declare(ticks=1) {
    class NsDeclareBlockMod extends \Module
    {
        public function __construct()
        {
            $this->name = 'nsdeclareblockmod';
            $this->version = Version::VERSION;
        }
    }
}
PHP
        );

        $parser = new ModuleParser();

        $topLevelInfos = $parser->parseModule($topLevelFile);
        $this->assertSame('declareblockmod', $topLevelInfos['name']);
        $this->assertSame('1.0.6', $topLevelInfos['version']);

        $namespacedInfos = $parser->parseModule($namespacedFile);
        $this->assertSame('nsdeclareblockmod', $namespacedInfos['name']);
        $this->assertSame(Version::VERSION, $namespacedInfos['version']);
    }

    public function testClassNestedInsideMethodBodyIsIgnored(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class NoCtorOuter extends Module
{
    public function helper(): void
    {
        if (!class_exists('NestedHelper')) {
            class NestedHelper
            {
                public function __construct()
                {
                    $this->version = '9.9.9';
                }
            }
        }
    }
}
PHP
        );

        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module constructor not found');

        $parser->parseModule($file);
    }

    public function testAbstractConstructorThrowsModuleParserException(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
abstract class AbstractMod extends Module
{
    abstract public function __construct();
}
PHP
        );

        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module constructor not found');

        $parser->parseModule($file);
    }

    public function testInterfaceWithConstructorThrowsModuleParserException(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
interface ModuleLikeInterface
{
    public function __construct();
}
PHP
        );

        $parser = new ModuleParser();

        $this->expectException(ModuleParserException::class);
        $this->expectExceptionMessage('Module constructor not found');

        $parser->parseModule($file);
    }

    public function testCaseInsensitiveConstructorNameIsRecognized(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class UpperCtorMod extends Module
{
    public function __Construct()
    {
        $this->name = 'upperctormod';
        $this->version = '1.1.0';
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('upperctormod', $infos['name']);
        $this->assertSame('1.1.0', $infos['version']);
    }

    public function testExtractHooksSkipsNonPublicAndBareHookMethod(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class HookVisibilityMod extends Module
{
    public function __construct()
    {
        $this->name = 'hookvisibilitymod';
        $this->version = '1.0.0';
    }

    public function hookDisplayHeader(): void
    {
    }

    function hookDisplayFooter(): void
    {
    }

    public function hook(): void
    {
    }

    private function hookPrivateHelper(): void
    {
    }

    protected function hookProtectedHelper(): void
    {
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame(['displayHeader', 'displayFooter'], $infos['hooks']);
    }

    public function testFalsyModuleConstantsArePreserved(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class FalsyConstMod extends Module
{
    public const NEED_INSTANCE = 0;
    public const IS_CONFIGURABLE = false;
    public const AUTHOR_URI = '';

    public function __construct()
    {
        $this->name = 'falsyconstmod';
        $this->version = '1.0.0';
        $this->need_instance = self::NEED_INSTANCE;
        $this->is_configurable = self::IS_CONFIGURABLE;
        $this->author_uri = self::AUTHOR_URI;
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame(0, $infos['need_instance']);
        $this->assertFalse($infos['is_configurable']);
        $this->assertSame('', $infos['author_uri']);
    }

    public function testMultiLevelAndReverseOrderedModuleConstantChains(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class ChainedConstMod extends Module
{
    public const VERSION = self::INTERMEDIATE_VERSION;
    public const INTERMEDIATE_VERSION = self::BASE_VERSION;
    public const BASE_VERSION = '3.4.5';

    public function __construct()
    {
        $this->version = self::VERSION;
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('3.4.5', $infos['version']);
    }

    public function testForwardReferencedConstantsInsideArraysAndSpreads(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class ForwardArrayConstMod extends Module
{
    public const PS_VERSIONS_COMPLIANCY = [
        'min' => self::MIN_PS_VERSION,
        'max' => self::MAX_PS_VERSION,
    ];
    public const SPREAD_COMPLIANCY = [
        ...self::BASE_COMPLIANCY,
        'max' => self::MAX_PS_VERSION,
    ];
    public const FALSY_VALUES = [
        'zero' => self::ZERO_CONST,
        'off' => self::FALSE_CONST,
        'empty' => self::EMPTY_CONST,
        'null' => self::NULL_CONST,
    ];
    public const BASE_COMPLIANCY = ['min' => self::MIN_PS_VERSION];
    public const MIN_PS_VERSION = self::BASE_MIN_PS_VERSION;
    public const BASE_MIN_PS_VERSION = '8.0.0';
    public const MAX_PS_VERSION = '9.2.0';
    public const ZERO_CONST = 0;
    public const FALSE_CONST = false;
    public const EMPTY_CONST = '';
    public const NULL_CONST = null;

    public function __construct()
    {
        $this->name = 'forwardarrayconstmod';
        $this->version = '1.0.0';
        $this->ps_versions_compliancy = self::PS_VERSIONS_COMPLIANCY;
        $this->spread_compliancy = self::SPREAD_COMPLIANCY;
        $this->falsy_values = self::FALSY_VALUES;
        $this->need_instance = self::ZERO_CONST;
        $this->is_configurable = self::FALSE_CONST;
        $this->author_uri = self::EMPTY_CONST;
    }
}
PHP
        );

        $parser = new ModuleParser([]);
        $infos = $parser->parseModule($file);

        $this->assertSame(['min' => '8.0.0', 'max' => '9.2.0'], $infos['ps_versions_compliancy']);
        $this->assertSame(['min' => '8.0.0', 'max' => '9.2.0'], $infos['spread_compliancy']);
        $this->assertSame(
            ['zero' => 0, 'off' => false, 'empty' => '', 'null' => null],
            $infos['falsy_values']
        );
        $this->assertSame(0, $infos['need_instance']);
        $this->assertFalse($infos['is_configurable']);
        $this->assertSame('', $infos['author_uri']);
    }

    public function testCyclicModuleConstantsTerminateCleanly(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class CyclicConstMod extends Module
{
    public const A = self::B;
    public const B = self::A;

    public function __construct()
    {
        $this->name = 'cyclicconstmod';
        $this->version = self::A;
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('cyclicconstmod', $infos['name']);
        $this->assertArrayNotHasKey('version', $infos);
    }

    public function testCyclicArrayConstantsTerminateCleanly(): void
    {
        $deepConstants = [];
        for ($i = 0; $i < 30; ++$i) {
            $next = ($i + 1) % 30;
            $deepConstants[] = sprintf('    public const C%d = [self::C%d, self::C%d];', $i, $next, $next);
        }

        $code = "<?php\nclass CyclicArrayConstMod extends Module\n{\n"
            . "    public const A = [self::B, self::B];\n"
            . "    public const B = [self::A, self::A];\n"
            . implode("\n", $deepConstants) . "\n"
            . "    public const VALID_VERSION = '2.3.4';\n\n"
            . "    public function __construct()\n"
            . "    {\n"
            . "        \$this->name = 'cyclicarrayconstmod';\n"
            . "        \$this->version = self::VALID_VERSION;\n"
            . "        \$this->dependencies = self::A;\n"
            . "    }\n"
            . "}\n";

        $file = $this->createTemporaryModuleFile($code);

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('cyclicarrayconstmod', $infos['name']);
        $this->assertSame('2.3.4', $infos['version']);
        $this->assertIsArray($infos['dependencies']);
    }

    public function testFourWayCyclicArrayDagTerminatesCleanly(): void
    {
        $dagConstants = [];
        for ($i = 0; $i < 50; ++$i) {
            $next = ($i + 1) % 50;
            $dagConstants[] = sprintf(
                '    public const C%d = [self::C%d, self::C%d, self::C%d, self::C%d];',
                $i,
                $next,
                $next,
                $next,
                $next
            );
        }

        $code = "<?php\nclass FourWayCyclicDagMod extends Module\n{\n"
            . implode("\n", $dagConstants) . "\n"
            . "    public const VALID_VERSION = '2.3.4';\n\n"
            . "    public function __construct()\n"
            . "    {\n"
            . "        \$this->name = 'fourwaycyclicdagmod';\n"
            . "        \$this->version = self::VALID_VERSION;\n"
            . "        \$this->dependencies = self::C0;\n"
            . "    }\n"
            . "}\n";

        $file = $this->createTemporaryModuleFile($code);

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('fourwaycyclicdagmod', $infos['name']);
        $this->assertSame('2.3.4', $infos['version']);
        $this->assertTrue(is_array($infos['dependencies']));
        $this->assertSame(4, count($infos['dependencies']));
    }

    public function testDepthLimitedConstantReferenceDoesNotPoisonTargetConstants(): void
    {
        $nested30Scalar = str_repeat('[', 30) . 'self::SCALAR_TARGET' . str_repeat(']', 30);
        $nested30Array = str_repeat('[', 30) . 'self::ARRAY_TARGET' . str_repeat(']', 30);
        $nested29Partial = str_repeat('[', 29) . 'self::PARTIAL_ARRAY_TARGET' . str_repeat(']', 29);

        $code = <<<PHP
<?php
class DepthNonPoisonMod extends Module
{
    public const DEEP_SCALAR = {$nested30Scalar};
    public const DEEP_ARRAY = {$nested30Array};
    public const DEEP_PARTIAL = {$nested29Partial};
    public const SCALAR_TARGET = self::REAL_VERSION;
    public const REAL_VERSION = '1.2.3';
    public const ARRAY_TARGET = ['min' => '8.0.0', 'max' => '9.2.0'];
    public const PARTIAL_ARRAY_TARGET = ['min' => self::MIN_VERSION];
    public const MIN_VERSION = '8.0.0';

    public function __construct()
    {
        \$this->name = 'depthnonpoisonmod';
        \$this->version = self::SCALAR_TARGET;
        \$this->ps_versions_compliancy = self::ARRAY_TARGET;
        \$this->partial_compliancy = self::PARTIAL_ARRAY_TARGET;
    }
}
PHP;

        $file = $this->createTemporaryModuleFile($code);

        $parser = new ModuleParser([]);
        $infos = $parser->parseModule($file);

        $this->assertSame('depthnonpoisonmod', $infos['name']);
        $this->assertSame('1.2.3', $infos['version']);
        $this->assertSame(['min' => '8.0.0', 'max' => '9.2.0'], $infos['ps_versions_compliancy']);
        $this->assertSame(['min' => '8.0.0'], $infos['partial_compliancy']);
    }

    public function testLongConstantChainDoesNotPoisonReachableConstants(): void
    {
        $chainConstants = [];
        for ($i = 0; $i < 35; ++$i) {
            $chainConstants[] = sprintf('    public const C%d = self::C%d;', $i, $i + 1);
        }
        $chainConstants[] = "    public const C35 = '9.9.9';";

        $code = "<?php\nclass LongChainNonPoisonMod extends Module\n{\n"
            . implode("\n", $chainConstants) . "\n\n"
            . "    public function __construct()\n"
            . "    {\n"
            . "        \$this->name = 'longchainnonpoisonmod';\n"
            . "        \$this->version = self::C30;\n"
            . "        \$this->author = self::C35;\n"
            . "        \$this->unreachable = self::C0;\n"
            . "    }\n"
            . "}\n";

        $file = $this->createTemporaryModuleFile($code);

        $parser = new ModuleParser([]);
        $infos = $parser->parseModule($file);

        $this->assertSame('longchainnonpoisonmod', $infos['name']);
        $this->assertSame('9.9.9', $infos['version']);
        $this->assertSame('9.9.9', $infos['author']);
        $this->assertArrayNotHasKey('unreachable', $infos);
    }

    public function testOwnClassNameConstantResolvesFromAst(): void
    {
        $globalFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class OwnClassConstMod extends Module
{
    public const VERSION = '2.5.0';

    public function __construct()
    {
        $this->version = OwnClassConstMod::VERSION;
    }
}
PHP
        );

        $namespacedFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
namespace MyVendor\MyModule;

class OwnNamespacedMod extends \Module
{
    public const VERSION = '2.6.0';

    public function __construct()
    {
        $this->version = OwnNamespacedMod::VERSION;
        $this->author = \MyVendor\MyModule\OwnNamespacedMod::VERSION;
    }
}
PHP
        );

        $parser = new ModuleParser();

        $globalInfos = $parser->parseModule($globalFile);
        $this->assertSame('2.5.0', $globalInfos['version']);

        $nsInfos = $parser->parseModule($namespacedFile);
        $this->assertSame('2.6.0', $nsInfos['version']);
        $this->assertSame('2.6.0', $nsInfos['author']);
    }

    public function testArrayEvaluationHandlesFloatKeysBoolKeysSpreadAndMixedIndices(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class ArrayEdgeMod extends Module
{
    public const BASE_COMPLIANCY = ['min' => '1.7'];

    public function __construct()
    {
        $this->name = 'arrayedgemod';
        $this->version = '1.0.0';
        $this->ps_versions_compliancy = [...self::BASE_COMPLIANCY, 'max' => '9.2.0'];
        $this->dependencies = [...$dynamicDependencies];
        $this->limited_countries = [1.5 => 'dropped', 'min' => 'FR', 'ES'];
        $this->bool_keys = [true => 'yes', false => 'no'];
    }
}
PHP
        );

        $parser = new ModuleParser([]);
        $infos = $parser->parseModule($file);

        $this->assertSame(['min' => '1.7', 'max' => '9.2.0'], $infos['ps_versions_compliancy']);
        $this->assertSame([], $infos['dependencies']);
        $this->assertSame(['min' => 'FR', 0 => 'ES'], $infos['limited_countries']);
        $this->assertSame([1 => 'yes', 0 => 'no'], $infos['bool_keys']);
    }

    /**
     * @dataProvider provideMaxIntArrayKeyCases
     */
    public function testArrayEvaluationWithMaxIntKeyDoesNotCrash(string $arrayExpr, array $expected): void
    {
        $code = <<<PHP
<?php
class MaxIntArrayMod extends Module
{
    public const EXTRA = ['b', 'keep' => 'ok'];

    public function __construct()
    {
        \$this->name = 'maxintarraymod';
        \$this->dependencies = {$arrayExpr};
    }
}
PHP;
        $file = $this->createTemporaryModuleFile($code);
        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('maxintarraymod', $infos['name']);
        $this->assertSame($expected, $infos['dependencies']);
    }

    public static function provideMaxIntArrayKeyCases(): iterable
    {
        $maxInt = (string) PHP_INT_MAX;
        $maxIntMinusOne = (string) (PHP_INT_MAX - 1);

        yield 'PHP_INT_MAX constant key followed by unkeyed element' => [
            "[PHP_INT_MAX => 'a', 'b']",
            [PHP_INT_MAX => 'a'],
        ];

        yield 'literal max integer key followed by unkeyed element' => [
            "[{$maxInt} => 'a', 'b']",
            [PHP_INT_MAX => 'a'],
        ];

        yield 'canonical numeric string max integer key followed by unkeyed element' => [
            "['{$maxInt}' => 'a', 'b']",
            [PHP_INT_MAX => 'a'],
        ];

        yield 'PHP_INT_MAX - 1 key followed by two unkeyed elements' => [
            "[{$maxIntMinusOne} => 'a', 'b', 'c']",
            [PHP_INT_MAX - 1 => 'a', PHP_INT_MAX => 'b'],
        ];

        yield 'PHP_INT_MAX key followed by array spread with integer and string keys' => [
            "[PHP_INT_MAX => 'a', ...self::EXTRA]",
            [PHP_INT_MAX => 'a', 'keep' => 'ok'],
        ];

        yield 'PHP_INT_MAX key followed by explicit 0 key and unkeyed element' => [
            "[PHP_INT_MAX => 'a', 0 => 'x', 'b']",
            [PHP_INT_MAX => 'a', 0 => 'x'],
        ];
    }

    public function testDeeplyNestedArrayExpressionIsBounded(): void
    {
        $nested = str_repeat('[', 80) . "'leaf'" . str_repeat(']', 80);
        $file = $this->createTemporaryModuleFile(
            '<?php class DeepMod extends Module { public function __construct() { $this->dependencies = ' . $nested . '; } }'
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $depth = 0;
        $cursor = $infos['dependencies'];
        while (is_array($cursor)) {
            ++$depth;
            $cursor = $cursor[0] ?? null;
        }

        $this->assertLessThanOrEqual(32, $depth);
        $this->assertNull($cursor);
    }

    public function testArraySpreadExpansionIsBounded(): void
    {
        $spreadConstants = [];
        for ($i = 0; $i < 10; ++$i) {
            $next = $i + 1;
            $spreadConstants[] = sprintf(
                '    public const S%d = [...self::S%d, ...self::S%d, ...self::S%d, ...self::S%d];',
                $i,
                $next,
                $next,
                $next,
                $next
            );
        }
        $spreadConstants[] = "    public const S10 = ['a', 'b', 'c', 'd'];";

        $code = "<?php\nclass BoundedSpreadMod extends Module\n{\n"
            . implode("\n", $spreadConstants) . "\n\n"
            . "    public function __construct()\n"
            . "    {\n"
            . "        \$this->name = 'boundedspreadmod';\n"
            . "        \$this->version = '1.0.0';\n"
            . "        \$this->dependencies = self::S0;\n"
            . "        \$this->extra_spread = [...self::S6, 'extra'];\n"
            . "    }\n"
            . "}\n";

        $file = $this->createTemporaryModuleFile($code);

        $parser = new ModuleParser([]);
        $infos = $parser->parseModule($file);

        $this->assertSame('boundedspreadmod', $infos['name']);
        $this->assertSame('1.0.0', $infos['version']);
        $this->assertIsArray($infos['dependencies']);
        $this->assertCount(1024, $infos['dependencies']);
        $this->assertSame('a', $infos['dependencies'][0]);
        $this->assertIsArray($infos['extra_spread']);
        $this->assertCount(1024, $infos['extra_spread']);
    }

    public function testMultiNamespaceFileIsolatesAliasesToModuleNamespace(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
namespace HelperNamespace {
    use Some\Wrong\Version;

    class Helper
    {
    }
}

namespace ModuleNamespace {
    use PrestaShop\PrestaShop\Core\Version;

    class MultiNsMod extends \Module
    {
        public function __construct()
        {
            $this->name = 'multinsmod';
            $this->version = Version::VERSION;
        }
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertSame('multinsmod', $infos['name']);
        $this->assertSame(Version::VERSION, $infos['version']);
    }

    public function testNamespacedModuleResolvesGlobalConstantsAndLiterals(): void
    {
        $file = $this->createTemporaryModuleFile(<<<'PHP'
<?php
namespace MyVendor\GlobalConstMod;

class GlobalConstMod extends \Module
{
    public function __construct()
    {
        $this->name = 'globalconstmod';
        $this->version = '1.0.0';
        $this->is_configurable = false;
        $this->need_instance = true;
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => _PS_VERSION_];
    }
}
PHP
        );

        $parser = new ModuleParser();
        $infos = $parser->parseModule($file);

        $this->assertFalse($infos['is_configurable']);
        $this->assertTrue($infos['need_instance']);
        $this->assertSame(['min' => '9.0.0', 'max' => _PS_VERSION_], $infos['ps_versions_compliancy']);
    }

    public function testParserInstanceResetsStateBetweenCalls(): void
    {
        $namespacedFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
namespace StatefulVendor\StatefulMod;

class StatefulMod extends \Module
{
    public const VERSION = '5.0.0';

    public function __construct()
    {
        $this->version = StatefulMod::VERSION;
    }
}
PHP
        );

        $invalidFile = $this->createTemporaryModuleFile('<?php class InvalidSyntax {');

        $globalFile = $this->createTemporaryModuleFile(<<<'PHP'
<?php
class PlainGlobalMod extends Module
{
    public function __construct()
    {
        $this->name = 'plainglobalmod';
        $this->version = \PrestaShop\PrestaShop\Core\Version::VERSION;
    }
}
PHP
        );

        $parser = new ModuleParser();

        $first = $parser->parseModule($namespacedFile);
        $this->assertSame('5.0.0', $first['version']);

        try {
            $parser->parseModule($invalidFile);
            $this->fail('Expected ModuleParserException for invalid syntax file.');
        } catch (ModuleParserException) {
            // Expected exception should not leave stale parser state.
        }

        $third = $parser->parseModule($globalFile);
        $this->assertSame('plainglobalmod', $third['name']);
        $this->assertSame(Version::VERSION, $third['version']);
    }

    public function testSubclassNonStringClassAliasesDoNotCauseTypeError(): void
    {
        $parser = new class() extends ModuleParser {
            public function exposeGetClassConstValue(Expr\ClassConstFetch $constFetch, array $classAliases, array $classConstants): mixed
            {
                return $this->getClassConstValue($constFetch, $classAliases, $classConstants);
            }
        };

        $malformedAliases = [
            123 => 'SomeClass',
            'BadTarget' => 456,
            'PsVer' => Version::class,
        ];

        $resolved = $parser->exposeGetClassConstValue(
            new Expr\ClassConstFetch(new Node\Name('PsVer'), new Node\Identifier('VERSION')),
            $malformedAliases,
            []
        );
        $this->assertSame(Version::VERSION, $resolved);

        $unresolved = $parser->exposeGetClassConstValue(
            new Expr\ClassConstFetch(new Node\Name('UnknownAlias'), new Node\Identifier('VERSION')),
            $malformedAliases,
            []
        );
        $this->assertNull($unresolved);
    }

    private function createTemporaryModuleFile(string $content, ?string $fileName = null): string
    {
        if (null !== $fileName) {
            $dir = sys_get_temp_dir() . '/ps_module_parser_test_' . uniqid('', true);
            mkdir($dir, 0700, true);
            $this->temporaryDirs[] = $dir;
            $path = $dir . '/' . $fileName;
            file_put_contents($path, $content);
            $this->temporaryFiles[] = $path;

            return $path;
        }

        $path = tempnam(sys_get_temp_dir(), 'ps_module_parser_');
        if (false === $path) {
            $this->fail('Unable to create temporary module file.');
        }

        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
