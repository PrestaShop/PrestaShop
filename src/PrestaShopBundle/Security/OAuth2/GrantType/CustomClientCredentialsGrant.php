<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Security\OAuth2\GrantType;

use DateInterval;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\ClientCredentialsGrant;
use PrestaShopBundle\Security\OAuth2\Entity\Client;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The default class does not allow to modify the lifetime of a token.
 * This class allow to set a different lifetime for each token.
 */
class CustomClientCredentialsGrant extends ClientCredentialsGrant
{
    /**
     * @return AccessTokenEntityInterface
     */
    protected function issueAccessToken(
        DateInterval $accessTokenTTL,
        ClientEntityInterface $client,
        $userIdentifier,
        array $scopes = []
    ) {
        /** @var Client $client */
        if ($client->getLifetime() !== null) {
            $accessTokenTTL = DateInterval::createFromDateString($client->getLifetime() . ' seconds');
        }

        return parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
    }

    /**
     * League 8.x only checks the type of client_secret, a malformed client_id would end up in a TypeError.
     *
     * @return array{0: string, 1: string|null}
     *
     * @throws OAuthServerException
     */
    protected function getClientCredentials(ServerRequestInterface $request)
    {
        [$clientId, $clientSecret] = parent::getClientCredentials($request);

        if (!is_string($clientId)) {
            throw OAuthServerException::invalidRequest('client_id');
        }

        return [$clientId, $clientSecret];
    }

    /**
     * By default, League client credentials implementation only accepts scopes to be passed via the `scope` parameters
     * and multiple scopes must be separated with spaces. We want to offer more possibilities:
     *   - scope: array of string, strings separated by commas or strings separated by spaces
     *   - scopes: array of string, strings separated by commas or strings separated by spaces
     *
     * When both parameters are provided however, we throw an exception as we cannot tell which one should be prioritized.
     *
     * @param string $parameter
     * @param ServerRequestInterface $request
     * @param string|null $default
     *
     * @return string|null
     *
     * @throws OAuthServerException
     */
    protected function getRequestParameter($parameter, ServerRequestInterface $request, $default = null)
    {
        // Any other parameter is not modified
        if ($parameter !== 'scope') {
            return parent::getRequestParameter($parameter, $request, $default);
        }

        // Scopes are handled separately
        $parsedBody = (array) $request->getParsedBody();
        if (isset($parsedBody['scope'], $parsedBody['scopes'])) {
            throw OAuthServerException::invalidRequest($parameter, 'Use either scope or scopes parameter, not both.');
        }

        if (isset($parsedBody['scope'])) {
            return $this->convertScopeParameterIntoLeagueExpectedScope($parsedBody['scope']);
        }
        if (isset($parsedBody['scopes'])) {
            return $this->convertScopeParameterIntoLeagueExpectedScope($parsedBody['scopes']);
        }

        return null;
    }

    /**
     * @throws OAuthServerException
     */
    private function convertScopeParameterIntoLeagueExpectedScope(mixed $scope): ?string
    {
        if (empty($scope)) {
            return null;
        }

        if (is_string($scope)) {
            // Prioritize separation by comma, else use space
            if (str_contains($scope, ',')) {
                $scopes = explode(',', $scope);
            } else {
                $scopes = explode(' ', $scope);
            }
            $scopes = array_map(fn (string $scope) => trim($scope), $scopes);
        } else {
            if (!is_array($scope) || array_filter($scope, 'is_string') !== $scope) {
                throw OAuthServerException::invalidRequest('scope');
            }
            $scopes = array_map(fn (string $scope) => trim($scope), $scope);
        }

        return implode(' ', $scopes);
    }
}
