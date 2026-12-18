<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Controller;

use Configuration;
use Context;
use Link;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\RedirectType;
use Product;
use ProductControllerCore;
use RuntimeException;

class ProductCategoryRedirectTest extends TestCase
{
    /**
     * @dataProvider categoryRedirects
     */
    public function testDisabledProductRedirectsToCategory(string $type, string $default, int $target, int $expected): void
    {
        $product = $this->createMock(Product::class);
        $product->active = false;
        $product->redirect_type = $type;
        $product->id_type_redirected = $target;
        $product->id_category_default = 17;

        // Stop before the controller sends the Location header and exits.
        $link = $this->createMock(Link::class);
        $link->expects(self::once())->method('getCategoryLink')
            ->with($expected)
            ->willThrowException(new RuntimeException('Category link reached'));

        $controller = new class($product, $link) extends ProductControllerCore {
            public function __construct(Product $product, Link $link)
            {
                $this->product = $product;
                $this->context = new Context();
                $this->context->link = $link;
            }

            public function isPreview(): bool
            {
                return false;
            }
        };

        $previous = Configuration::get('PS_PRODUCT_REDIRECTION_DEFAULT');
        Configuration::set('PS_PRODUCT_REDIRECTION_DEFAULT', $default);
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Category link reached');
            $controller->checkPermissionsToViewProduct();
        } finally {
            Configuration::set('PS_PRODUCT_REDIRECTION_DEFAULT', $previous);
        }
    }

    public static function categoryRedirects(): iterable
    {
        yield 'inherit permanent' => [RedirectType::TYPE_DEFAULT, RedirectType::TYPE_CATEGORY_PERMANENT, 0, 17];
        yield 'inherit temporary' => ['', RedirectType::TYPE_CATEGORY_TEMPORARY, 0, 17];
        yield 'explicit target' => [RedirectType::TYPE_CATEGORY_PERMANENT, RedirectType::TYPE_NOT_FOUND, 23, 23];
    }
}
