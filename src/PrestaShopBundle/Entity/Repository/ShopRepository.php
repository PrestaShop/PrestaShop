<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Entity\Repository;

class ShopRepository extends \Doctrine\ORM\EntityRepository
{
    /**
     * @return bool true if multiple shops exists
     */
    public function haveMultipleShops()
    {
        return count($this->findAll()) > 1;
    }

    /**
     * Get a list of shops for a given search term
     *
     * @param string $searchTerm
     *
     * @return array
     */
    public function findBySearchTerm(string $searchTerm): array
    {
        $qb = $this->createQueryBuilder('s')
            ->select(['s', 'sg'])
            ->join('s.shopGroup', 'sg')
            ->where('s.active = true')
            ->andWhere('s.deleted = false')
            // Escaped so that % and _ are searched as typed instead of acting as LIKE wildcards, with "!" as escape
            // character: a backslash would depend on the NO_BACKSLASH_ESCAPES SQL mode of the server
            ->andWhere("LOWER(s.name) LIKE :searchTerm ESCAPE '!'")
            ->setParameter('searchTerm', '%' . strtr(strtolower($searchTerm), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');

        return $qb->getQuery()->getResult();
    }
}
