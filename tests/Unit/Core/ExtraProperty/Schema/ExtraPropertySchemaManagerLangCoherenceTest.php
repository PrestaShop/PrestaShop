<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ExtraProperty\Schema;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinition;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyScope;
use PrestaShop\PrestaShop\Core\ExtraProperty\Schema\ExtraPropertySchemaManager;
use Psr\Log\NullLogger;

/**
 * Covers ExtraPropertySchemaManager::assertLangBaseTableShopCoherence() for an entity
 * whose classified name is a built-in PHP class rather than an ObjectModel.
 */
class ExtraPropertySchemaManagerLangCoherenceTest extends TestCase
{
    public function testLangPropertyOnEntityNamedAfterBuiltInClassSkipsTheShopCheck(): void
    {
        // "attribute" classifies to Attribute, PHP's built-in attribute class since PHP 8
        $this->assertTrue(class_exists('Attribute'));
        $this->assertFalse(is_subclass_of('Attribute', 'ObjectModelCore'));

        $connection = $this->createMock(Connection::class);
        // No ObjectModel declares this entity as multilang_shop, so the lang table is not introspected
        $connection->expects($this->never())->method('createSchemaManager');

        $manager = new class($connection, 'ps_', new NullLogger()) extends ExtraPropertySchemaManager {
            public function assertCoherence(ExtraPropertyDefinition $definition, string $baseTableName): void
            {
                $this->assertLangBaseTableShopCoherence($definition, $baseTableName);
            }
        };

        $manager->assertCoherence(
            new ExtraPropertyDefinition(
                entityName: 'attribute',
                propertyName: 'test_field',
                scope: ExtraPropertyScope::LANG,
                moduleName: 'mymodule',
            ),
            'ps_attribute_lang'
        );
    }
}
