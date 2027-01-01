<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\ApiPlatform;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Integration\ApiPlatform\EndPoint\ApiTestCase;

class ProfilerAccessTest extends ApiTestCase
{
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 1);
    }

    #[DataProvider('getProfilerUrls')]
    public function testProfilerIsForbiddenWhenDebugIsSecured(string $url): void
    {
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 1);

        static::createClient()->request('GET', $url);
        self::assertResponseStatusCodeSame(403);

        static::createClient([], ['headers' => ['X_FORWARDED_PROTO' => 'HTTPS']])->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    public static function getProfilerUrls(): iterable
    {
        yield ['/_profiler/latest'];
        yield ['/_profiler/open?file=composer.json'];
        yield ['/_profiler/open?file=app/config/parameters.php'];
        yield ['/_profiler/phpinfo'];
        yield ['/_profiler/empty/search/results?url=access_token'];
        yield ['/_wdt/latest'];
    }

    public function testProfilerIsReachableWhenDebugIsNotSecured(): void
    {
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);

        static::createClient([], ['headers' => ['accept' => 'text/html']])->request('GET', '/_profiler/open?file=composer.json');
        self::assertResponseStatusCodeSame(200);
    }
}
