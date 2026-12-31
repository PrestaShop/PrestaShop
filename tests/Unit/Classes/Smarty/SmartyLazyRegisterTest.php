<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Smarty;

use PHPUnit\Framework\TestCase;
use Smarty;
use SmartyLazyRegister;

class SmartyLazyRegisterTest extends TestCase
{
    public function testItReturnsTheSameRegistryForTheSameSmarty(): void
    {
        $smarty = new Smarty();
        $registry = SmartyLazyRegister::getInstance($smarty);
        $registry->register(['Tools', 'displayPriceSmarty']);

        self::assertSame($registry, SmartyLazyRegister::getInstance($smarty));
        self::assertTrue(SmartyLazyRegister::getInstance($smarty)->isRegistered(['Tools', 'displayPriceSmarty']));
    }

    /**
     * PDF clones Smarty for each document, and PHP gives the object id of a destroyed clone to a new one.
     */
    public function testItDoesNotGiveTheRegistryOfADestroyedSmartyToANewOne(): void
    {
        $smarty = new Smarty();

        $firstClone = clone $smarty;
        $firstCloneId = spl_object_id($firstClone);
        SmartyLazyRegister::getInstance($firstClone)->register(['Tools', 'displayPriceSmarty']);
        unset($firstClone);

        $secondClone = clone $smarty;
        self::assertSame($firstCloneId, spl_object_id($secondClone), 'PHP is expected to reuse the object id.');
        self::assertFalse(SmartyLazyRegister::getInstance($secondClone)->isRegistered(['Tools', 'displayPriceSmarty']));
    }
}
