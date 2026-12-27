<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Security\Attribute;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class AdminSecurityTest extends TestCase
{
    public function testConstructorWithAnnotationStyle(): void
    {
        $adminSecurity = new AdminSecurity(
            [
                'value' => 'testValue',
                'message' => 'testMessage',
                'domain' => 'testDomain',
                'url' => 'testUrl',
                'redirectQueryParamsToKeep' => ['testRedirectQueryParamsToKeep'],
                'statusCode' => 1,
                'exceptionCode' => 2,
                'redirectRoute' => 'testRedirectRoute',
            ]
        );

        self::assertEquals('testValue', $adminSecurity->getAttribute());
        self::assertSame('testMessage', $adminSecurity->getMessage());
        self::assertSame('testDomain', $adminSecurity->getDomain());
        self::assertSame('testUrl', $adminSecurity->getUrl());
        self::assertEquals(['testRedirectQueryParamsToKeep'], $adminSecurity->getRedirectQueryParamsToKeep());
        self::assertSame(1, $adminSecurity->getStatusCode());
        self::assertSame(2, $adminSecurity->getExceptionCode());
        self::assertSame('testRedirectRoute', $adminSecurity->getRedirectRoute());
    }

    public function testConstructorWithAttributeStyle(): void
    {
        $adminSecurity = new AdminSecurity(
            'testValue',
            message: 'testMessage',
            domain: 'testDomain',
            url: 'testUrl',
            redirectQueryParamsToKeep: ['testRedirectQueryParamsToKeep'],
            statusCode: 1,
            exceptionCode: 2,
            redirectRoute: 'testRedirectRoute',
        );

        self::assertEquals('testValue', $adminSecurity->getAttribute());
        self::assertSame('testMessage', $adminSecurity->getMessage());
        self::assertSame('testDomain', $adminSecurity->getDomain());
        self::assertSame('testUrl', $adminSecurity->getUrl());
        self::assertEquals(['testRedirectQueryParamsToKeep'], $adminSecurity->getRedirectQueryParamsToKeep());
        self::assertSame(1, $adminSecurity->getStatusCode());
        self::assertSame(2, $adminSecurity->getExceptionCode());
        self::assertSame('testRedirectRoute', $adminSecurity->getRedirectRoute());
    }

    public function testInvalidData(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unknown key "fake" for annotation "@PrestaShopBundle\Security\Attribute\AdminSecurity"');

        new AdminSecurity(
            [
                'value' => 'testValue',
                'message' => 'testMessage',
                'domain' => 'testDomain',
                'url' => 'testUrl',
                'redirectQueryParamsToKeep' => ['testRedirectQueryParamsToKeep'],
                'statusCode' => 1,
                'exceptionCode' => 2,
                'redirectRoute' => 'testRedirectRoute',
                'fake' => 'testFake',
            ]
        );
    }
}
