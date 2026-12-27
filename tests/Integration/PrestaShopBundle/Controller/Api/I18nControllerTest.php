<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Api;

use PHPUnit\Framework\Attributes\DataProvider;

class I18nControllerTest extends ApiTestCase
{
    /**
     * @param array $params
     */
    #[DataProvider('getBadListTranslations')]
    public function testItShouldReturnBadResponseWhenRequestingListOfTranslations(array $params): void
    {
        $this->assertBadRequest('api_i18n_translations_list', $params);
    }

    /**
     * @return array
     */
    public static function getBadListTranslations(): array
    {
        return [
            [
                ['page' => 'internationnal'], // syntax error wanted
            ],
            [
                ['page' => 'stockk'], // syntax error wanted
            ],
        ];
    }

    /**
     * @param array $params
     */
    #[DataProvider('getGoodListTranslations')]
    public function testItShouldReturnOkResponseWhenRequestingListOfTranslations(array $params): void
    {
        $this->assertOkRequest('api_i18n_translations_list', $params);
    }

    /**
     * @return array
     */
    public static function getGoodListTranslations(): array
    {
        return [
            [
                ['page' => 'international'],
            ],
            [
                ['page' => 'stock'],
            ],
        ];
    }
}
