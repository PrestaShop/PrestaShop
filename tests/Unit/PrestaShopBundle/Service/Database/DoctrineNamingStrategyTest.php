<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Service\Database;

use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Service\Database\DoctrineNamingStrategy;
use Tests\Unit\PrestaShopBundle\Service\Database\Fixtures\JoinTableEntities;
use Tests\Unit\PrestaShopBundle\Service\Database\Fixtures\Target;

class DoctrineNamingStrategyTest extends TestCase
{
    public function testJoinTableNameFromAttribute(): void
    {
        $namingStrategy = new DoctrineNamingStrategy(null, 'ps_');

        $this->assertSame(
            'ps_attribute_table',
            $namingStrategy->joinTableName(JoinTableEntities::class, Target::class, 'mappedWithAttribute')
        );
    }

    public function testJoinTableNameFromAnnotation(): void
    {
        $namingStrategy = new DoctrineNamingStrategy(new AnnotationReader(), 'ps_');

        $this->assertSame(
            'ps_annotation_table',
            $namingStrategy->joinTableName(JoinTableEntities::class, Target::class, 'mappedWithAnnotation')
        );
    }

    public function testDefaultJoinTableName(): void
    {
        $namingStrategy = new DoctrineNamingStrategy(new AnnotationReader(), 'ps_');

        $this->assertSame(
            'ps_join_table_entities_target',
            $namingStrategy->joinTableName(JoinTableEntities::class, Target::class, 'withoutPsTable')
        );
        $this->assertSame(
            'ps_join_table_entities_target',
            (new DoctrineNamingStrategy(null, 'ps_'))->joinTableName(JoinTableEntities::class, Target::class, 'mappedWithAnnotation')
        );
    }
}
