<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Product\Options;

use Generator;
use Language;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Category\Repository\CategoryPreviewRepository;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\Product\Repository\ProductPreviewRepository;
use PrestaShop\PrestaShop\Adapter\SEO\RedirectTargetProvider;
use PrestaShop\PrestaShop\Core\Domain\Category\QueryResult\CategoryPreview;
use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\CategoryId;
use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;
use PrestaShop\PrestaShop\Core\Domain\Product\QueryResult\ProductPreview;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\RedirectType;
use PrestaShop\PrestaShop\Core\Domain\QueryResult\RedirectTargetInformation;

class RedirectTargetProviderTest extends TestCase
{
    private const CATEGORY_TARGET_ID = 42;
    private const PRODUCT_TARGET_ID = 51;
    private const LANGUAGE_ID = 69;

    /**
     * @param array|null $mockOptions
     * @param string $redirectType
     * @param int $redirectTargetId
     * @param RedirectTargetInformation|null $expectedTarget
     */
    #[DataProvider('getRedirectTargetData')]
    public function testGetRedirectTarget(?array $mockOptions, string $redirectType, int $redirectTargetId, ?RedirectTargetInformation $expectedTarget): void
    {
        $provider = new RedirectTargetProvider(
            $this->getProductPreviewRepositoryMock($mockOptions),
            $this->getCategoryPreviewRepository($mockOptions),
            $this->getLegacyContext($mockOptions)
        );

        $redirectTarget = $provider->getRedirectTarget($redirectType, $redirectTargetId);
        $this->assertEquals($expectedTarget, $redirectTarget);
    }

    public static function getRedirectTargetData(): Generator
    {
        $breadcrumb = 'Category > Path';
        $categoryImage = 'path/to/c/1.jpg';
        $redirectTarget = new RedirectTargetInformation(
            self::CATEGORY_TARGET_ID,
            RedirectTargetInformation::CATEGORY_TYPE,
            $breadcrumb,
            $categoryImage
        );

        yield [
            [
                'language_id' => self::LANGUAGE_ID,
                'category_id' => self::CATEGORY_TARGET_ID,
                'breadcrumb' => $breadcrumb,
                'category_image' => $categoryImage,
            ],
            RedirectType::TYPE_CATEGORY_PERMANENT,
            self::CATEGORY_TARGET_ID,
            $redirectTarget,
        ];

        yield [
            [
                'language_id' => self::LANGUAGE_ID,
                'category_id' => self::CATEGORY_TARGET_ID,
                'breadcrumb' => $breadcrumb,
                'category_image' => $categoryImage,
            ],
            RedirectType::TYPE_CATEGORY_TEMPORARY,
            self::CATEGORY_TARGET_ID,
            $redirectTarget,
        ];

        $productName = 'Product 1';
        $productImage = '/path/p/45.jpg';
        $redirectTarget = new RedirectTargetInformation(
            self::PRODUCT_TARGET_ID,
            RedirectTargetInformation::PRODUCT_TYPE,
            $productName,
            $productImage
        );

        yield [
            [
                'language_id' => self::LANGUAGE_ID,
                'product_id' => self::PRODUCT_TARGET_ID,
                'product_name' => $productName,
                'product_image' => $productImage,
            ],
            RedirectType::TYPE_PRODUCT_PERMANENT,
            self::PRODUCT_TARGET_ID,
            $redirectTarget,
        ];

        yield [
            [
                'language_id' => self::LANGUAGE_ID,
                'product_id' => self::PRODUCT_TARGET_ID,
                'product_name' => $productName,
                'product_image' => $productImage,
            ],
            RedirectType::TYPE_PRODUCT_TEMPORARY,
            self::PRODUCT_TARGET_ID,
            $redirectTarget,
        ];

        yield [
            [],
            RedirectType::TYPE_CATEGORY_TEMPORARY,
            0,
            null,
        ];

        yield [
            [],
            RedirectType::TYPE_CATEGORY_PERMANENT,
            0,
            null,
        ];

        yield [
            [],
            RedirectType::TYPE_NOT_FOUND,
            0,
            null,
        ];
    }

    private function getLegacyContext(?array $mockOptions = null): LegacyContext
    {
        $legacyContext = $this
            ->getMockBuilder(LegacyContext::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;

        $languageId = $mockOptions['language_id'] ?? null;
        if ($languageId) {
            $language = $this
                ->getMockBuilder(Language::class)
                ->disableOriginalConstructor()
                ->getMock()
            ;
            $language->id = $languageId;

            $legacyContext
                ->expects($this->once())
                ->method('getLanguage')
                ->willReturn($language)
            ;
        } else {
            $legacyContext
                ->expects($this->never())
                ->method('getLanguage')
            ;
        }

        return $legacyContext;
    }

    private function getCategoryPreviewRepository(?array $mockOptions = null): CategoryPreviewRepository
    {
        $categoryPreviewRepository = $this
            ->getMockBuilder(CategoryPreviewRepository::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;

        $languageId = $mockOptions['language_id'] ?? null;
        $categoryId = $mockOptions['category_id'] ?? null;
        $breadcrumb = $mockOptions['breadcrumb'] ?? '';
        $categoryImage = $mockOptions['category_image'] ?? null;
        if ($languageId && $categoryId) {
            $categoryPreviewRepository
                ->expects($this->once())
                ->method('getPreview')
                ->with(
                    $this->callback(function ($categoryParam) use ($categoryId): bool {
                        $this->assertInstanceOf(CategoryId::class, $categoryParam);
                        $this->assertEquals($categoryId, $categoryParam->getValue());

                        return true;
                    }),
                    $this->callback(function ($languageParam) use ($languageId): bool {
                        $this->assertInstanceOf(LanguageId::class, $languageParam);
                        $this->assertEquals($languageId, $languageParam->getValue());

                        return true;
                    })
                )
                ->willReturn(new CategoryPreview(
                    $categoryId,
                    $breadcrumb,
                    $breadcrumb,
                    $categoryImage
                ))
            ;
        } else {
            $categoryPreviewRepository
                ->expects($this->never())
                ->method('getPreview')
            ;
        }

        return $categoryPreviewRepository;
    }

    private function getProductPreviewRepositoryMock(?array $mockOptions = null): ProductPreviewRepository
    {
        $productPreviewRepository = $this
            ->getMockBuilder(ProductPreviewRepository::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;

        $productId = $mockOptions['product_id'] ?? null;
        $languageId = $mockOptions['language_id'] ?? null;
        $productName = $mockOptions['product_name'] ?? null;
        $productImage = $mockOptions['product_image'] ?? null;
        if ($productId) {
            $productPreviewRepository
                ->expects($this->once())
                ->method('getPreview')
                ->with(
                    $this->callback(function ($productIdVO) use ($productId): bool {
                        $this->assertInstanceOf(ProductId::class, $productIdVO);
                        $this->assertEquals($productId, $productIdVO->getValue());

                        return true;
                    }),
                    $this->callback(function ($languageIdVO) use ($languageId): bool {
                        $this->assertInstanceOf(LanguageId::class, $languageIdVO);
                        $this->assertEquals($languageId, $languageIdVO->getValue());

                        return true;
                    })
                )
                ->willReturn(new ProductPreview(
                    $productId,
                    $productName,
                    $productImage
                ));
        } else {
            $productPreviewRepository
                ->expects($this->never())
                ->method('getPreview')
            ;
        }

        return $productPreviewRepository;
    }
}
