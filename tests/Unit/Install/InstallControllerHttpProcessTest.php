<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Install;

use InstallControllerHttpProcess;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * The "Create file parameters" step answers with the errors the install model recorded.
 */
class InstallControllerHttpProcessTest extends TestCase
{
    private const NOT_WRITABLE = 'app/config/parameters.php file is not writable (check permissions)';

    private static bool $lockFileDefinedHere = false;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../install-dev/classes/controllerHttp.php';
        require_once __DIR__ . '/../../../install-dev/classes/HttpConfigureInterface.php';
        require_once __DIR__ . '/../../../install-dev/controllers/http/process.php';

        if (!defined('PS_INSTALLATION_LOCK_FILE')) {
            define('PS_INSTALLATION_LOCK_FILE', sys_get_temp_dir() . '/ps_install_lock_' . getmypid());
            self::$lockFileDefinedHere = true;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$lockFileDefinedHere) {
            @unlink(PS_INSTALLATION_LOCK_FILE);
        }
    }

    /**
     * @dataProvider getFailedSettingsFiles
     */
    public function testAFailedSettingsFileReportsTheErrorsOfTheModel(bool $generated): void
    {
        $answer = $this->runStep($generated, [self::NOT_WRITABLE]);

        $this->assertFalse($answer['success']);
        $this->assertSame([self::NOT_WRITABLE], $answer['message']);
    }

    public function getFailedSettingsFiles(): array
    {
        return [
            'the generator returned false' => [false],
            'the generator returned true but recorded an error' => [true],
        ];
    }

    public function testAGeneratedSettingsFileValidatesTheStep(): void
    {
        $answer = $this->runStep(true, []);

        $this->assertTrue($answer['success']);
        $this->assertTrue($answer['session']->process_validated['generateSettingsFile']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{success: bool, message: mixed, session: object}
     */
    private function runStep(bool $generated, array $errors): array
    {
        $controller = new class() extends InstallControllerHttpProcess {
            /** @var array{success: bool, message: mixed}|null */
            public ?array $answer = null;

            public function __construct()
            {
            }

            public function ajaxJsonAnswer(bool $success, $message = '', $warning = ''): void
            {
                $this->answer = ['success' => $success, 'message' => $message];

                // Stands for the die() of the real answer
                throw new RuntimeException('answered');
            }
        };
        // A stand-in for InstallSession, which keeps its values in the PHP session
        $session = (object) [
            'database_server' => 'localhost',
            'database_login' => 'root',
            'database_password' => '',
            'database_name' => 'prestashop',
            'database_prefix' => 'ps_',
            'database_engine' => 'InnoDB',
            'process_validated' => [],
        ];
        (new ReflectionProperty(InstallControllerHttpProcess::class, 'session'))->setValue($controller, $session);
        (new ReflectionProperty(InstallControllerHttpProcess::class, 'model_install'))->setValue(
            $controller,
            new class($generated, $errors) {
                /**
                 * @param string[] $errors
                 */
                public function __construct(private bool $generated, private array $errors)
                {
                }

                public function generateSettingsFile(): bool
                {
                    return $this->generated;
                }

                /**
                 * @return string[]
                 */
                public function getErrors(): array
                {
                    return $this->errors;
                }
            }
        );

        try {
            $controller->processGenerateSettingsFile();
            $this->fail('The step must answer.');
        } catch (RuntimeException $answered) {
            $this->assertSame('answered', $answered->getMessage());
        }

        return $controller->answer + ['session' => $session];
    }
}
