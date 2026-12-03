<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Security;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Security\ResetPasswordTokenManager;

class ResetPasswordTokenManagerTest extends TestCase
{
    public function testGeneratedTokensAreRandom(): void
    {
        $manager = new ResetPasswordTokenManager();
        $token = $manager->generateToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $token);
        $this->assertNotSame($token, $manager->generateToken());
    }

    public function testHashIsTheSha256OfTheToken(): void
    {
        $this->assertSame(hash('sha256', 'a-token'), (new ResetPasswordTokenManager())->hash('a-token'));
    }

    public function testATokenMatchesItsHashOnly(): void
    {
        $manager = new ResetPasswordTokenManager();
        $token = $manager->generateToken();
        $hash = $manager->hash($token);

        $this->assertTrue($manager->matches($token, $hash));
        $this->assertFalse($manager->matches($manager->generateToken(), $hash));
        $this->assertFalse($manager->matches(strtoupper($token), $hash));
    }

    public function testTheStoredHashIsNotAValidToken(): void
    {
        $manager = new ResetPasswordTokenManager();
        $hash = $manager->hash($manager->generateToken());

        $this->assertFalse($manager->matches($hash, $hash));
    }

    public function testNothingMatchesWithoutAStoredHash(): void
    {
        $manager = new ResetPasswordTokenManager();

        $this->assertFalse($manager->matches('', null));
        $this->assertFalse($manager->matches('', ''));
        $this->assertFalse($manager->matches($manager->generateToken(), null));
    }

    public function testATokenStoredInPlainTextBeforeHashingIsRefused(): void
    {
        $manager = new ResetPasswordTokenManager();
        $legacyStoredToken = $manager->generateToken();

        $this->assertFalse($manager->matches($legacyStoredToken, $legacyStoredToken));
    }
}
