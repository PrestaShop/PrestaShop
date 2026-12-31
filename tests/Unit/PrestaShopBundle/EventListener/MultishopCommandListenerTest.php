<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Feature\MultistoreFeature;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShopBundle\EventListener\Console\MultishopCommandListener;
use PrestaShopException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

class MultishopCommandListenerTest extends TestCase
{
    /**
     * @dataProvider multishopStates
     */
    public function testOptionsFollowMultishopState(bool $used): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($used ? $this->once() : $this->never())
            ->method('setShopGroupContext');

        $feature = $this->createMock(MultistoreFeature::class);
        $feature->expects($this->once())->method('isUsed')->willReturn($used);
        $application = $this->createApplication($context, $feature);
        $output = new BufferedOutput();
        $status = $application->run(new StringInput('probe --id_shop_group=1'), $output);

        $this->assertSame($used ? Command::SUCCESS : Command::FAILURE, $status);
        if (!$used) {
            $this->assertStringContainsString('--id_shop_group', $output->fetch());
        }
    }

    public static function multishopStates(): iterable
    {
        yield 'multistore used' => [true];
        yield 'multistore unused' => [false];
    }

    /**
     * @dataProvider commandsWithoutDatabase
     */
    public function testCommandRunsWhenMultistoreCheckFails(string $commandName): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($this->never())->method('setShopContext');
        $context->expects($this->never())->method('setShopGroupContext');
        $feature = $this->createMock(MultistoreFeature::class);
        $feature->expects($this->once())->method('isUsed')
            ->willThrowException(new PrestaShopException('Database unavailable'));
        $application = $this->createApplication($context, $feature);
        $application->setCatchExceptions(false);
        if ($commandName === 'cache:clear') {
            $command = new Command($commandName);
            $command->setCode(static fn (): int => Command::SUCCESS);
            $application->add($command);
        }
        $command = $application->find($commandName);
        $command->addOption('probe-option', null, InputOption::VALUE_REQUIRED);
        if ($commandName === 'probe') {
            $command->setCode(static function (InputInterface $input, OutputInterface $output): int {
                $output->write($input->getOption('probe-option'));

                return Command::SUCCESS;
            });
        }
        $output = new BufferedOutput();

        $status = $application->run(new ArgvInput(['console', $commandName, '--no-interaction', '--probe-option=preserved']), $output);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertFalse($command->getDefinition()->hasOption('id_shop'));
        $this->assertFalse($command->getDefinition()->hasOption('id_shop_group'));
        if ($commandName === 'probe') {
            $this->assertSame('preserved', $output->fetch());
        }
    }

    public static function commandsWithoutDatabase(): iterable
    {
        foreach (['probe', 'list', 'cache:clear'] as $commandName) {
            yield $commandName => [$commandName];
        }
    }

    public function testShopGroupContextExceptionsAreNotSwallowed(): void
    {
        $exception = new PrestaShopException('Shop group context failed');
        $context = $this->createMock(Context::class);
        $context->expects($this->once())->method('setShopGroupContext')->with('1')
            ->willThrowException($exception);
        $application = $this->createApplication($context, $this->createUsedFeature());
        $application->setCatchExceptions(false);

        $this->expectExceptionObject($exception);

        $application->run(new ArgvInput(['console', 'probe', '--id_shop_group=1']), new BufferedOutput());
    }

    public function testBothContextsAreRejected(): void
    {
        $application = $this->createApplication($this->createMock(Context::class), $this->createUsedFeature());
        $output = new BufferedOutput();

        $status = $application->run(new StringInput('probe --id_shop=1 --id_shop_group=1'), $output);

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString('Do not specify an ID shop and an ID group shop at the same time.', $output->fetch());
    }

    public function testOptionsSurviveRepeatedRunsWithArgvInput(): void
    {
        $context = $this->createMock(Context::class);
        $context->expects($this->exactly(2))->method('setShopGroupContext')->with('1');
        $application = $this->createApplication($context, $this->createUsedFeature());

        foreach ([['console', 'probe', '--id_shop_group=1'], ['console', '--id_shop_group=1', 'probe']] as $arguments) {
            $status = $application->run(new ArgvInput($arguments), new BufferedOutput());
            $this->assertSame(Command::SUCCESS, $status);
        }
    }

    public function testConflictingCommandOptionsFail(): void
    {
        foreach (['id_shop', 'id_shop_group'] as $option) {
            $application = $this->createApplication($this->createMock(Context::class), $this->createUsedFeature());
            $application->find('probe')->addOption($option, null, InputOption::VALUE_REQUIRED);
            $output = new BufferedOutput();

            $status = $application->run(new ArgvInput(['console', 'probe', '--' . $option . '=1']), $output);

            $this->assertSame(Command::FAILURE, $status);
            $this->assertStringContainsString(sprintf('An option named "%s" already exists.', $option), $output->fetch());
        }
    }

    public function testCommandRunsWhenMultistoreIsUnused(): void
    {
        $feature = $this->createMock(MultistoreFeature::class);
        $feature->method('isUsed')->willReturn(false);
        $application = $this->createApplication($this->createMock(Context::class), $feature);

        $status = $application->run(new StringInput('probe'), new BufferedOutput());

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertFalse($application->find('probe')->getDefinition()->hasOption('id_shop'));
        $this->assertFalse($application->find('probe')->getDefinition()->hasOption('id_shop_group'));
    }

    private function createUsedFeature(): MultistoreFeature
    {
        $feature = $this->createMock(MultistoreFeature::class);
        $feature->method('isUsed')->willReturn(true);

        return $feature;
    }

    private function createApplication(Context $context, MultistoreFeature $feature): Application
    {
        $listener = new MultishopCommandListener($context, '', $feature);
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
