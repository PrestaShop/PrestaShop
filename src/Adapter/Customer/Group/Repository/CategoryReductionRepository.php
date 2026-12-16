<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use GroupReduction;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotUpdateGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

/**
 * Category reductions of a customer group (group_reduction), stored as a fraction (0.1 for 10%),
 * and their per-product projection (product_group_reduction_cache) read by the price calculation.
 */
final class CategoryReductionRepository extends AbstractObjectModelRepository
{
    private const PERCENT_RATIO = '100';

    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
    ) {
    }

    /**
     * @return array<int, DecimalNumber> reduction percents indexed by category ID
     */
    public function getCategoryReductions(int $groupId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('gr.id_category, gr.reduction')
            ->from($this->dbPrefix . 'group_reduction', 'gr')
            ->where('gr.id_group = :groupId')
            ->setParameter('groupId', $groupId)
            ->orderBy('gr.id_group_reduction', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $reductions = [];
        foreach ($rows as $row) {
            $reductions[(int) $row['id_category']] = (new DecimalNumber((string) $row['reduction']))->times(new DecimalNumber(self::PERCENT_RATIO));
        }

        return $reductions;
    }

    /**
     * Replaces all the category reductions of the group and grants the group access to their categories, like the
     * legacy page does. Each reduction is saved through the GroupReduction ObjectModel, which dispatches its
     * actionObject hooks and fills the product reduction cache (highest reduction of the product's categories).
     *
     * @param CategoryReduction[] $categoryReductions
     *
     * @throws CannotUpdateGroupException
     */
    public function setCategoryReductions(int $groupId, array $categoryReductions): void
    {
        $this->deleteGroupRows('group_reduction', $groupId);
        $this->deleteGroupRows('product_group_reduction_cache', $groupId);
        $this->addMissingCategoryAccess($groupId, array_map(
            static fn (CategoryReduction $categoryReduction): int => $categoryReduction->getCategoryId()->getValue(),
            $categoryReductions
        ));

        foreach ($categoryReductions as $categoryReduction) {
            $groupReduction = new GroupReduction();
            $groupReduction->id_group = $groupId;
            $groupReduction->id_category = $categoryReduction->getCategoryId()->getValue();
            $groupReduction->reduction = (float) (string) $categoryReduction->getReductionPercent()->dividedBy(new DecimalNumber(self::PERCENT_RATIO));

            $this->addObjectModel($groupReduction, CannotUpdateGroupException::class);
        }
    }

    private function deleteGroupRows(string $table, int $groupId): void
    {
        $this->connection->createQueryBuilder()
            ->delete($this->dbPrefix . $table)
            ->where('id_group = :groupId')
            ->setParameter('groupId', $groupId)
            ->executeStatement()
        ;
    }

    /**
     * @param int[] $categoryIds
     */
    private function addMissingCategoryAccess(int $groupId, array $categoryIds): void
    {
        if (empty($categoryIds)) {
            return;
        }

        $accessibleCategoryIds = array_map('intval', $this->connection->createQueryBuilder()
            ->select('cg.id_category')
            ->from($this->dbPrefix . 'category_group', 'cg')
            ->where('cg.id_group = :groupId')
            ->andWhere('cg.id_category IN (:categoryIds)')
            ->setParameter('groupId', $groupId)
            ->setParameter('categoryIds', $categoryIds, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchFirstColumn()
        );

        foreach (array_diff($categoryIds, $accessibleCategoryIds) as $categoryId) {
            $this->connection->createQueryBuilder()
                ->insert($this->dbPrefix . 'category_group')
                ->values([
                    'id_category' => ':categoryId',
                    'id_group' => ':groupId',
                ])
                ->setParameter('categoryId', $categoryId)
                ->setParameter('groupId', $groupId)
                ->executeStatement()
            ;
        }
    }
}
