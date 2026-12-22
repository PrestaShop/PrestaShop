<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\ApiPlatform\OpenApi\Adapter;

use ApiPlatform\Metadata\Patch;
use ArrayObject;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\ApiPlatform\OpenApi\Adapter\CommandMappingAdapter;
use Symfony\Component\PropertyAccess\PropertyAccess;

class CommandMappingAdapterTest extends TestCase
{
    public function testSubPropertyRenaming(): void
    {
        $definition = $this->adapt([
            '[redirectOption][redirectTargetId]' => '[redirectOption][redirectTarget]',
        ]);

        $this->assertEquals(new ArrayObject([
            'type' => 'object',
            'properties' => [
                'redirectType' => new ArrayObject(['type' => 'string']),
                'redirectTargetId' => new ArrayObject(['type' => 'integer']),
            ],
            'required' => ['redirectType', 'redirectTargetId'],
        ]), $definition['properties']['redirectOption']);
    }

    public function testTemporaryKeyIsNotDocumented(): void
    {
        $definition = $this->adapt([
            '[redirectOption][redirectTargetId]' => '[redirectOption][redirectTarget]',
            '[redirectOption][redirectType]' => '[coreRedirectOption][redirectType]',
            '[redirectOption][redirectTarget]' => '[coreRedirectOption][redirectTarget]',
            '[coreRedirectOption]' => '[redirectOption]',
        ]);

        $this->assertSame(['redirectOption', 'localizedNames'], array_keys((array) $definition['properties']));
        $this->assertSame(['redirectType', 'redirectTargetId'], array_keys($definition['properties']['redirectOption']['properties']));
    }

    public function testRootRenaming(): void
    {
        $definition = $this->adapt([
            '[names]' => '[localizedNames]',
        ]);

        $this->assertSame(['redirectOption', 'names'], array_keys((array) $definition['properties']));
    }

    public function testSubPropertyMappingBetweenDifferentProperties(): void
    {
        $definition = $this->adapt([
            '[redirection][redirectTargetId]' => '[redirectOption][redirectTarget]',
        ]);

        $this->assertSame(['redirectType', 'redirectTarget'], array_keys($definition['properties']['redirectOption']['properties']));
    }

    /**
     * @param array<string, string> $mapping
     */
    private function adapt(array $mapping): ArrayObject
    {
        $definition = new ArrayObject([
            'type' => 'object',
            'properties' => [
                'redirectOption' => new ArrayObject([
                    'type' => 'object',
                    'properties' => [
                        'redirectType' => new ArrayObject(['type' => 'string']),
                        'redirectTarget' => new ArrayObject(['type' => 'integer']),
                    ],
                    'required' => ['redirectType', 'redirectTarget'],
                ]),
                'localizedNames' => new ArrayObject(['type' => 'object']),
            ],
        ]);

        $adapter = new CommandMappingAdapter(PropertyAccess::createPropertyAccessor());
        $adapter->adapt('UpdateCommand', $definition, new Patch(extraProperties: ['CQRSCommandMapping' => $mapping]));

        return $definition;
    }
}
