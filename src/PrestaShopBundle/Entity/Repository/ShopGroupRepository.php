<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Entity\Repository;

use PrestaShopBundle\Entity\ShopGroup;

class ShopGroupRepository extends \Doctrine\ORM\EntityRepository
{
    /**
     * Get a list of shop groups for a given search term
     *
     * @param string $searchTerm
     *
     * @return ShopGroup[]
     */
    public function findBySearchTerm(string $searchTerm): array
    {
        $qb = $this->createQueryBuilder('sg')
            ->select('sg')
            ->where('sg.active = true')
            ->andWhere('sg.deleted = false')
            // Escaped so that % and _ are searched as typed instead of acting as LIKE wildcards, with "!" as escape
            // character: a backslash would depend on the NO_BACKSLASH_ESCAPES SQL mode of the server
            ->andWhere("LOWER(sg.name) LIKE :searchTerm ESCAPE '!'")
            ->setParameter('searchTerm', '%' . strtr(strtolower($searchTerm), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');

        return $qb->getQuery()->getResult();
    }

    /**
     * @return ShopGroup[]
     */
    public function findActive(): array
    {
        return $this->findBy(['active' => true]);
    }
}
