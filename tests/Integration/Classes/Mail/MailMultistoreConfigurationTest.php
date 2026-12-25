<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Mail;

use Cache;
use Configuration;
use Context;
use Db;
use Mail;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;
use Tests\Resources\DatabaseDump;

final class MailMultistoreConfigurationTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['configuration', 'log', 'mail', 'shop', 'shop_group', 'shop_url'];

    private int $targetShopId;
    private int $targetGroupId;

    protected function setUp(): void
    {
        parent::setUp();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Configuration::resetStaticCache();
        Shop::resetStaticCache();
        Cache::clean('*');

        $db = Db::getInstance();
        self::assertTrue($db->insert('shop_group', [
            'name' => 'Mail group B',
            'color' => '',
            'share_customer' => 0,
            'share_order' => 0,
            'share_stock' => 0,
            'active' => 1,
            'deleted' => 0,
        ]));
        $this->targetGroupId = (int) $db->Insert_ID();

        self::assertTrue($db->insert('shop', [
            'id_shop_group' => $this->targetGroupId,
            'name' => 'Mail shop B',
            'color' => '',
            'id_category' => 2,
            'theme_name' => Context::getContext()->shop->theme_name,
            'active' => 1,
            'deleted' => 0,
        ]));
        $this->targetShopId = (int) $db->Insert_ID();

        self::assertTrue(Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 1));
        // Remove fixture overrides, so the target shop really inherits its group's setting.
        self::assertTrue($db->delete('configuration', "name = 'PS_MAIL_METHOD'"));
        Configuration::resetStaticCache();
        Shop::resetStaticCache();
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Configuration::resetStaticCache();
        Shop::resetStaticCache();
        Cache::clean('*');
        parent::tearDown();
    }

    /**
     * @dataProvider mailMethods
     */
    public function testSendUsesTargetShopConfiguration(
        int $globalMethod,
        int $contextGroupMethod,
        ?int $targetGroupMethod,
        ?int $targetShopMethod,
        bool $expectedResult
    ): void {
        $this->configureMailMethods($globalMethod, $contextGroupMethod, $targetGroupMethod, $targetShopMethod);

        $response = $this->sendInShopContext($this->targetShopId);

        self::assertSame($expectedResult, $response['result']);
        self::assertSame($expectedResult ? [] : ['Error: parameter "to" is corrupted'], $response['errors']);
    }

    public static function mailMethods(): iterable
    {
        yield 'target group disables mail, context group enables it' => [
            Mail::METHOD_SMTP, Mail::METHOD_SMTP, Mail::METHOD_DISABLE, null, true,
        ];
        yield 'target group enables mail, context group disables it' => [
            Mail::METHOD_DISABLE, Mail::METHOD_DISABLE, Mail::METHOD_SMTP, null, false,
        ];
        yield 'shop enables mail over disabled group' => [
            Mail::METHOD_DISABLE, Mail::METHOD_DISABLE, Mail::METHOD_DISABLE, Mail::METHOD_SMTP, false,
        ];
        yield 'shop disables mail over enabled group' => [
            Mail::METHOD_SMTP, Mail::METHOD_SMTP, Mail::METHOD_SMTP, Mail::METHOD_DISABLE, true,
        ];
        yield 'global fallback disables mail despite enabled context group' => [
            Mail::METHOD_DISABLE, Mail::METHOD_SMTP, null, null, true,
        ];
        yield 'global fallback enables mail despite disabled context group' => [
            Mail::METHOD_SMTP, Mail::METHOD_DISABLE, null, null, false,
        ];
    }

    public function testSendWithoutShopIdUsesContextShop(): void
    {
        $this->configureMailMethods(Mail::METHOD_SMTP, Mail::METHOD_DISABLE, Mail::METHOD_SMTP);

        $response = $this->sendInShopContext(null);

        self::assertTrue($response['result']);
        self::assertSame([], $response['errors']);
    }

    public function testNonexistentShopFailsEvenWhenGlobalMailIsDisabled(): void
    {
        $this->configureMailMethods(Mail::METHOD_DISABLE, Mail::METHOD_DISABLE, Mail::METHOD_DISABLE);
        $missingShopId = (int) Db::getInstance()->getValue('SELECT MAX(id_shop) FROM ' . _DB_PREFIX_ . 'shop') + 1;

        $response = $this->sendInShopContext($missingShopId);

        self::assertFalse($response['result']);
        self::assertSame(['Error: parameter "idShop" is corrupted'], $response['errors']);
    }

    /**
     * @dataProvider subjectPrefixes
     */
    public function testSubjectPrefixComesFromTargetShopGroup(bool $targetPrefix): void
    {
        $this->configureMailMethods(Mail::METHOD_SMTP, Mail::METHOD_SMTP, Mail::METHOD_SMTP);
        $db = Db::getInstance();
        self::assertTrue($db->delete('configuration', "name = 'PS_MAIL_SUBJECT_PREFIX'"));
        Configuration::resetStaticCache();

        $contextGroupId = (int) (new Shop(1))->id_shop_group;
        self::assertTrue(Configuration::updateGlobalValue('PS_MAIL_SUBJECT_PREFIX', (int) !$targetPrefix));
        self::assertTrue(Configuration::updateValue('PS_MAIL_SUBJECT_PREFIX', (int) !$targetPrefix, false, $contextGroupId, 0));
        $settings = [
            'PS_MAIL_SUBJECT_PREFIX' => (int) $targetPrefix,
            'PS_SHOP_NAME' => 'Mail group B',
            'PS_SHOP_EMAIL' => 'sender@example.test',
            'PS_MAIL_TYPE' => Mail::TYPE_TEXT,
            'PS_MAIL_SERVER' => 'smtp.invalid',
            'PS_MAIL_SMTP_PORT' => 2525,
            'PS_MAIL_SMTP_ENCRYPTION' => 'off',
            'PS_MAIL_USER' => '',
            'PS_MAIL_PASSWD' => '',
            'PS_MAIL_DKIM_ENABLE' => 0,
            'PS_LOG_EMAILS' => 0,
        ];
        foreach ($settings as $key => $value) {
            self::assertTrue(Configuration::updateValue($key, $value, false, $this->targetGroupId, 0));
        }

        // The full message also resolves links for shop B, so give it a main URL.
        $shopUrl = $db->getRow('SELECT * FROM ' . _DB_PREFIX_ . 'shop_url WHERE id_shop = 1 AND main = 1');
        self::assertIsArray($shopUrl);
        unset($shopUrl['id_shop_url']);
        $shopUrl['id_shop'] = $this->targetShopId;
        $shopUrl['virtual_uri'] = 'mail-group-b/';
        self::assertTrue($db->insert('shop_url', $shopUrl));

        $response = $this->sendInShopContext($this->targetShopId, true);

        self::assertTrue($response['result']);
        self::assertSame([], $response['errors']);
        self::assertSame([
            ($targetPrefix ? '[Mail group B] ' : '') . 'Multistore regression',
        ], $response['subjects']);
    }

    public static function subjectPrefixes(): iterable
    {
        yield 'target group enables prefix, context group disables it' => [true];
        yield 'target group disables prefix, context group enables it' => [false];
    }

    private function configureMailMethods(
        int $globalMethod,
        int $contextGroupMethod,
        ?int $targetGroupMethod,
        ?int $targetShopMethod = null
    ): void {
        $contextGroupId = (int) (new Shop(1))->id_shop_group;
        self::assertNotSame($contextGroupId, $this->targetGroupId);
        self::assertTrue(Configuration::updateGlobalValue('PS_MAIL_METHOD', $globalMethod));
        self::assertTrue(Configuration::updateValue('PS_MAIL_METHOD', $contextGroupMethod, false, $contextGroupId, 0));
        if ($targetGroupMethod !== null) {
            self::assertTrue(Configuration::updateValue('PS_MAIL_METHOD', $targetGroupMethod, false, $this->targetGroupId, 0));
        }
        if ($targetShopMethod !== null) {
            self::assertTrue(Configuration::updateValue('PS_MAIL_METHOD', $targetShopMethod, false, $this->targetGroupId, $this->targetShopId));
        }
    }

    /**
     * @return array{result: bool, errors: list<string>, subjects: list<string>}
     */
    private function sendInShopContext(?int $targetShopId, bool $captureMessage = false): array
    {
        // A subprocess lets us disable development-mode dieOrLog() without changing the suite's constants.
        // The invalid recipient stops enabled transports before construction or any network connection.
        // Disabled mail returns true before recipient validation, making the selected setting observable.
        // For prefix tests, replace only the delivery boundary in this isolated process.
        $process = new Process([
            PHP_BINARY,
            '-r',
            <<<'PHP'
            define('_PS_MODE_DEV_', false);
            require $argv[1];
            Shop::setContext(Shop::CONTEXT_SHOP, 1);
            Context::getContext()->shop = new Shop(1);
            Context::getContext()->language = new Language(1);
            Configuration::set('PS_LOGS_BY_EMAIL', 0, (int) Context::getContext()->shop->id_shop_group, 1);
            $idShop = $argv[2] === '' ? null : (int) $argv[2];
            $captureMessage = $argv[3] === '1';
            $subjects = [];
            if ($captureMessage) {
                class CapturingMailer implements Symfony\Component\Mailer\MailerInterface
                {
                    public static array $subjects = [];

                    public function __construct(Symfony\Component\Mailer\Transport\TransportInterface $transport)
                    {
                    }

                    public function send(Symfony\Component\Mime\RawMessage $message, ?Symfony\Component\Mailer\Envelope $envelope = null): void
                    {
                        if (!$message instanceof Symfony\Component\Mime\Email) {
                            throw new RuntimeException('Expected an unsigned email');
                        }
                        $message->toString();
                        self::$subjects[] = $message->getSubject();
                    }
                }

                // Fail before Mail::send() if the real mailer has already been loaded.
                if (class_exists(Symfony\Component\Mailer\Mailer::class, false)
                    || !class_alias(CapturingMailer::class, Symfony\Component\Mailer\Mailer::class)
                ) {
                    throw new RuntimeException('Could not intercept email delivery');
                }
            }
            // Start with no logs so duplicate suppression and fixture entries cannot mask an error.
            if (!Db::getInstance()->delete('log')) {
                throw new RuntimeException('Could not isolate mail error logs');
            }
            $result = Mail::send(1, 'order_conf', 'Multistore regression', [], $captureMessage ? 'receiver@example.test' : 'invalid-recipient', null, null, null, null, null, _PS_MAIL_DIR_, false, $idShop);
            if ($captureMessage) {
                $subjects = CapturingMailer::$subjects;
            }
            $logs = Db::getInstance()->executeS('SELECT message FROM ' . _DB_PREFIX_ . 'log ORDER BY id_log', true, false);
            echo json_encode(['result' => $result, 'errors' => array_column($logs, 'message'), 'subjects' => $subjects], JSON_THROW_ON_ERROR);
            PHP,
            dirname(__DIR__, 2) . '/bootstrap.php',
            $targetShopId === null ? '' : (string) $targetShopId,
            $captureMessage ? '1' : '0',
        ], _PS_ROOT_DIR_);
        $process->setTimeout(30);
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($result, $process->getErrorOutput());
        self::assertIsBool($result['result']);
        self::assertIsArray($result['errors']);
        self::assertIsArray($result['subjects']);

        return $result;
    }
}
