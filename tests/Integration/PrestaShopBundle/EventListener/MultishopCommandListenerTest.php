<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\EventListener;

use Configuration;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use PrestaShopBundle\Console\PrestaShopApplication;
use PrestaShopBundle\Entity\Shop as ShopEntity;
use PrestaShopBundle\Entity\ShopGroup;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class MultishopCommandListenerTest extends KernelTestCase
{
    /**
     * @var Context
     */
    public $multishopContext;

    private Connection $connection;

    private array $configurationRows = [];

    private ?int $newConfigurationId = null;

    private ?int $shopId = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        $this->connection = self::$kernel->getContainer()->get('doctrine.dbal.default_connection');
        $configurationTable = self::$kernel->getContainer()->getParameter('database_prefix') . 'configuration';
        $this->configurationRows = $this->connection->fetchAllAssociative(
            'SELECT id_configuration, value FROM ' . $configurationTable . ' WHERE name = ?',
            [MultistoreConfig::FEATURE_STATUS]
        );

        // Legacy Db and Doctrine use separate connections, so fixtures must be visible to both.
        try {
            $entityManager = self::$kernel->getContainer()->get('doctrine.orm.entity_manager');
            $shopGroup = $entityManager->find(ShopGroup::class, 1);
            $shop = new ShopEntity();
            $shop->setActive(true);
            $shop->setIdCategory(2);
            $shop->setName('test_shop_multishop_command_listener');
            $shop->setShopGroup($shopGroup);
            $shop->setColor('red');
            $shop->setThemeName(Theme::getDefaultTheme());
            $shop->setDeleted(false);
            $entityManager->persist($shop);
            $entityManager->flush();
            $this->shopId = $shop->getId();

            if ($this->configurationRows === []) {
                $this->connection->insert($configurationTable, [
                    'name' => MultistoreConfig::FEATURE_STATUS,
                    'value' => '1',
                    'date_add' => '2020-01-01 00:00:00',
                    'date_upd' => '2020-01-01 00:00:00',
                ]);
                $this->newConfigurationId = (int) $this->connection->lastInsertId();
            }

            $this->setMultishopFeatureActive(true);
            Shop::resetContext();

            $this->multishopContext = self::$kernel->getContainer()->get('prestashop.adapter.shop.context');
        } catch (Throwable $e) {
            $this->cleanFixtures();

            throw $e;
        }
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanFixtures();
        } finally {
            parent::tearDown();
        }
    }

    private function cleanFixtures(): void
    {
        $prefix = self::$kernel->getContainer()->getParameter('database_prefix');
        if ($this->shopId !== null) {
            $this->connection->delete($prefix . 'shop', ['id_shop' => $this->shopId]);
        }
        if ($this->newConfigurationId !== null) {
            $this->connection->delete($prefix . 'configuration', ['id_configuration' => $this->newConfigurationId]);
        }
        foreach ($this->configurationRows as $row) {
            $this->connection->update($prefix . 'configuration', ['value' => $row['value']], ['id_configuration' => $row['id_configuration']]);
        }
        Configuration::resetStaticCache();
        Shop::resetContext();
        Shop::resetStaticCache();
    }

    public function testDefaultMultishopContext(): void
    {
        Shop::resetContext();
        $this->assertFalse($this->multishopContext->isShopContext(), 'isShopContext');
        $this->assertFalse($this->multishopContext->isGroupShopContext(), 'isGroupShopContext');
        $this->assertFalse($this->multishopContext->isAllShopContext(), 'isAllShopContext');
    }

    public function testSetShopID(): void
    {
        [$status] = $this->runApplication('multishop:probe --id_shop=' . $this->shopId);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isShopContext(), 'isShopContext');
        $this->assertSame($this->shopId, Shop::getContextShopID());
    }

    public function testSetShopGroupID(): void
    {
        [$status] = $this->runApplication('multishop:probe --id_shop_group=1');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isGroupShopContext());
        $this->assertSame(1, Shop::getContextShopGroupID());
    }

    public function testShopOptionBeforeCommandName(): void
    {
        [$status] = $this->runApplication('--id_shop=1 multishop:probe');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isShopContext());
    }

    public function testOptionsSurviveRepeatedRunsWithArgvInput(): void
    {
        $application = $this->createApplication();
        $command = new Command('multishop:probe');
        $command->setCode(static fn (): int => Command::SUCCESS);
        $application->add($command);

        foreach (['id_shop', 'id_shop_group'] as $option) {
            foreach ([['console', 'multishop:probe', '--' . $option . '=1'], ['console', '--' . $option . '=1', 'multishop:probe']] as $arguments) {
                Shop::resetContext();
                $output = new BufferedOutput();
                $status = $application->run(new ArgvInput($arguments), $output);

                $this->assertSame(Command::SUCCESS, $status, $output->fetch());
                if ($option === 'id_shop') {
                    $this->assertTrue($this->multishopContext->isShopContext());
                    $this->assertSame(1, Shop::getContextShopID());
                } else {
                    $this->assertTrue($this->multishopContext->isGroupShopContext());
                    $this->assertSame(1, Shop::getContextShopGroupID());
                }
            }
        }
    }

    public function testDefaultContextIsNotChanged(): void
    {
        Shop::setContext(Shop::CONTEXT_ALL);

        [$status] = $this->runApplication('multishop:probe');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isAllShopContext());
    }

    public function testOptionsAreNotGlobalInCommandAndListHelp(): void
    {
        [$commandStatus, $commandOutput] = $this->runApplication('multishop:probe --help');
        [$listStatus, $listOutput] = $this->runApplication('list --help');

        $this->assertSame(Command::SUCCESS, $commandStatus);
        $this->assertSame(Command::SUCCESS, $listStatus);
        $this->assertStringNotContainsString('--id_shop', $commandOutput);
        $this->assertStringNotContainsString('--id_shop_group', $commandOutput);
        $this->assertStringNotContainsString('--id_shop', $listOutput);
        $this->assertStringNotContainsString('--id_shop_group', $listOutput);
    }

    public function testOptionsAreNotShownWhenMultishopIsDisabled(): void
    {
        $this->setMultishopFeatureActive(false);

        [$commandStatus, $commandOutput] = $this->runApplication('multishop:probe --help');
        [$listStatus, $listOutput] = $this->runApplication('list --help');

        $this->assertSame(Command::SUCCESS, $commandStatus);
        $this->assertSame(Command::SUCCESS, $listStatus);
        $this->assertStringNotContainsString('--id_shop', $commandOutput);
        $this->assertStringNotContainsString('--id_shop_group', $commandOutput);
        $this->assertStringNotContainsString('--id_shop', $listOutput);
        $this->assertStringNotContainsString('--id_shop_group', $listOutput);
    }

    public function testCommandRunsWithoutMultishopOptionsWhenDisabled(): void
    {
        $this->setMultishopFeatureActive(false);
        Shop::setContext(Shop::CONTEXT_ALL);

        [$status] = $this->runApplication('multishop:probe');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isAllShopContext());
    }

    public function testMultishopOptionsAreRejectedWhenDisabled(): void
    {
        $this->setMultishopFeatureActive(false);

        foreach (['id_shop', 'id_shop_group'] as $option) {
            [$status, $output] = $this->runApplication(sprintf('multishop:probe --%s=1', $option));

            $this->assertSame(Command::FAILURE, $status);
            $this->assertStringContainsString('--' . $option, $output);
        }
    }

    public function testShopContextWorksWithOtherGlobalOptions(): void
    {
        [$status] = $this->runApplication('--app-id=admin --no-interaction --id_shop=1 multishop:probe');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isShopContext());
    }

    public function testListCommandAcceptsShopOption(): void
    {
        [$status] = $this->runApplication('list --id_shop=1');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($this->multishopContext->isShopContext());
    }

    public function testConflictingCommandOptionFails(): void
    {
        $command = new Command('multishop:conflicting-probe');
        $command->addOption('id_shop', null, InputOption::VALUE_REQUIRED);
        $command->setCode(static function (): int {
            return Command::SUCCESS;
        });

        [$status, $output] = $this->runApplication('multishop:conflicting-probe --id_shop=1', $command);

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString('An option named "id_shop" already exists.', $output);
    }

    public function testExceptionWhenIdShopAndIdShopGroupSet(): void
    {
        [$status, $output] = $this->runApplication('multishop:probe --id_shop=1 --id_shop_group=1');

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString('Do not specify an ID shop and an ID group shop at the same time.', $output);
    }

    /**
     * @return array{int, string}
     */
    private function runApplication(string $input, ?Command $command = null): array
    {
        $application = $this->createApplication();

        if ($command !== null) {
            $application->add($command);
        } else {
            $command = new Command('multishop:probe');
            $command->setCode(static function (): int {
                return Command::SUCCESS;
            });
            $application->add($command);
        }

        $output = new BufferedOutput();
        $status = $application->run(new StringInput($input), $output);

        return [$status, $output->fetch()];
    }

    private function setMultishopFeatureActive(bool $active): void
    {
        $this->connection->update(
            self::$kernel->getContainer()->getParameter('database_prefix') . 'configuration',
            ['value' => (int) $active],
            ['name' => MultistoreConfig::FEATURE_STATUS]
        );
        Configuration::resetStaticCache();
        Shop::resetStaticCache();
    }

    private function createApplication(): PrestaShopApplication
    {
        $application = new PrestaShopApplication(self::$kernel);
        $application->setAutoExit(false);

        return $application;
    }
}
