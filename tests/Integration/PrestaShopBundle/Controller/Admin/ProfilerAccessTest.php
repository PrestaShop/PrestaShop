<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tests\Integration\Utility\ContextMockerTrait;
use Tests\Integration\Utility\LoginTrait;

class ProfilerAccessTest extends WebTestCase
{
    use ContextMockerTrait;
    use LoginTrait;

    #[DataProvider('getProfilerUrls')]
    public function testProfilerRequiresLoggedInEmployee(string $url): void
    {
        self::mockContext();
        $client = self::createClient();

        $client->request('GET', $url);
        $this->assertResponseRedirects('/login');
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

    public function testProfilerIsReachableByLoggedInEmployee(): void
    {
        self::mockContext();
        $client = self::createClient();
        $this->loginUser($client);

        $client->request('GET', '/_profiler/open?file=composer.json');
        $this->assertResponseIsSuccessful();
    }
}
