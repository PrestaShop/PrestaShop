<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\CommandBuilder\Product;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Command\RemoveAllFeatureValuesFromProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Command\SetProductFeatureValuesCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Exception\InvalidProductFeatureValuesFormatException;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\CommandBuilder\Product\FeatureValuesCommandsBuilder;

class FeatureValuesCommandsBuilderTest extends AbstractProductCommandBuilderTestCase
{
    /**
     * @param array $formData
     * @param array $expectedCommands
     */
    #[DataProvider('getExpectedCommands')]
    public function testBuildCommand(array $formData, array $expectedCommands): void
    {
        $builder = new FeatureValuesCommandsBuilder();
        $builtCommands = $builder->buildCommands($this->getProductId(), $formData, $this->getSingleShopConstraint());
        $this->assertEquals($expectedCommands, $builtCommands);
    }

    public function getExpectedCommands(): Generator
    {
        yield 'random useless no commands' => [
            [
                'random' => ['useless'],
            ],
            [],
        ];

        yield 'empty features no commands' => [
            [
                'details' => [
                    'features' => [],
                ],
            ],
            [],
        ];

        yield 'empty feature values, remove all command' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [],
                    ],
                ],
            ],
            [new RemoveAllFeatureValuesFromProductCommand($this->getProductId()->getValue())],
        ];

        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 51],
            ]
        );
        yield 'assign existing feature value' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => 'english',
            2 => 'french',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'custom_values' => $localizedValues],
            ]
        );
        yield 'create new custom values' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => '0',
            2 => '',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'custom_values' => $localizedValues],
            ]
        );
        yield 'zero is accepted as a custom value' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 69],
            ]
        );
        yield 'custom values are not used if is_custom is not specified' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 69, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 51, 'custom_values' => $localizedValues],
            ]
        );
        yield 'updating existing custom values' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51, 'is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => '',
            2 => null,
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 51],
            ]
        );
        yield 'if custom values only contains empty values it is ignored' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        yield 'if custom values only contains empty values it is ignored even when is_custom is true' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51, 'is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => 'plop',
            2 => '',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'custom_values' => $localizedValues],
            ]
        );
        yield 'one non empty custom value is enough for creation' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => 'plop',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'custom_values' => $localizedValues],
            ]
        );
        yield 'only one language value is enough for creation' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => 'plop',
            2 => '',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 51, 'custom_values' => $localizedValues],
            ]
        );
        yield 'one custom value is enough for update' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51, 'is_custom' => 1, 'custom_value' => $localizedValues],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];

        $localizedValues = [
            1 => 'french',
            2 => 'english',
        ];
        $newLocalizedValues = [
            1 => 'new french',
            2 => 'new english',
        ];
        $command = new SetProductFeatureValuesCommand(
            $this->getProductId()->getValue(),
            [
                ['feature_id' => 42, 'feature_value_id' => 51, 'custom_values' => $localizedValues],
                ['feature_id' => 42, 'feature_value_id' => 69],
                ['feature_id' => 42, 'custom_values' => $newLocalizedValues],
                ['feature_id' => 13, 'feature_value_id' => 21],
            ]
        );
        yield 'rich command with multiple different feature values' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                                'feature_values' => [
                                    ['feature_value_id' => 51, 'is_custom' => 1, 'custom_value' => $localizedValues],
                                    ['feature_value_id' => 69],
                                    ['is_custom' => 1, 'custom_value' => $newLocalizedValues],
                                ],
                            ],
                            [
                                'feature_id' => 13,
                                'feature_values' => [
                                    ['feature_value_id' => 21],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [$command],
        ];
    }

    /**
     * @param array $formData
     * @param string $exceptionClass
     */
    #[DataProvider('getInvalidCommands')]
    public function testInvalidBuildCommand(array $formData, string $exceptionClass): void
    {
        $this->expectException($exceptionClass);
        $builder = new FeatureValuesCommandsBuilder();
        $builder->buildCommands($this->getProductId(), $formData, $this->getSingleShopConstraint());
    }

    public static function getInvalidCommands(): Generator
    {
        yield 'feature collection without empty values' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                            ],
                            'feature_values' => [
                                [],
                            ],
                        ],
                    ],
                ],
            ],
            InvalidProductFeatureValuesFormatException::class,
        ];

        yield 'feature collection without values' => [
            [
                'details' => [
                    'features' => [
                        'feature_collection' => [
                            [
                                'feature_id' => 42,
                            ],
                        ],
                    ],
                ],
            ],
            InvalidProductFeatureValuesFormatException::class,
        ];
    }
}
