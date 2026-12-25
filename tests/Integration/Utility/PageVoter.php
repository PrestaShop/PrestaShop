<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Utility;

use PrestaShopBundle\Security\Voter\PageVoter as BaseVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * Grants every back office page by default, so integration tests do not depend on the permissions of the test
 * employee. A test about permissions switches the real check on with checkProfilePermissions(true) and back off
 * in its tearDown.
 */
class PageVoter extends BaseVoter
{
    private static bool $checkProfilePermissions = false;

    public static function checkProfilePermissions(bool $checkProfilePermissions): void
    {
        self::$checkProfilePermissions = $checkProfilePermissions;
    }

    /**
     * @param string $attribute
     * @param mixed $subject
     * @param TokenInterface $token
     *
     * @return bool
     */
    protected function voteOnAttribute($attribute, $subject, TokenInterface $token): bool
    {
        if (self::$checkProfilePermissions) {
            return parent::voteOnAttribute($attribute, $subject, $token);
        }

        return true;
    }
}
