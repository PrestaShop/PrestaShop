<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject;

final class ProductImageFormatExclusions
{
    public const CONFIGURATION_KEY = 'PS_PRODUCT_IMAGE_FORMAT_EXCLUSIONS';

    /**
     * @param int[] $webp
     * @param int[] $avif
     */
    public function __construct(
        public readonly array $webp = [],
        public readonly array $avif = [],
    ) {
    }

    public static function fromConfiguration(string $value): self
    {
        $data = json_decode($value, true);

        return new self(
            self::getIds($data['webp'] ?? []),
            self::getIds($data['avif'] ?? []),
        );
    }

    public function toConfiguration(): string
    {
        return json_encode(['webp' => $this->webp, 'avif' => $this->avif], JSON_THROW_ON_ERROR);
    }

    public function filter(array $formats, int $imageTypeId): array
    {
        if (in_array($imageTypeId, $this->webp, true)) {
            $formats = array_diff($formats, ['webp']);
        }
        if (in_array($imageTypeId, $this->avif, true)) {
            $formats = array_diff($formats, ['avif']);
        }

        return array_values($formats);
    }

    private static function getIds(mixed $ids): array
    {
        return is_array($ids) ? array_values(array_filter($ids, 'is_int')) : [];
    }
}
