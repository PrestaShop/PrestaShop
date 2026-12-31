<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ExtraProperty\Schema;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinition;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyType;
use PrestaShop\PrestaShop\Core\ExtraProperty\Schema\ColumnDefinitionMapper;

class ColumnDefinitionMapperTest extends TestCase
{
    #[DataProvider('sqlDefinitionProvider')]
    public function testGetSqlDefinition(ExtraPropertyDefinition $options, string $expected): void
    {
        $this->assertSame($expected, ColumnDefinitionMapper::getSqlDefinition($options));
    }

    public static function sqlDefinitionProvider(): array
    {
        return [
            // INT
            'int nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::INT, nullable: true),
                'INT(11) NULL',
            ],
            'int not null' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::INT, nullable: false),
                'INT(11) NOT NULL',
            ],
            'int with default' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::INT, nullable: false, defaultValue: 0),
                'INT(11) NOT NULL DEFAULT 0',
            ],

            // BOOL
            'bool nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::BOOL, nullable: true),
                'TINYINT(1) UNSIGNED NULL',
            ],
            'bool not null' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::BOOL, nullable: false),
                'TINYINT(1) UNSIGNED NOT NULL',
            ],
            'bool with default 1' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::BOOL, nullable: false, defaultValue: 1),
                'TINYINT(1) UNSIGNED NOT NULL DEFAULT 1',
            ],

            // STRING
            'string default size nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true),
                'VARCHAR(255) NULL',
            ],
            'string custom size' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true, size: 64),
                'VARCHAR(64) NULL',
            ],
            'string null size falls back to 255' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: false, size: null),
                'VARCHAR(255) NOT NULL',
            ],
            'string zero size falls back to 255' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: false, size: 0),
                'VARCHAR(255) NOT NULL',
            ],
            'string with quoted default' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true, defaultValue: 'hello'),
                "VARCHAR(255) NULL DEFAULT 'hello'",
            ],
            'string default with single quote escaping' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true, defaultValue: "it's"),
                "VARCHAR(255) NULL DEFAULT 'it''s'",
            ],

            // FLOAT
            'float nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::FLOAT, nullable: true),
                'DECIMAL(20,6) NULL',
            ],
            'float not null with default' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::FLOAT, nullable: false, defaultValue: 0.0),
                'DECIMAL(20,6) NOT NULL DEFAULT 0',
            ],

            // DATE
            'date nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::DATE, nullable: true),
                'DATETIME NULL',
            ],
            'date with default' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::DATE, nullable: false, defaultValue: '2000-01-01 00:00:00'),
                "DATETIME NOT NULL DEFAULT '2000-01-01 00:00:00'",
            ],

            // HTML
            'html nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::HTML, nullable: true),
                'TEXT NULL',
            ],
            'html not null' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::HTML, nullable: false),
                'TEXT NOT NULL',
            ],

            // JSON
            'json nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::JSON, nullable: true),
                'LONGTEXT NULL',
            ],
            'json not null' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::JSON, nullable: false),
                'LONGTEXT NOT NULL',
            ],

            // CHOICE with enum values
            'choice with values nullable' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: true, enumValues: ['pending', 'active', 'closed']),
                "ENUM('pending','active','closed') NULL",
            ],
            'choice with values not null with default' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: false, enumValues: ['a', 'b'], defaultValue: 'a'),
                "ENUM('a','b') NOT NULL DEFAULT 'a'",
            ],
            'choice enum value with single-quote escaping' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: true, enumValues: ["it's", 'normal']),
                "ENUM('it''s','normal') NULL",
            ],
            // CHOICE without enum values falls back to VARCHAR(64)
            'choice without enum values' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: true, enumValues: []),
                'VARCHAR(64) NULL',
            ],
            'choice with null enum values' => [
                new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: true, enumValues: null),
                'VARCHAR(64) NULL',
            ],
        ];
    }

    public function testEnumValuesNonStringItemsAreFiltered(): void
    {
        // enumValues can only contain strings; mixed arrays should filter non-strings
        $options = new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test',
            type: ExtraPropertyType::CHOICE,
            nullable: true,
            enumValues: ['valid', 'also_valid'],
        );

        $this->assertSame("ENUM('valid','also_valid') NULL", ColumnDefinitionMapper::getSqlDefinition($options));
    }

    public function testNoDefaultValueOmitsDefaultClause(): void
    {
        $options = new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::INT, nullable: true, defaultValue: null);

        $this->assertSame('INT(11) NULL', ColumnDefinitionMapper::getSqlDefinition($options));
        $this->assertStringNotContainsString('DEFAULT', ColumnDefinitionMapper::getSqlDefinition($options));
    }

    /**
     * A value ending in a backslash must not escape the closing quote of the DEFAULT
     * clause: MySQL runs without NO_BACKSLASH_ESCAPES by default, so the backslash is
     * doubled and the literal stays closed instead of leaking into executable SQL.
     */
    public function testDefaultValueEscapesBackslash(): void
    {
        $options = new ExtraPropertyDefinition(
            entityName: 'entity', propertyName: 'test',
            type: ExtraPropertyType::STRING, nullable: true, defaultValue: 'a\\',
        );

        $this->assertSame("VARCHAR(255) NULL DEFAULT 'a\\\\'", ColumnDefinitionMapper::getSqlDefinition($options));
    }

    /**
     * A crafted default that mixes a backslash and a quote to break out of the literal
     * (a\' , ADD COLUMN ...) must be fully neutralised: both the backslash and the quote
     * are doubled, so the injected text stays inside the string literal.
     *
     * The same escapeStringLiteral() builds the ENUM literals; enum values additionally refuse
     * the backslash at construction (see ExtraPropertyDefinitionTest), so the DEFAULT
     * clause is the only path a backslash can still reach the mapper through.
     */
    public function testDefaultValueNeutralisesLiteralBreakoutAttempt(): void
    {
        $options = new ExtraPropertyDefinition(
            entityName: 'entity', propertyName: 'test',
            type: ExtraPropertyType::STRING, nullable: true, defaultValue: "a\\' , ADD COLUMN pwned INT",
        );

        $this->assertSame(
            "VARCHAR(255) NULL DEFAULT 'a\\\\'' , ADD COLUMN pwned INT'",
            ColumnDefinitionMapper::getSqlDefinition($options)
        );
    }

    #[DataProvider('enumColumnTypeProvider')]
    public function testParseEnumValuesFromSqlColumnType(string $sqlColumnType, ?array $expected): void
    {
        $this->assertSame($expected, ColumnDefinitionMapper::parseEnumValues($sqlColumnType));
    }

    public static function enumColumnTypeProvider(): iterable
    {
        yield 'plain enum' => ["enum('box','bag','pallet')", ['box', 'bag', 'pallet']];
        yield 'uppercase enum' => ["ENUM('a','b')", ['a', 'b']];
        yield 'escaped quote in literal' => ["enum('it''s','plain')", ["it's", 'plain']];
        yield 'varchar is not enum' => ['varchar(255)', null];
        yield 'int is not enum' => ['int(11)', null];
        yield 'set is not enum' => ["set('a','b')", null];
    }

    /**
     * @dataProvider postgreSqlDefinitionProvider
     */
    public function testGetSqlDefinitionForPostgreSql(ExtraPropertyDefinition $options, string $expected): void
    {
        $this->assertSame($expected, ColumnDefinitionMapper::getSqlDefinition($options, true));
    }

    public static function postgreSqlDefinitionProvider(): iterable
    {
        yield 'int' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::INT, nullable: false, defaultValue: 0),
            'INTEGER NOT NULL DEFAULT 0',
        ];
        yield 'bool' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::BOOL, nullable: true),
            'SMALLINT NULL',
        ];
        yield 'date' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::DATE, nullable: true),
            'TIMESTAMP NULL',
        ];
        yield 'json' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::JSON, nullable: true),
            'TEXT NULL',
        ];
        yield 'choice is a varchar, its literals go to a CHECK' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: false, enumValues: ['a', 'b'], defaultValue: 'a'),
            "VARCHAR(255) NOT NULL DEFAULT 'a'",
        ];
        // Standard-conforming strings: the backslash is literal, only the quote is doubled
        yield 'string default keeps backslash' => [
            new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true, defaultValue: "a\\'b"),
            "VARCHAR(255) NULL DEFAULT 'a\\''b'",
        ];
    }

    public function testPostgreSqlEnumCheck(): void
    {
        $options = new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::CHOICE, nullable: true, enumValues: ['a', "it's"]);

        $this->assertSame("\"col\" IN ('a','it''s')", ColumnDefinitionMapper::getPostgreSqlEnumCheck($options, '"col"'));
    }

    public function testPostgreSqlEnumCheckIsNullWithoutLiterals(): void
    {
        $options = new ExtraPropertyDefinition(entityName: 'entity', propertyName: 'test', type: ExtraPropertyType::STRING, nullable: true);

        $this->assertNull(ColumnDefinitionMapper::getPostgreSqlEnumCheck($options, '"col"'));
    }
}
