<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\SqlManager\QueryHandler;

use Db;
use PHPSQLParser\PHPSQLParser;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\Exception\SqlRequestException;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\Exception\SqlRequestNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\Query\GetSqlRequestExecutionResult;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\QueryHandler\GetSqlRequestExecutionResultHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\SqlRequestExecutionResult;
use PrestaShopException;
use RequestSql;

/**
 * Class GetSqlRequestExecutionResultHandler.
 *
 * @internal
 */
#[AsQueryHandler]
final class GetSqlRequestExecutionResultHandler implements GetSqlRequestExecutionResultHandlerInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws SqlRequestNotFoundException
     * @throws SqlRequestException
     */
    public function handle(GetSqlRequestExecutionResult $query)
    {
        try {
            $id = $query->getSqlRequestId()->getValue();
            $entity = new RequestSql($id);

            if (0 >= $entity->id) {
                throw new SqlRequestNotFoundException(sprintf('SqlRequest with id %s was not found', $id));
            }

            $rows = Db::getInstance()->executeS($entity->sql);

            if (empty($rows)) {
                return new SqlRequestExecutionResult([], []);
            }

            $columns = array_keys(reset($rows));
            $rows = $this->hideSensitiveData($rows, $entity->sql);

            return new SqlRequestExecutionResult(
                $columns,
                $rows
            );
        } catch (PrestaShopException $e) {
            throw new SqlRequestException('Unexpected error occurred', 0, $e);
        }
    }

    /**
     * Replaces sensitive data with placeholder values.
     *
     * @param array $records
     * @param string $query
     *
     * @return array
     */
    private function hideSensitiveData(array $records, string $query): array
    {
        $sensitiveAttributes = array_merge($this->getSensitiveAttributes($query), $this->getPositionalSensitiveAttributes($query, $records));

        foreach ($records as $key => $record) {
            foreach ($sensitiveAttributes as $sensitiveAttribute => $placeholder) {
                if (isset($record[$sensitiveAttribute])) {
                    $records[$key][$sensitiveAttribute] = $placeholder;
                }
            }
        }

        return $records;
    }

    /**
     * Detect from list of sensitive attributes if function or alias are used in the sql query
     * then add alias in the list of sensitives attributes to hide.
     *
     * @param string $query
     *
     * @return array
     */
    private function getSensitiveAttributes(string $query): array
    {
        $sensitiveAttributes = (new RequestSql())->attributes;
        $parser = new PHPSQLParser();
        $parsed = $parser->parse($query);
        foreach ($parsed['SELECT'] ?? [] as $selectField) {
            if (is_array($selectField['alias'])) {
                $alias = $selectField['alias']['name'];
                while (is_array($selectField['sub_tree'])) {
                    $selectField = $selectField['sub_tree'][0];
                }
                if (!isset($selectField['no_quotes']['parts'])) {
                    continue;
                }
                $field = end($selectField['no_quotes']['parts']);
                if (array_key_exists($field, $sensitiveAttributes)) {
                    $alias = str_replace(['"', "'", '`'], '', $alias);
                    $sensitiveAttributes[$alias] = $sensitiveAttributes[$field];
                }
            }
        }

        return $sensitiveAttributes;
    }

    /**
     * Second pass: mask by output position when a sensitive column is referenced
     * anywhere inside a select expression (for example an aggregate or another
     * function argument) or in any UNION branch. MySQL names UNION output
     * columns after the first branch, and names unaliased expressions after the
     * expression itself, so alias-based detection alone can leak the value
     * under an unrelated output name.
     */
    private function getPositionalSensitiveAttributes(string $query, array $records): array
    {
        if ([] === $records) {
            return [];
        }

        $firstRecord = reset($records);
        $outputColumns = array_keys($firstRecord);
        $sensitiveAttributes = (new RequestSql())->attributes;
        $parsed = (new PHPSQLParser())->parse($query);
        if (!is_array($parsed)) {
            return [];
        }

        $maskedAttributes = [];
        foreach ($this->getSelectBranches($parsed) as $branch) {
            foreach ($branch['SELECT'] as $position => $selectField) {
                $placeholder = $this->findSensitivePlaceholder($selectField, $sensitiveAttributes);
                if (null === $placeholder) {
                    continue;
                }
                if (isset($outputColumns[$position])) {
                    $maskedAttributes[$outputColumns[$position]] = $placeholder;
                }
                if (isset($selectField['alias']['name'])) {
                    $alias = str_replace(['"', "'", '`'], '', $selectField['alias']['name']);
                    $maskedAttributes[$alias] = $placeholder;
                }
            }
        }

        return $maskedAttributes;
    }

    private function getSelectBranches(array $parsed): array
    {
        foreach (['UNION', 'UNION ALL', 'INTERSECT', 'EXCEPT'] as $setOperator) {
            if (!isset($parsed[$setOperator]) || !is_array($parsed[$setOperator])) {
                continue;
            }
            $branches = [];
            foreach ($parsed[$setOperator] as $branch) {
                if (is_array($branch) && isset($branch['SELECT'])) {
                    $branches[] = $branch;
                }
            }
            if ([] !== $branches) {
                return $branches;
            }
        }

        return isset($parsed['SELECT']) ? [$parsed] : [];
    }

    private function findSensitivePlaceholder(array $expression, array $sensitiveAttributes): ?string
    {
        if (($expression['expr_type'] ?? null) === 'colref' && isset($expression['no_quotes']['parts'])) {
            $parts = $expression['no_quotes']['parts'];
            $field = strtolower((string) end($parts));
            if (isset($sensitiveAttributes[$field])) {
                return $sensitiveAttributes[$field];
            }
        }

        foreach ($expression as $value) {
            if (is_array($value)) {
                $placeholder = $this->findSensitivePlaceholder($value, $sensitiveAttributes);
                if (null !== $placeholder) {
                    return $placeholder;
                }
            }
        }

        return null;
    }
}
