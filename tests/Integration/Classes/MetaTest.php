<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Context;
use Meta;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Meta\MetaDataProvider;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\DefaultMetaPageNameChoiceProvider;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Tests\Resources\DatabaseDump;
use Tools;

final class MetaTest extends TestCase
{
    private const PAGE_WORDING = '(%page%)';

    private const PAGE_WORDING_DOMAIN = 'ShopThemeCatalog';

    protected function setUp(): void
    {
        DatabaseDump::restoreTables(['meta', 'meta_lang']);
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(['meta', 'meta_lang']);
    }

    /**
     * @dataProvider listingPageProvider
     */
    public function testConfiguredPageIsExcludedUntilItsRecordIsDeleted(string $page, string $legacyPage): void
    {
        $provider = new MetaDataProvider();
        $id = (int) $provider->getIdByPage($page);
        self::assertGreaterThan(0, $id);
        self::assertContains($page, Meta::getPages(false));
        self::assertNotContains($page, $provider->getAvailablePages());
        self::assertSame($page, $this->getEditChoices($id)[$page]);

        self::assertTrue((new Meta($id))->delete());
        self::assertContains($page, $provider->getAvailablePages());
        self::assertNotContains($legacyPage, $provider->getAvailablePages());
    }

    /**
     * @dataProvider listingPageProvider
     */
    public function testLegacyPageNameRemainsEditable(string $page, string $legacyPage): void
    {
        $provider = new MetaDataProvider();
        $id = (int) $provider->getIdByPage($page);
        self::assertGreaterThan(0, $id);
        $meta = new Meta($id);
        $meta->page = $legacyPage;
        self::assertTrue($meta->update());

        self::assertSame($legacyPage, $this->getEditChoices($id)[$legacyPage]);
        self::assertNotContains($legacyPage, $provider->getAvailablePages());
        self::assertContains($page, $provider->getAvailablePages());
    }

    public static function listingPageProvider(): iterable
    {
        yield 'promotions' => ['prices-drop', 'pricesdrop'];
        yield 'new products' => ['new-products', 'newproducts'];
        yield 'best sellers' => ['best-sales', 'bestsales'];
    }

    /**
     * @dataProvider pageNumberThatDoesNotSuffixTitleProvider
     */
    public function testTitleIsLeftUntouchedWhenPageIsNotGreaterThanOne(int|string|null $page): void
    {
        $this->withPageParameter($page, function () {
            self::assertSame('Shoes', Meta::paginateTitle('Shoes'));
        });
    }

    public function testPaginatedTitleKeepsTheDefaultParentheses(): void
    {
        $this->withPageParameter(4, function () {
            self::assertSame('Shoes (4)', Meta::paginateTitle('Shoes'));
        });
    }

    public function testPaginatedTitleUsesTheFrontOfficeWording(): void
    {
        $translator = Context::getContext()->getTranslator();
        $catalogue = $translator->getCatalogue();
        $previous = $catalogue->defines(self::PAGE_WORDING, self::PAGE_WORDING_DOMAIN)
            ? $catalogue->get(self::PAGE_WORDING, self::PAGE_WORDING_DOMAIN)
            : self::PAGE_WORDING;
        $catalogue->set(self::PAGE_WORDING, '- page %page%', self::PAGE_WORDING_DOMAIN);

        try {
            $this->withPageParameter(4, function () {
                self::assertSame('Shoes - page 4', Meta::paginateTitle('Shoes'));
            });
        } finally {
            $catalogue->set(self::PAGE_WORDING, $previous, self::PAGE_WORDING_DOMAIN);
        }
    }

    public static function pageNumberThatDoesNotSuffixTitleProvider(): iterable
    {
        yield 'missing' => [null];
        yield 'first page' => [1];
        yield 'zero' => ['0'];
    }

    private function getEditChoices(int $id): array
    {
        $request = new Request();
        $request->attributes->set('metaId', $id);
        $stack = new RequestStack();
        $stack->push($request);

        return (new DefaultMetaPageNameChoiceProvider($stack, new MetaDataProvider()))->getChoices();
    }

    private function withPageParameter(int|string|null $page, callable $callback): void
    {
        $hadPage = array_key_exists('page', $_GET);
        $previousPage = $_GET['page'] ?? null;
        $property = new ReflectionProperty(Tools::class, 'request');
        $previousRequest = $property->getValue();

        if (null === $page) {
            unset($_GET['page']);
        } else {
            $_GET['page'] = (string) $page;
        }
        // Integration runs without kernel.environment=test, so getValue() reads $_GET.
        // When that env is set, the same value has to be on the request instead.
        $query = null === $page ? [] : ['page' => (string) $page];
        new Tools(Request::create('/', 'GET', $query));

        try {
            $callback();
        } finally {
            if ($hadPage) {
                $_GET['page'] = $previousPage;
            } else {
                unset($_GET['page']);
            }
            if ($previousRequest instanceof Request) {
                new Tools($previousRequest);
            } else {
                Tools::resetRequest();
            }
        }
    }
}
