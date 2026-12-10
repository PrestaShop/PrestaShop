<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Search\Exception;

use PrestaShop\PrestaShop\Core\Domain\Exception\DomainException;

/**
 * Thrown when a search setting is invalid.
 */
class SearchSettingsConstraintException extends DomainException
{
    public const INVALID_FUZZY_MAX_WORDS = 1;
    public const INVALID_FUZZY_MAX_DIFFERENCE = 2;
    public const INVALID_MAX_WORD_LENGTH = 3;
    public const INVALID_MIN_WORD_LENGTH = 4;
    public const INVALID_BLACKLISTED_WORDS = 5;
    public const INVALID_WEIGHT = 6;
}
