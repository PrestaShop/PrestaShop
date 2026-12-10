<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\Configuration;

use Exception;
use PrestaShop\PrestaShop\Core\Configuration\AbstractMultistoreConfiguration;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class IndexationConfiguration extends AbstractMultistoreConfiguration
{
    /**
     * @var array<int, string>
     */
    private const CONFIGURATION_FIELDS = [
        'indexing',
    ];

    /**
     * @var array<string, string> Maps the form fields to their configuration keys, shared with the search settings handlers
     */
    public const FIELD_TO_KEY = [
        'indexing' => 'PS_SEARCH_INDEXATION',
    ];

    /**
     * @return array<string, mixed>
     */
    public function getConfiguration(): array
    {
        $shopConstraint = $this->getShopConstraint();

        return [
            'indexing' => (bool) $this->configuration->get(self::FIELD_TO_KEY['indexing'], false, $shopConstraint),
        ];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    public function updateConfiguration(array $config): array
    {
        if ($this->validateConfiguration($config)) {
            $shopConstraint = $this->getShopConstraint();

            $this->updateConfigurationValue(self::FIELD_TO_KEY['indexing'], 'indexing', $config, $shopConstraint);
        }

        return [];
    }

    protected function buildResolver(): OptionsResolver
    {
        return (new OptionsResolver())
            ->setDefined(self::CONFIGURATION_FIELDS)
            ->setAllowedTypes('indexing', 'bool');
    }
}
