<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Reads and writes the authorization roles granted to the profiles
 */
final class ProfilePermissionRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
    ) {
    }

    /**
     * @return string[] slugs of the roles granted to the profile, on tabs and on modules
     */
    public function getGrantedRoles(int $profileId): array
    {
        $roles = [];
        foreach (['access', 'module_access'] as $table) {
            $roles[] = $this->connection->createQueryBuilder()
                ->select('r.slug')
                ->from($this->dbPrefix . $table, 'a')
                ->innerJoin('a', $this->dbPrefix . 'authorization_role', 'r', 'r.id_authorization_role = a.id_authorization_role')
                ->where('a.id_profile = :profileId')
                ->setParameter('profileId', $profileId)
                ->executeQuery()
                ->fetchFirstColumn()
            ;
        }

        return array_merge(...$roles);
    }

    /**
     * Only the given roles are changed, the profile keeps its other ones.
     *
     * @param array<string, bool> $tabRoles slug => granted
     * @param array<string, bool> $moduleRoles slug => granted
     */
    public function updateRoles(int $profileId, array $tabRoles, array $moduleRoles): void
    {
        $this->connection->transactional(function () use ($profileId, $tabRoles, $moduleRoles): void {
            $this->updateTable('access', $profileId, $tabRoles);
            $this->updateTable('module_access', $profileId, $moduleRoles);
        });
    }

    /**
     * @param array<string, bool> $roles
     */
    private function updateTable(string $table, int $profileId, array $roles): void
    {
        $granted = array_keys(array_filter($roles));
        $removed = array_keys(array_filter($roles, static fn (bool $isGranted): bool => !$isGranted));
        $accessTable = $this->dbPrefix . $table;
        $roleTable = $this->dbPrefix . 'authorization_role';

        if (!empty($granted)) {
            foreach ($granted as $slug) {
                // Tabs and modules inserted directly in database may have no role yet
                $this->connection->executeStatement("INSERT IGNORE INTO $roleTable (slug) VALUES (:slug)", ['slug' => $slug]);
            }
            $this->connection->executeStatement(
                "INSERT IGNORE INTO $accessTable (id_profile, id_authorization_role)
                SELECT :profileId, id_authorization_role FROM $roleTable WHERE slug IN (:slugs)",
                ['profileId' => $profileId, 'slugs' => $granted],
                ['slugs' => ArrayParameterType::STRING]
            );
        }

        if (!empty($removed)) {
            $this->connection->executeStatement(
                "DELETE FROM $accessTable WHERE id_profile = :profileId
                AND id_authorization_role IN (SELECT id_authorization_role FROM $roleTable WHERE slug IN (:slugs))",
                ['profileId' => $profileId, 'slugs' => $removed],
                ['slugs' => ArrayParameterType::STRING]
            );
        }
    }
}
