<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Security;

/**
 * Only the hash of a password reset token is stored, so reading the stored value
 * (database, webservice, logs) is not enough to use a pending reset link.
 */
final class ResetPasswordTokenManager
{
    public function generateToken(): string
    {
        return bin2hex(random_bytes(20));
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function matches(string $token, ?string $storedHash): bool
    {
        return !empty($storedHash) && hash_equals($storedHash, $this->hash($token));
    }
}
