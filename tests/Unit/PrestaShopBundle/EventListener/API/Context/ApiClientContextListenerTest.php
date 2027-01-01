<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\API\Context;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PrestaShop\PrestaShop\Core\Context\ApiClientContextBuilder;
use PrestaShop\PrestaShop\Core\Security\OAuth2\JwtTokenUser;
use PrestaShopBundle\Controller\Api\OAuth2\AccessTokenController;
use PrestaShopBundle\Entity\ApiClient;
use PrestaShopBundle\Entity\Repository\ApiClientRepository;
use PrestaShopBundle\EventListener\API\Context\ApiClientContextListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Security;
use Tests\Unit\PrestaShopBundle\EventListener\ContextEventListenerTestCase;

class ApiClientContextListenerTest extends ContextEventListenerTestCase
{
    #[DataProvider('getExpectedClients')]
    public function testBuildBasedOnSecurityToken(int $apiId, string $clientId, array $scopes, ?string $externalIssuer = null): void
    {
        // Create request that mimic a call to external API
        $event = $this->createRequestEvent(new Request());

        $builder = new ApiClientContextBuilder(
            $this->mockRepository($apiId, $clientId, $scopes, $externalIssuer),
            $this->mockConfiguration(['PS_SHOP_DEFAULT' => 42])
        );
        $listener = new ApiClientContextListener(
            $builder,
            $this->mockSecurity($this->mockToken($clientId, $externalIssuer))
        );

        $listener->onKernelRequest($event);

        $apiClientContext = $builder->build();
        $this->assertNotNull($apiClientContext->getApiClient());
        $this->assertEquals($apiId, $apiClientContext->getApiClient()->getId());
        $this->assertEquals($clientId, $apiClientContext->getApiClient()->getClientId());
        $this->assertEquals($scopes, $apiClientContext->getApiClient()->getScopes());
        $this->assertEquals($externalIssuer, $apiClientContext->getApiClient()->getExternalIssuer());
        $this->assertEquals(42, $apiClientContext->getApiClient()->getShopId());
    }

    public static function getExpectedClients(): iterable
    {
        yield 'client with scopes' => [
            42,
            'client_id',
            ['scope1', 'scope3'],
        ];

        yield 'client with empty scopes' => [
            51,
            'any_other_client_id',
            [],
        ];

        yield 'client with empty scopes and external issuer' => [
            51,
            'any_other_client_id',
            [],
            'http://external_authorasition_server',
        ];
    }

    public function testListenWithEmptySecurityToken(): void
    {
        // Create request that mimic a call to external API
        $event = $this->createRequestEvent(new Request());

        $listener = new ApiClientContextListener(
            $this->mockUnusedBuilder(),
            $this->mockSecurity(null)
        );
        $listener->onKernelRequest($event);
    }

    public function testRequestNotForApiIsIgnored(): void
    {
        $event = $this->createRequestEvent(new Request());

        $listener = new ApiClientContextListener(
            $this->mockUnusedBuilder(),
            $this->mockSecurity(null)
        );
        $listener->onKernelRequest($event);
    }

    public function testTokenApiRequestIsIgnored(): void
    {
        // When token access point is called the context listeners should not be executed
        $event = $this->createRequestEvent(new Request([], [], ['_controller' => AccessTokenController::class]));

        $listener = new ApiClientContextListener(
            $this->mockUnusedBuilder(),
            $this->mockSecurity(null)
        );
        $listener->onKernelRequest($event);
    }

    private function mockUnusedBuilder(): ApiClientContextBuilder|MockObject
    {
        $builder = $this->createMock(ApiClientContextBuilder::class);
        $builder->expects($this->never())->method('setClientId');

        return $builder;
    }

    private function mockToken(string $userIdentifier, ?string $externalIssuer): TokenInterface|MockObject
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUserIdentifier')->willReturn($userIdentifier);
        $jwtToken = $this->createMock(JwtTokenUser::class);
        $jwtToken->method('getExternalIssuer')->willReturn($externalIssuer);
        $token->method('getUser')->willReturn($jwtToken);

        return $token;
    }

    private function mockSecurity(?TokenInterface $token): Security|MockObject
    {
        $security = $this->createMock(Security::class);
        $security->method('getToken')->willReturn($token);

        return $security;
    }

    private function mockRepository(int $apiId, string $expectedClientId, array $scopes, ?string $externalIssuer): ApiClientRepository|MockObject
    {
        $apiClient = new ApiClient();
        $apiClient->setId($apiId);
        $apiClient->setScopes($scopes);
        $apiClient->setClientId($expectedClientId);
        if (!empty($externalIssuer)) {
            $apiClient->setExternalIssuer($externalIssuer);
        }

        $builder = $this->createMock(ApiClientRepository::class);
        $builder
            ->method('getByClientId')
            ->with($expectedClientId, $externalIssuer)
            ->willReturn($apiClient)
        ;

        return $builder;
    }
}
