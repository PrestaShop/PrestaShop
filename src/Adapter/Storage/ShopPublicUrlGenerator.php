<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Storage;

use Closure;
use Context;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Exception\InvalidArgumentException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\PublicUrlGeneratorInterface;
use Shop;
use Tools;

/**
 * Builds the URL of a file served by the shop, as image URLs are built today: the domain of the shop,
 * or a media server when the shop has some, then its physical URI. The shop is the one given, or the
 * one of the context, or the default shop when there is no single shop in context (CLI, "all shops").
 */
final class ShopPublicUrlGenerator implements PublicUrlGeneratorInterface
{
    /**
     * @var array<int, array{domain: string, domain_ssl: string, physical_uri: string}>
     */
    private array $shopUrls = [];

    /**
     * @param (Closure(): ShopContext)|null $shopContext null in the legacy front-office container, which has no ShopContext
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
        private readonly ShopConfigurationInterface $configuration,
        private readonly ?Closure $shopContext,
    ) {
    }

    public function generate(string $webPath, string $path, ?int $shopId = null): string
    {
        $shopId ??= $this->getContextShopId();
        $shopUrl = $this->getShopUrl($shopId);
        $isSecure = (bool) $this->configuration->get('PS_SSL_ENABLED', false, ShopConstraint::shop($shopId));

        $uri = $shopUrl['physical_uri'] . $webPath . implode('/', array_map('rawurlencode', explode('/', $path)));
        $host = Tools::hasMediaServer() ? Tools::getMediaServer($uri) : ($isSecure ? $shopUrl['domain_ssl'] : $shopUrl['domain']);

        return ($isSecure ? 'https://' : 'http://') . $host . $uri;
    }

    private function getContextShopId(): int
    {
        if ($this->shopContext !== null) {
            try {
                $shopContext = ($this->shopContext)();

                return $shopContext->isSingleShopContext() ? $shopContext->getId() : $this->getDefaultShopId();
            } catch (InvalidArgumentException) {
                // The shop context is lazy, and cannot be built outside of a request: in CLI for instance
            }
        }

        if (Shop::getContext() === Shop::CONTEXT_SHOP && !empty(Context::getContext()->shop->id)) {
            return (int) Context::getContext()->shop->id;
        }

        return $this->getDefaultShopId();
    }

    private function getDefaultShopId(): int
    {
        return (int) $this->configuration->get('PS_SHOP_DEFAULT', 0, ShopConstraint::allShops());
    }

    /**
     * @return array{domain: string, domain_ssl: string, physical_uri: string}
     */
    private function getShopUrl(int $shopId): array
    {
        if (!isset($this->shopUrls[$shopId])) {
            $shopUrl = $this->connection->createQueryBuilder()
                ->select('su.domain', 'su.domain_ssl', 'su.physical_uri')
                ->from($this->dbPrefix . 'shop_url', 'su')
                ->where('su.id_shop = :shopId')
                ->andWhere('su.main = 1')
                ->setParameter('shopId', $shopId)
                ->setMaxResults(1)
                ->executeQuery()
                ->fetchAssociative();

            if ($shopUrl === false) {
                throw new StorageOperationException(sprintf('Shop %d has no main URL.', $shopId));
            }

            $this->shopUrls[$shopId] = [
                'domain' => (string) $shopUrl['domain'],
                'domain_ssl' => (string) $shopUrl['domain_ssl'],
                'physical_uri' => (string) $shopUrl['physical_uri'],
            ];
        }

        return $this->shopUrls[$shopId];
    }
}
