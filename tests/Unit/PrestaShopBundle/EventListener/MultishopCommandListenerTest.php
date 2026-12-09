<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DoctrineException;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShopBundle\EventListener\Console\MultishopCommandListener;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\EventDispatcher\EventDispatcher;

class MultishopCommandListenerTest extends TestCase
{
    /**
     * @dataProvider multishopStates
     */
    public function testOptionsFollowMultishopState($enabled, $shopCount, bool $used): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($used ? $this->once() : $this->never())
            ->method('setShopGroupContext');

        $connection = $this->createConnection($enabled, $shopCount);
        $application = $this->createApplication($context, static fn () => $connection);
        $output = new BufferedOutput();
        $status = $application->run(new StringInput('probe --id_shop_group=1'), $output);

        $this->assertSame($used ? Command::SUCCESS : Command::FAILURE, $status);
        if (!$used) {
            $this->assertStringContainsString('--id_shop_group', $output->fetch());
        }
    }

    public static function multishopStates(): iterable
    {
        yield 'enabled with two shops' => ['1', '2', true];
        yield 'enabled with one shop' => ['1', '1', false];
        yield 'disabled with two shops' => ['0', '2', false];
        yield 'missing configuration' => [false, '2', false];
    }

    /**
     * @dataProvider databaseFailurePositions
     */
    public function testCommandRunsWhenDatabaseCheckFails(bool $failOnShopCount): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($this->never())->method('setShopGroupContext');
        $connection = $this->createConnection('1', '2', $failOnShopCount ? 2 : 1);
        $application = $this->createApplication($context, static fn () => $connection);
        $command = $application->find('probe');

        $status = $application->run(new StringInput('probe --no-interaction'), new BufferedOutput());

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertFalse($command->getDefinition()->hasOption('id_shop'));
        $this->assertFalse($command->getDefinition()->hasOption('id_shop_group'));
    }

    public static function databaseFailurePositions(): iterable
    {
        yield 'configuration query' => [false];
        yield 'shop count query' => [true];
    }

    public function testCommandRunsWhenConnectionResolutionFails(): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($this->never())->method('setShopGroupContext');
        $factoryCalled = false;
        $application = $this->createApplication($context, static function () use (&$factoryCalled): Connection {
            $factoryCalled = true;
            throw new DoctrineException('Connection resolution failed');
        });
        $command = $application->find('probe');

        $status = $application->run(new StringInput('probe --no-interaction'), new BufferedOutput());

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertTrue($factoryCalled);
        $this->assertFalse($command->getDefinition()->hasOption('id_shop'));
        $this->assertFalse($command->getDefinition()->hasOption('id_shop_group'));
    }

    public function testBothContextsAreRejected(): void
    {
        $connection = $this->createConnection('1', '2');
        $application = $this->createApplication($this->createMock(Context::class), static fn () => $connection);
        $output = new BufferedOutput();

        $status = $application->run(new StringInput('probe --id_shop=1 --id_shop_group=1'), $output);

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString('Do not specify an ID shop and an ID group shop at the same time.', $output->fetch());
    }

    public function testOptionsSurviveRepeatedRunsWithArgvInput(): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($this->exactly(2))->method('setShopGroupContext')->with('1');
        $connection = $this->createConnection('1', '2');
        $application = $this->createApplication($context, static fn () => $connection);

        foreach ([['console', 'probe', '--id_shop_group=1'], ['console', '--id_shop_group=1', 'probe']] as $arguments) {
            $status = $application->run(new ArgvInput($arguments), new BufferedOutput());
            $this->assertSame(Command::SUCCESS, $status);
        }
    }

    private function createConnection($enabled, $shopCount, int $failureAt = 0): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('createQueryBuilder')->willReturnCallback(static fn () => new QueryBuilder($connection));
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $calls = 0;
        $connection->method('executeQuery')->willReturnCallback(function ($sql, $params) use ($enabled, $shopCount, $failureAt, &$calls) {
            ++$calls;
            if ($calls === $failureAt) {
                throw new DoctrineException('Database unavailable');
            }

            $result = $this->createMock(Result::class);
            if (str_contains($sql, 'test_configuration')) {
                $this->assertStringContainsString('test_configuration', $sql);
                $this->assertSame('PS_MULTISHOP_FEATURE_ACTIVE', $params['name']);
                $result->method('fetchOne')->willReturn($enabled);
            } else {
                $this->assertStringContainsString('test_shop', $sql);
                $result->method('fetchOne')->willReturn($shopCount);
            }

            return $result;
        });

        return $connection;
    }

    private function createApplication(Context $context, Closure $connectionFactory): Application
    {
        $listener = new MultishopCommandListener($context, '', $connectionFactory, 'test_');
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener('console.command', [$listener, 'onConsoleCommand']);

        $application = new Application();
        $application->setAutoExit(false);
        $application->setDispatcher($dispatcher);
        $command = new Command('probe');
        $command->setCode(static fn (): int => Command::SUCCESS);
        $application->add($command);

        return $application;
    }
}
