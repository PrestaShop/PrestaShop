<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Order;

use Cache;
use Carrier;
use Configuration;
use Context;
use Country;
use Currency;
use Db;
use Hook;
use Language;
use Mail;
use Module;
use Order;
use PHPUnit\Framework\TestCase;
use Tests\Resources\DatabaseDump;

/**
 * Writing a tracking number through the orders resource behaves as writing it through order_carriers.
 * No mail is captured here, so the test asserts that a failing mail is reported.
 */
class WsShippingNumberTest extends TestCase
{
    private const CARRIER_URL = 'https://tracking.example.test/@';

    private const HOOK_NAME = 'actionAdminOrdersTrackingNumberUpdate';

    private int $idOrder = 0;

    private int $idOrderCarrier = 0;

    private string $trackingNumber = '';

    private ?Carrier $carrier = null;

    private string $carrierUrl = '';

    private bool $hookListened = false;

    /** @var array<string, string> */
    private array $configuration = [];

    /** @var array<string, mixed> */
    private array $previousContext = [];

    protected function setUp(): void
    {
        parent::setUp();

        $row = Db::getInstance()->getRow(
            'SELECT oc.id_order_carrier, oc.id_order, oc.tracking_number, o.id_carrier
             FROM ' . _DB_PREFIX_ . 'order_carrier oc
             INNER JOIN ' . _DB_PREFIX_ . 'orders o ON o.id_order = oc.id_order
             INNER JOIN ' . _DB_PREFIX_ . 'customer c ON c.id_customer = o.id_customer
             INNER JOIN ' . _DB_PREFIX_ . 'address a ON a.id_address = o.id_address_delivery
             INNER JOIN ' . _DB_PREFIX_ . 'carrier ca ON ca.id_carrier = o.id_carrier
             ORDER BY oc.id_order_carrier ASC'
        );

        if (empty($row)) {
            $this->markTestSkipped('No order with a carrier, a customer and a delivery address.');
        }

        $this->idOrder = (int) $row['id_order'];
        $this->idOrderCarrier = (int) $row['id_order_carrier'];
        $this->trackingNumber = (string) $row['tracking_number'];

        // sendInTransitEmail() returns early when the carrier has no follow-up url.
        $this->carrier = new Carrier((int) $row['id_carrier']);
        $this->carrierUrl = (string) $this->carrier->url;
        $this->carrier->url = self::CARRIER_URL;
        $this->carrier->update();

        foreach (['PS_MAIL_METHOD', 'PS_MAIL_SERVER'] as $key) {
            $this->configuration[$key] = (string) Configuration::get($key);
        }
        Configuration::updateValue('PS_MAIL_METHOD', Mail::METHOD_SMTP);
        Configuration::updateValue('PS_MAIL_SERVER', 'smtp.invalid.test');

        $context = Context::getContext();
        foreach (['country', 'currency', 'language'] as $property) {
            $this->previousContext[$property] = $context->$property;
        }
        $context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        $context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
        $context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));
    }

    protected function tearDown(): void
    {
        unset($_GET['sendemail']);

        if ($this->hookListened) {
            DatabaseDump::restoreTables(['hook', 'hook_module']);
            Cache::clean('*');
            Hook::$executed_hooks = [];
        }

        if ($this->carrier !== null) {
            $this->carrier->url = $this->carrierUrl;
            $this->carrier->update();
        }
        foreach ($this->configuration as $key => $value) {
            Configuration::updateValue($key, $value);
        }
        if ($this->idOrderCarrier) {
            Db::getInstance()->update(
                'order_carrier',
                ['tracking_number' => pSQL($this->trackingNumber)],
                'id_order_carrier = ' . $this->idOrderCarrier
            );
        }
        foreach ($this->previousContext as $property => $value) {
            Context::getContext()->$property = $value;
        }

        parent::tearDown();
    }

    public function testAskingForTheMailReachesIt(): void
    {
        $_GET['sendemail'] = 1;

        $order = new Order($this->idOrder);

        $this->assertFalse($order->setWsShippingNumber('TRACKING-13912'));
        $this->assertSame('TRACKING-13912', $this->storedTrackingNumber());
    }

    /**
     * The mail stays opt-in: an integration that does not ask for it must be unaffected.
     */
    public function testNotAskingForTheMailWritesTheNumberAndNothingElse(): void
    {
        $order = new Order($this->idOrder);

        $this->assertTrue($order->setWsShippingNumber('TRACKING-13912-QUIET'));
        $this->assertSame('TRACKING-13912-QUIET', $this->storedTrackingNumber());
    }

    public function testAFailedMailStillNotifiesModules(): void
    {
        $this->listenToTheTrackingHook();
        $_GET['sendemail'] = 1;

        $this->assertFalse((new Order($this->idOrder))->setWsShippingNumber('TRACKING-13912-HOOK'));
        $this->assertContains(self::HOOK_NAME, Hook::$executed_hooks);
    }

    public function testANumberThatOnlyLosesItsLeadingZerosNotifiesModules(): void
    {
        $this->storeTrackingNumber('00123');
        $this->listenToTheTrackingHook();

        $this->assertTrue((new Order($this->idOrder))->setWsShippingNumber('123'));
        $this->assertContains(self::HOOK_NAME, Hook::$executed_hooks);
    }

    public function testAnUnchangedNumberDoesNotNotifyModules(): void
    {
        $this->storeTrackingNumber('123');
        $this->listenToTheTrackingHook();

        $this->assertTrue((new Order($this->idOrder))->setWsShippingNumber('123'));
        $this->assertNotContains(self::HOOK_NAME, Hook::$executed_hooks);
    }

    /**
     * Hook::exec() only records a hook that has a module registered on it.
     */
    private function listenToTheTrackingHook(): void
    {
        DatabaseDump::restoreTables(['hook', 'hook_module']);
        Module::getInstanceByName('ps_banner')->registerHook(self::HOOK_NAME);
        Cache::clean('*');
        $this->hookListened = true;
        Hook::$executed_hooks = [];
    }

    private function storeTrackingNumber(string $trackingNumber): void
    {
        Db::getInstance()->update(
            'order_carrier',
            ['tracking_number' => pSQL($trackingNumber)],
            'id_order_carrier = ' . $this->idOrderCarrier
        );
    }

    private function storedTrackingNumber(): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT tracking_number FROM ' . _DB_PREFIX_ . 'order_carrier
             WHERE id_order_carrier = ' . $this->idOrderCarrier
        );
    }
}
