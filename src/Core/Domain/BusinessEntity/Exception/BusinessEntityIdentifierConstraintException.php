<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception;

final class BusinessEntityIdentifierConstraintException extends BusinessEntityException
{
    public const DUPLICATE_IDENTIFIER_TYPE = 1;
    public const EMPTY_VALUE = 2;
    public const INVALID_ID = 3;
    public const MISSING_IDENTIFIER = 4;
    public const TOO_LONG_VALUE = 5;
}
