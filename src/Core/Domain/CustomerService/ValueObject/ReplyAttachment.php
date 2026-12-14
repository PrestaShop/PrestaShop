<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\CustomerService\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\CustomerService\Exception\CustomerServiceException;

/**
 * File sent with the reply email, not stored on the customer message
 */
final class ReplyAttachment
{
    /**
     * @throws CustomerServiceException
     */
    public function __construct(
        private readonly string $pathName,
        private readonly string $originalName,
        private readonly string $mimeType,
    ) {
        if ('' === $pathName || '' === $originalName || '' === $mimeType) {
            throw new CustomerServiceException('Reply attachment needs a file path, a name and a MIME type.', CustomerServiceException::INVALID_REPLY_ATTACHMENT);
        }
    }

    public function getPathName(): string
    {
        return $this->pathName;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }
}
