<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Webservice;

use Customer;
use Employee;
use PHPUnit\Framework\TestCase;
use WebserviceRequest;

/**
 * PASSWORD_BCRYPT ignores what comes after the first 72 bytes of a password, so the webservice refuses
 * a longer password instead of hashing its beginning only.
 */
class WebservicePasswordLengthTest extends TestCase
{
    protected function setUp(): void
    {
        // getInstance() instantiates WebserviceRequest::$ws_current_classname, which is only set while
        // a real webservice request is being processed; initialise it for the test.
        if (empty(WebserviceRequest::$ws_current_classname)) {
            WebserviceRequest::$ws_current_classname = WebserviceRequest::class;
        }
        WebserviceRequest::getInstance()->errors = [];
    }

    protected function tearDown(): void
    {
        WebserviceRequest::getInstance()->errors = [];
    }

    /**
     * @dataProvider getObjects
     */
    public function testPasswordAbove72BytesIsRefused(string $className, int $errorCode): void
    {
        /** @var Customer|Employee $object */
        $object = new $className();

        // 37 characters in 74 bytes
        $this->assertFalse($object->setWsPasswd(str_repeat('é', 37)));

        $this->assertEmpty($object->passwd);
        $this->assertSame([[$errorCode, 'passwd is too long. Maximum length: 72']], WebserviceRequest::getInstance()->errors);
    }

    /**
     * @dataProvider getObjects
     */
    public function testPasswordOf72BytesIsHashed(string $className): void
    {
        /** @var Customer|Employee $object */
        $object = new $className();

        // 36 characters in 72 bytes
        $this->assertTrue($object->setWsPasswd(str_repeat('é', 36)));

        $this->assertTrue(password_verify(str_repeat('é', 36), $object->passwd));
        $this->assertSame([], WebserviceRequest::getInstance()->errors);
    }

    /**
     * A caller outside of a webservice request, like Install::configureShop() for the first employee, has no
     * request to report the error to: the setter only returns false.
     *
     * @dataProvider getObjects
     */
    public function testPasswordAbove72BytesIsRefusedOutsideOfAWebserviceRequest(string $className): void
    {
        $wsClassName = WebserviceRequest::$ws_current_classname;
        WebserviceRequest::resetStaticCache();
        WebserviceRequest::$ws_current_classname = '';

        try {
            /** @var Customer|Employee $object */
            $object = new $className();

            // 37 characters in 74 bytes
            $this->assertFalse($object->setWsPasswd(str_repeat('é', 37)));

            $this->assertEmpty($object->passwd);
        } finally {
            WebserviceRequest::$ws_current_classname = $wsClassName;
        }
    }

    public static function getObjects(): iterable
    {
        yield 'customer' => [Customer::class, 142];
        yield 'employee' => [Employee::class, 143];
    }
}
