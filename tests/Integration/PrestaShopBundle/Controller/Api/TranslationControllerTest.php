<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Api;

use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShopBundle\Entity\Translation;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Utility\LoginTrait;

class TranslationControllerTest extends ApiTestCase
{
    use LoginTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginUser(self::$client);
    }

    /**
     * @dataProvider getBadLocales
     *
     * @param array $params
     */
    public function testItShouldReturnBadResponseWhenRequestingInvalidLocales(array $params): void
    {
        $this->assertBadRequest('api_translation_domain_catalog', $params);
    }

    /**
     * @dataProvider getGoodLocales
     *
     * @param array $params
     */
    public function testItShouldReturnOkResponseWhenRequestingValidLocales(array $params): void
    {
        $this->assertOkRequest('api_translation_domain_catalog', $params);
    }

    /**
     * @return array<array<string|int, array<string, string>>>
     */
    public function getBadLocales(): array
    {
        return [
            [
                'syntax error wanted' => ['locale' => 'fr_Fr', 'domain' => 'AdminGlobal'],
            ],
            [
                ['locale' => 'defaultt', 'domain' => 'AdminGlobal'],
            ],
        ];
    }

    /**
     * @return array<array<int, array<string, string>>>
     */
    public function getGoodLocales(): array
    {
        return [
            [
                ['locale' => 'en-US', 'domain' => 'AdminGlobal'],
            ],
            [
                ['locale' => 'en-US', 'domain' => 'AdminNavigationMenu'],
            ],
        ];
    }

    /**
     * @dataProvider getBadDomainsCatalog
     *
     * @param array $params
     */
    public function testItShouldReturnBadResponseWhenRequestingDomainCatalog(array $params): void
    {
        $this->assertBadRequest('api_translation_domains_tree', $params);
    }

    /**
     * @dataProvider getGoodDomainsCatalog
     *
     * @param array $params
     */
    public function testItShouldReturnOkResponseWhenRequestingDomainCatalog(array $params): void
    {
        $this->assertOkRequest('api_translation_domains_tree', $params);
    }

    /**
     * @return array<array<int, array<string, string>>>
     */
    public function getBadDomainsCatalog(): array
    {
        return [
            [
                [
                    'lang' => 'en',
                    'type' => 'modules',
                    'selected' => 'ps_baanner', // syntax error wanted
                ],
            ],
            [
                [
                    'lang' => 'en',
                    'type' => 'frront', // syntax error wanted
                    'selected' => Theme::getDefaultTheme(),
                ],
            ],
        ];
    }

    /**
     * @return array<array<int, array<string, string>>>
     */
    public function getGoodDomainsCatalog(): array
    {
        return [
            [
                [
                    'lang' => 'en',
                    'type' => 'modules',
                    'selected' => 'ps_banner',
                ],
            ],
            [
                [
                    'lang' => 'en',
                    'type' => 'front',
                    'selected' => Theme::getDefaultTheme(),
                ],
            ],
        ];
    }

    public function testItShouldReturnErrorResponseWhenRequestingTranslationsEdition(): void
    {
        $this->assertErrorResponseOnTranslationEdition();
    }

    public function testItShouldReturnErrorResponseWhenRequestingTranslationsEditionWithData(): void
    {
        $this->assertErrorResponseOnTranslationEditionWithData();
    }

    /**
     * @dataProvider getGoodEditTranslations
     */
    public function testItShouldReturnValidResponseWhenRequestingTranslationsEdition(array $params): void
    {
        $this->assertOkResponseOnTranslationEdition($params);
    }

    /**
     * @return array<array<int, array<string, string>>>
     */
    public function getGoodEditTranslations(): array
    {
        return [
            [
                [
                    'locale' => 'en-US',
                    'domain' => 'AdminActions',
                    'default' => 'First message',
                    'edited' => 'First translation',
                    'theme' => Theme::getDefaultTheme(),
                ],
            ],
            [
                [
                    'locale' => 'en-US',
                    'domain' => 'AdminActions',
                    'default' => 'Second message',
                    'edited' => 'Second translation',
                ],
            ],
        ];
    }

    public function testItShouldReturnErrorResponseWhenRequestingTranslationsReset(): void
    {
        $this->assertErrorResponseOnTranslationReset();
    }

    public function testItShouldReturnErrorResponseWhenRequestingTranslationsResetWithData(): void
    {
        $this->assertErrorResponseOnTranslationResetWithData();
    }

    /**
     * @dataProvider getGoodResetTranslations
     */
    public function testItShouldReturnValidResponseWhenRequestingTranslationsReset(array $params): void
    {
        $this->assertOkResponseOnTranslationReset($params);
    }

    public function getGoodResetTranslations(): array
    {
        return [
            [
                [
                    'locale' => 'en-US',
                    'domain' => 'AdminActions',
                    'default' => 'First message',
                    'theme' => Theme::getDefaultTheme(),
                ],
            ],
            [
                [
                    'locale' => 'en-US',
                    'domain' => 'AdminActions',
                    'default' => 'Second message',
                ],
            ],
        ];
    }

    /**
     * The fixture is added to a native theme only for this test and removed even on failure.
     */
    public function testNewMailThemeWordingsCanBeListedSavedAndResetGlobally(): void
    {
        $identifier = bin2hex(random_bytes(6));
        $prefix = 'Mail theme API ' . $identifier;
        $bodyWording = $prefix . ' body';
        $customWording = $prefix . ' custom';
        $filename = _PS_ROOT_DIR_ . '/mails/themes/modern/core/translation_test_' . $identifier . '.html.twig';
        $filesystem = new Filesystem();
        $filesystem->dumpFile($filename, sprintf(
            "{{ '%s'|trans({}, 'Emails.Body', locale)|raw_purified }}\n{{ '%s'|trans({}, 'Emails.Body.Custom', locale) }}\n",
            $bodyWording,
            $customWording
        ));

        try {
            self::$client->request('GET', $this->router->generate('api_translation_domains_tree', [
                'lang' => 'en', 'type' => 'mails_body', 'search' => [$prefix],
            ]));
            $tree = $this->assertResponseBodyValidJson(200);
            self::assertSame(2, $tree['data']['tree']['total_translations']);
            self::assertNull($this->getMailThemeMessage('EmailsBody', $bodyWording)['user']);
            self::assertNull($this->getMailThemeMessage('EmailsBodyCustom', $customWording)['user']);

            foreach (['EmailsBody' => $bodyWording, 'EmailsBodyCustom' => $customWording] as $domain => $wording) {
                $translation = [
                    'locale' => 'en-US', 'domain' => $domain, 'default' => $wording,
                    'edited' => 'Translated ' . $wording,
                ];
                self::$client->request('POST', $this->router->generate('api_translation_value_edit'), [], [], [], json_encode([
                    'translations' => [$translation],
                ], JSON_THROW_ON_ERROR));
                $saved = $this->assertResponseBodyValidJson(200);
                self::assertTrue($saved[$wording]);

                // Subsequent requests reboot the kernel, so this also checks database persistence.
                self::assertSame($translation['edited'], $this->getMailThemeMessage($domain, $wording)['user']);
                $records = self::$client->getContainer()->get('doctrine')->getManager()
                    ->getRepository(Translation::class)->findBy(['key' => $wording, 'domain' => $domain]);
                self::assertCount(1, $records);
                self::assertNull($records[0]->getTheme());

                self::$client->request('POST', $this->router->generate('api_translation_value_reset'), [], [], [], json_encode([
                    'translations' => [$translation],
                ], JSON_THROW_ON_ERROR));
                $reset = $this->assertResponseBodyValidJson(200);
                self::assertTrue($reset[$wording]);
                self::assertNull($this->getMailThemeMessage($domain, $wording)['user']);
            }
        } finally {
            $filesystem->remove($filename);
            $entityManager = self::$client->getContainer()->get('doctrine')->getManager();
            foreach ([$bodyWording, $customWording] as $wording) {
                foreach ($entityManager->getRepository(Translation::class)->findBy(['key' => $wording]) as $record) {
                    $entityManager->remove($record);
                }
            }
            $entityManager->flush();
        }
    }

    /**
     * @return array{default: string, project: ?string, user: ?string, tree_domain: list<string>}
     */
    private function getMailThemeMessage(string $domain, string $wording): array
    {
        self::$client->request('GET', $this->router->generate('api_translation_domain_catalog', [
            'locale' => 'en-US', 'domain' => $domain, 'search' => [$wording],
        ]));
        $response = $this->assertResponseBodyValidJson(200);
        $catalogue = $response['data'];
        self::assertNull($catalogue['info']['theme']);
        self::assertCount(1, $catalogue['data']);
        $message = array_values($catalogue['data'])[0];
        self::assertSame($wording, $message['default']);

        return $message;
    }

    private function assertErrorResponseOnTranslationEdition(): void
    {
        $editTranslationRoute = $this->router->generate(
            'api_translation_value_edit',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        self::$client->request('POST', $editTranslationRoute);
        $this->assertResponseBodyValidJson(400);
    }

    private function assertErrorResponseOnTranslationEditionWithData(): void
    {
        self::$client->disableReboot();

        $editTranslationRoute = $this->router->generate(
            'api_translation_value_edit',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        self::$client->request('POST', $editTranslationRoute, [], [], [], '{}');
        $this->assertResponseBodyValidJson(400);

        $fails = [
            [
                'locale' => 'en-US',
                'domain' => 'AdminActions',
                'defaultfoo' => 'foo',
                'edited' => 'boo',
                'theme' => Theme::getDefaultTheme(),
            ],
            [
                'default' => 'AdminActions',
                'edited' => 'boo',
                'theme' => Theme::getDefaultTheme(),
            ],
            [
                'locale' => 'en-US',
            ],
            [
                'locale' => 'en-BOUH',
                'domain' => 'AdminActions',
                'default' => 'First message',
                'edited' => 'First translation',
                'theme' => Theme::getDefaultTheme(),
            ],
        ];

        foreach ($fails as $fail) {
            $post = json_encode(['translations' => [$fail]]);
            self::$client->request('POST', $editTranslationRoute, [], [], [], $post);
            $this->assertResponseBodyValidJson(400);
        }
    }

    private function assertErrorResponseOnTranslationReset(): void
    {
        $resetTranslationRoute = $this->router->generate(
            'api_translation_value_reset',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        self::$client->request('POST', $resetTranslationRoute);
        $this->assertResponseBodyValidJson(400);
    }

    private function assertErrorResponseOnTranslationResetWithData(): void
    {
        self::$client->disableReboot();

        $resetTranslationRoute = $this->router->generate(
            'api_translation_value_reset',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        self::$client->request('POST', $resetTranslationRoute, [], [], [], '{}');
        $this->assertResponseBodyValidJson(400);

        $fails = [
            [
                'locale' => 'en-US',
                'domain' => 'AdminActions',
                'defaultfoo' => 'foo',
            ],
            [
                'default' => 'foo',
                'theme' => Theme::getDefaultTheme(),
            ],
            [
                'locale' => 'en-US',
            ],
            [
                'locale' => 'en-BOUH',
                'domain' => 'AdminActions',
                'default' => 'First message',
                'edited' => 'First translation',
                'theme' => Theme::getDefaultTheme(),
            ],
        ];

        foreach ($fails as $fail) {
            $post = json_encode(['translations' => [$fail]]);
            self::$client->request('POST', $resetTranslationRoute, [], [], [], $post);
            $this->assertResponseBodyValidJson(400);
        }
    }

    private function assertOkResponseOnTranslationEdition(array $params): void
    {
        $editTranslationRoute = $this->router->generate(
            'api_translation_value_edit',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        $post = json_encode(['translations' => [$params]]);
        self::$client->request('POST', $editTranslationRoute, [], [], [], $post);
        $this->assertResponseBodyValidJson(200);
    }

    private function assertOkResponseOnTranslationReset(array $params): void
    {
        $resetTranslationRoute = $this->router->generate(
            'api_translation_value_reset',
            ['locale' => 'en-US', 'domain' => 'AdminActions']
        );

        $post = json_encode(['translations' => [$params]]);
        self::$client->request('POST', $resetTranslationRoute, [], [], [], $post);
        $this->assertResponseBodyValidJson(200);
    }
}
