<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Address;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionRepositoryInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionShopFilterInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyScope;
use PrestaShop\PrestaShop\Core\ExtraProperty\Value\ExtraPropertyValueCaster;
use PrestaShop\PrestaShop\Core\ExtraProperty\Value\ExtraPropertyWriterInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Preserves stored address values when an address used by an order is replaced.
 */
final class AddressExtraPropertiesCopier
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $prefix,
        private readonly ExtraPropertyDefinitionRepositoryInterface $repository,
        private readonly ExtraPropertyDefinitionShopFilterInterface $definitionShopFilter,
        private readonly ExtraPropertyWriterInterface $writer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Read before resetting the address id. Unlike the presentation reader, SQL errors
     * must abort duplication rather than turn stored values into defaults.
     *
     * @return array<string, array<string, mixed>>
     *
     * @throws AddressException
     */
    public function read(int $addressId): array
    {
        try {
            // Addresses have COMMON storage only. Preserve definitions available in other
            // shops too: these values belong to the address, not to the current form.
            $definitions = $this->definitionShopFilter->filterByShopConstraint(
                $this->repository->getAllDefinitions()->filterByTableName('address')->filterByScope(ExtraPropertyScope::COMMON),
                ShopConstraint::allShops()
            );
            if ($definitions->isEmpty()) {
                return [];
            }

            $columns = [];
            foreach ($definitions as $definition) {
                $columns[] = $this->connection->quoteIdentifier($definition->getStorageColumnName());
            }
            $row = $this->connection->fetchAssociative(
                'SELECT ' . implode(', ', $columns)
                . ' FROM ' . $this->connection->quoteIdentifier($this->prefix . $definitions->first()->getExtraTableName())
                . ' WHERE ' . $this->connection->quoteIdentifier('id_address') . ' = :addressId',
                ['addressId' => $addressId]
            );
            if (false === $row) {
                return [];
            }

            $values = [];
            foreach ($definitions as $definition) {
                $values[$definition->getNormalizedModuleKey()][$definition->getPropertyName()] = ExtraPropertyValueCaster::castFromDb(
                    $definition->getType(),
                    $row[$definition->getStorageColumnName()],
                    $definition->isNullable()
                );
            }

            return $values;
        } catch (DBALException $exception) {
            $this->logFailure('Unable to read address extra properties.', $addressId, $exception);
            throw new AddressException(sprintf('Unable to read extra properties for address "%d".', $addressId), 0, $exception);
        }
    }

    /**
     * Copy during persistence, before AddAfter hooks, after native dirty fields were saved.
     * Exclude explicit changes, including false, empty strings and null.
     *
     * @param array<string, array<string, mixed>> $originalValues
     * @param array<string, array<string, mixed>> $modifiedValues
     *
     * @throws AddressException
     */
    public function copy(int $newAddressId, array $originalValues, array $modifiedValues): void
    {
        $values = [];
        foreach ($originalValues as $moduleName => $properties) {
            $unchanged = array_diff_key($properties, $modifiedValues[$moduleName] ?? []);
            if ([] !== $unchanged) {
                $values[$moduleName] = $unchanged;
            }
        }
        if ([] === $values) {
            return;
        }

        try {
            $this->writer->writeAll('address', 'id_address', $newAddressId, $values, ShopConstraint::allShops());
        } catch (DBALException $exception) {
            $this->logFailure('Unable to copy address extra properties.', $newAddressId, $exception);
            throw new AddressException(sprintf('Unable to copy extra properties to address "%d".', $newAddressId), 0, $exception);
        }
    }

    private function logFailure(string $message, int $addressId, DBALException $exception): void
    {
        try {
            $this->logger->error($message . ' ' . $exception->getMessage(), [
                'object_type' => 'Address',
                'object_id' => $addressId,
                'exception' => $exception,
            ]);
        } catch (Throwable) {
            // A failing logger must not mask the persistence error or skip native hooks.
        }
    }
}
