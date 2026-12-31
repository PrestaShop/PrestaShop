<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Sell\Order;

use DateTime;
use Order;
use OrderSlip;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShopBundle\Entity\Repository\ShipmentRepository;
use PrestaShopBundle\Entity\Shipment;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Routing\Router;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Tests\Integration\Utility\ContextMockerTrait;
use Tests\Integration\Utility\LoginTrait;

class OrderControllerTest extends WebTestCase
{
    use ContextMockerTrait;
    use LoginTrait;

    /**
     * @var KernelBrowser
     */
    protected $client;
    /**
     * @var Router
     */
    protected $router;
    /**
     * @var CsrfTokenManager
     */
    protected $tokenManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockContext();

        // Enable debug mode (for data)
        $configurationMock = $this->getMockBuilder(Configuration::class)
            ->onlyMethods(['get'])
            ->disableOriginalConstructor()
            ->disableAutoload()
            ->getMock();

        $configurationMock->method('get')
            ->will($this->returnValueMap([
                ['_PS_MODE_DEMO_', null, null, true],
            ]));

        $this->client = self::createClient();
        $this->loginUser($this->client);
        self::$kernel->getContainer()->set('prestashop.adapter.legacy.configuration', $configurationMock);
        $this->router = self::$kernel->getContainer()->get('router');
        $this->tokenManager = self::$kernel->getContainer()->get(CsrfTokenManagerInterface::class);
    }

    public function testSearchProductsWithContent(): void
    {
        $this->client->request(
            'GET',
            $this->router->generate(
                'admin_orders_products_search',
                [
                    'search_phrase' => 'Brown bear',
                    'currency_id' => 1,
                    'order_id' => 1,
                ]
            )
        );

        /** @var JsonResponse $response */
        $response = $this->client->getResponse();
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $content = $response->getContent();
        $content = json_decode($content, true);
        $this->assertIsArray($content);
        $this->assertArrayHasKey('products', $content);
        $this->assertIsArray($content['products']);
    }

    public function testSearchProductsEmptyPhrase(): void
    {
        $this->client->request(
            'GET',
            $this->router->generate(
                'admin_orders_products_search',
                [
                    'search_phrase' => '',
                    'currency_id' => 1,
                    'order_id' => 1,
                ]
            )
        );

        /** @var JsonResponse $response */
        $response = $this->client->getResponse();
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $content = $response->getContent();
        $content = json_decode($content, true);
        $this->assertIsArray($content);
        $this->assertArrayHasKey('message', $content);
        $this->assertEquals('Product search phrase must not be an empty string.', $content['message']);
    }

    public function testGenerateShipmentDeliverySlipPdfReturnsThePdf(): void
    {
        $shipment = $this->createShipment();

        try {
            $this->client->request(
                'GET',
                $this->router->generate('admin_orders_generate_shipment_delivery_slip_pdf', ['shipmentId' => $shipment->getId()])
            );

            $this->assertPdfResponse($this->client->getResponse());
        } finally {
            $this->removeShipment($shipment);
        }
    }

    public function testGenerateShipmentsDeliverySlipPdfReturnsThePdf(): void
    {
        $shipment = $this->createShipment();

        try {
            $this->client->request(
                'GET',
                $this->router->generate('admin_orders_generate_shipments_delivery_slip_pdf', [
                    'orderId' => $shipment->getOrderId(),
                    'shipmentIds' => [$shipment->getId()],
                ])
            );

            $this->assertPdfResponse($this->client->getResponse());
        } finally {
            $this->removeShipment($shipment);
        }
    }

    public function testGenerateCreditSlipPdfReturnsThePdf(): void
    {
        $orderSlip = $this->createOrderSlip();

        try {
            $this->client->request(
                'GET',
                $this->router->generate('admin_orders_generate_credit_slip_pdf', ['creditSlipId' => $orderSlip->id])
            );

            $this->assertPdfResponse($this->client->getResponse());
        } finally {
            $orderSlip->delete();
        }
    }

    public function testGenerateCreditSlipPdfRedirectsWhenTheCreditSlipDoesNotExist(): void
    {
        $this->client->request(
            'GET',
            $this->router->generate('admin_orders_generate_credit_slip_pdf', ['creditSlipId' => 999999])
        );

        $response = $this->client->getResponse();
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(parse_url($this->router->generate('admin_orders_index'), PHP_URL_PATH), parse_url($response->getTargetUrl(), PHP_URL_PATH));

        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $this->assertSame(['error' => ['The object cannot be loaded (or found).']], $session->getFlashBag()->all());
    }

    private function assertPdfResponse(Response $response): void
    {
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    private function createShipment(): Shipment
    {
        $order = new Order(1);

        $shipment = new Shipment();
        $shipment->setOrderId((int) $order->id);
        $shipment->setCarrierId((int) $order->id_carrier);
        $shipment->setAddressId((int) $order->id_address_delivery);
        $shipment->setShippingCostTaxExcluded(0.0);
        $shipment->setShippingCostTaxIncluded(0.0);
        $shipment->setPackedAt(new DateTime());
        $shipment->setShippedAt(null);
        $shipment->setDeliveredAt(null);
        $shipment->setCancelledAt(null);
        $shipment->setTrackingNumber('TRACK-42113');

        $this->getShipmentRepository()->save($shipment);

        return $shipment;
    }

    private function removeShipment(Shipment $shipment): void
    {
        self::$kernel->getContainer()->get('doctrine.dbal.default_connection')
            ->delete(_DB_PREFIX_ . 'shipment', ['id_shipment' => $shipment->getId()]);
    }

    private function createOrderSlip(): OrderSlip
    {
        $order = new Order(1);

        $orderSlip = new OrderSlip();
        $orderSlip->id_customer = (int) $order->id_customer;
        $orderSlip->id_order = (int) $order->id;
        $orderSlip->conversion_rate = (float) $order->conversion_rate;
        $orderSlip->total_products_tax_excl = 0.0;
        $orderSlip->total_products_tax_incl = 0.0;
        $orderSlip->total_shipping_tax_excl = (float) $order->total_shipping_tax_excl;
        $orderSlip->total_shipping_tax_incl = (float) $order->total_shipping_tax_incl;
        $orderSlip->amount = 0.0;
        $orderSlip->shipping_cost = true;
        $orderSlip->partial = 0;
        $orderSlip->add();

        return $orderSlip;
    }

    private function getShipmentRepository(): ShipmentRepository
    {
        return self::$kernel->getContainer()->get(ShipmentRepository::class);
    }
}
