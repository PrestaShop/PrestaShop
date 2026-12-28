<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use AsyncAws\S3\ValueObject\Grant;
use League\Flysystem\AsyncAwsS3\VisibilityConverter;
use League\Flysystem\Visibility;

/**
 * For an S3 bucket with ACLs disabled ("bucket owner enforced", the AWS default since 2023), where a
 * bucket policy decides what is public. The Flysystem adapter sends an ACL with every write, and such a
 * bucket refuses any ACL but "bucket-owner-full-control".
 *
 * Its interface comes with the S3 adapter, shipped by the module providing it, not by the core: this class
 * is only loaded when app/config/storage.yml uses it.
 */
final class BucketOwnerEnforcedVisibilityConverter implements VisibilityConverter
{
    public function visibilityToAcl(string $visibility): string
    {
        return 'bucket-owner-full-control';
    }

    /**
     * @param Grant[] $grants
     */
    public function aclToVisibility(array $grants): string
    {
        return Visibility::PRIVATE;
    }

    public function defaultForDirectories(): string
    {
        return Visibility::PRIVATE;
    }
}
