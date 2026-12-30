<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Product\Search;

/**
 * Numbers of products per page a listing accepts, as configured by the merchant.
 */
final class AllowedProductsPerPage
{
    public const DEFAULT_LIST = '12,24,48,96';
    public const NO_LIMIT = 0;

    /**
     * @param int[] $values
     */
    private function __construct(
        private readonly array $values,
        private readonly bool $unlimited,
    ) {
    }

    public static function isValidList(string $list): bool
    {
        foreach (self::splitList($list) as $item) {
            if (!ctype_digit($item)) {
                return false;
            }
        }

        return true;
    }

    public static function listContains(string $list, int $productsPerPage): bool
    {
        foreach (self::splitList($list) as $item) {
            if (ctype_digit($item) && (int) $item === $productsPerPage) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $requestedCount raw request value, falls back to the default when it is not a positive integer
     */
    public static function clampAccordingToLimits(
        mixed $requestedCount,
        int $defaultCount,
        string $allowedList,
    ): int {
        $limits = self::fromList($allowedList, $defaultCount);
        $requestedCount = is_scalar($requestedCount) ? (string) $requestedCount : '';

        if ($limits->isUnlimited() && (string) self::NO_LIMIT === $requestedCount) {
            return PHP_INT_MAX;
        }

        $count = (int) $requestedCount;
        if ($count <= 0) {
            $count = $defaultCount;
        }

        return $limits->limit($count);
    }

    public static function isUnlimitedCount(int $count): bool
    {
        return PHP_INT_MAX === $count;
    }

    /**
     * The default number of products per page is always allowed, so both settings cannot contradict each other.
     */
    public static function fromList(string $list, int $defaultProductsPerPage): self
    {
        $values = [$defaultProductsPerPage];
        $unlimited = false;
        foreach (self::splitList($list) as $item) {
            if (!ctype_digit($item)) {
                continue;
            }
            if (self::NO_LIMIT === (int) $item) {
                $unlimited = true;
            } else {
                $values[] = (int) $item;
            }
        }
        $values = array_values(array_unique($values));
        sort($values);

        return new self($values, $unlimited);
    }

    /**
     * @return int[] sorted ascending
     */
    public function getValues(): array
    {
        return $this->values;
    }

    /**
     * @return int[] the allowed values, followed by 0 when customers may display all products
     */
    public function getChoices(): array
    {
        return $this->unlimited ? [...$this->values, self::NO_LIMIT] : $this->values;
    }

    public function isUnlimited(): bool
    {
        return $this->unlimited;
    }

    /**
     * Smaller pages stay accepted: only requests above the highest allowed value are brought back to it.
     */
    public function limit(int $productsPerPage): int
    {
        if ($this->unlimited) {
            return $productsPerPage;
        }

        return min($productsPerPage, max($this->values));
    }

    /**
     * @return string[]
     */
    private static function splitList(string $list): array
    {
        return array_map('trim', explode(',', $list));
    }
}
