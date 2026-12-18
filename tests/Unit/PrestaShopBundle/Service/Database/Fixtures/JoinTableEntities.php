<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Service\Database\Fixtures;

use Doctrine\ORM\Mapping as ORM;

class JoinTableEntities
{
    #[ORM\JoinTable(options: ['ps_table' => 'attribute_table'])]
    public array $mappedWithAttribute = [];

    /**
     * Module entities may still be mapped with annotations.
     *
     * @ORM\JoinTable(options={"ps_table"="annotation_table"})
     */
    public array $mappedWithAnnotation = [];

    public array $withoutPsTable = [];
}
