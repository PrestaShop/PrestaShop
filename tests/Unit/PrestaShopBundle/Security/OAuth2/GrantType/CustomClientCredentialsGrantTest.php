<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Security\OAuth2\GrantType;

use DateInterval;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Security\OAuth2\GrantType\CustomClientCredentialsGrant;
use PrestaShopBundle\Security\OAuth2\Repository\ClientRepository;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;

final class CustomClientCredentialsGrantTest extends TestCase
{
    /**
     * @dataProvider invalidCredentialsProvider
     */
    public function testInvalidCredentials(array $credentials, int $expectedStatusCode, string $expectedErrorType, ?string $expectedHint): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(['grant_type' => 'client_credentials'] + $credentials);
        $request->method('hasHeader')->willReturn(false);

        $grant = new CustomClientCredentialsGrant();
        $grant->setClientRepository(new ClientRepository(
            new InMemoryUserProvider(),
            $this->createMock(UserPasswordHasherInterface::class)
        ));

        try {
            $grant->respondToAccessTokenRequest($request, $this->createMock(ResponseTypeInterface::class), new DateInterval('PT1H'));
            $this->fail('An OAuthServerException was expected');
        } catch (OAuthServerException $exception) {
            $this->assertSame($expectedStatusCode, $exception->getHttpStatusCode());
            $this->assertSame($expectedErrorType, $exception->getErrorType());
            $this->assertSame($expectedHint, $exception->getHint());
        }
    }

    /**
     * @dataProvider malformedScopeProvider
     */
    public function testMalformedScope(array $scopeParameters): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([
            'grant_type' => 'client_credentials',
            'client_id' => 'x',
            'client_secret' => 'y',
        ] + $scopeParameters);
        $request->method('hasHeader')->willReturn(false);

        $passwordHasher = $this->createMock(UserPasswordHasherInterface::class);
        $passwordHasher->method('isPasswordValid')->willReturn(true);

        $grant = new CustomClientCredentialsGrant();
        $grant->setClientRepository(new ClientRepository(new InMemoryUserProvider(['x' => ['password' => 'y']]), $passwordHasher));

        try {
            $grant->respondToAccessTokenRequest($request, $this->createMock(ResponseTypeInterface::class), new DateInterval('PT1H'));
            $this->fail('An OAuthServerException was expected');
        } catch (OAuthServerException $exception) {
            $this->assertSame(400, $exception->getHttpStatusCode());
            $this->assertSame('invalid_request', $exception->getErrorType());
            $this->assertSame('Check the `scope` parameter', $exception->getHint());
        }
    }

    public function malformedScopeProvider(): iterable
    {
        yield 'nested scope' => [['scope' => [['hook_read']]]];
        yield 'nested scopes' => [['scopes' => ['hook_read', ['hook_write']]]];
        yield 'integer scope' => [['scope' => 42]];
    }

    public function invalidCredentialsProvider(): iterable
    {
        yield 'array client_id' => [['client_id' => ['x'], 'client_secret' => 'y'], 400, 'invalid_request', 'Check the `client_id` parameter'];
        yield 'integer client_id' => [['client_id' => 42, 'client_secret' => 'y'], 400, 'invalid_request', 'Check the `client_id` parameter'];
        yield 'missing client_id' => [['client_secret' => 'y'], 400, 'invalid_request', 'Check the `client_id` parameter'];
        yield 'array client_secret' => [['client_id' => 'x', 'client_secret' => ['y']], 400, 'invalid_request', 'Check the `client_secret` parameter'];
        yield 'unknown client_id' => [['client_id' => 'x', 'client_secret' => 'y'], 401, 'invalid_client', null];
    }
}
