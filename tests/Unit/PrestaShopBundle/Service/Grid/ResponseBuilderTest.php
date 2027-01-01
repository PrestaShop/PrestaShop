<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Service\Grid;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactoryInterface;
use PrestaShopBundle\Entity\Repository\AdminFilterRepository;
use PrestaShopBundle\Service\Grid\ResponseBuilder;
use Symfony\Component\Form\FormConfigInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\Router;

class ResponseBuilderTest extends TestCase
{
    private const ERROR_MESSAGE = 'An error occurred.';
    private const ERROR_LABEL = 'Field label';

    /**
     * @param array $data
     * @param array $redirectParams
     */
    #[DataProvider('dataProviderBuildSearchResponse')]
    public function testBuildSearchResponse(array $data, array $redirectParams): void
    {
        $response = $this->buildResponse($data, true);
        self::assertInstanceOf(RedirectResponse::class, $response);

        $parts = parse_url($response->getTargetUrl());
        // Path
        self::assertEquals('index', $parts['path']);
        // Query
        parse_str($parts['query'] ?? '', $query);
        self::assertEquals($redirectParams, $query);
    }

    /**
     * @param array $data
     * @param array $redirectParams
     */
    #[DataProvider('dataProviderBuildSearchResponse')]
    public function testInvalidBuildSearchResponse(array $data, array $redirectParams): void
    {
        // The error message are tested via the mocks
        $response = $this->buildResponse($data, false);
        self::assertInstanceOf(RedirectResponse::class, $response);

        $parts = parse_url($response->getTargetUrl());
        // Path
        self::assertEquals('index', $parts['path']);
        // Query
        parse_str($parts['query'] ?? '', $query);
        // The filters are ignored and not passed in redirect params when the form is invalid
        unset($redirectParams['filterId']);
        self::assertEquals($redirectParams, $query);
    }

    public static function dataProviderBuildSearchResponse(): array
    {
        return [
            [
                [
                    'a' => 'b',
                ],
                [
                    'filterId' => [
                        'filters' => [
                            'a' => 'b',
                        ],
                    ],
                ],
            ],
            [
                [
                    'a' => null,
                ],
                [],
            ],
            [
                [
                    'a' => 'b',
                    'c' => null,
                ],
                [
                    'filterId' => [
                        'filters' => [
                            'a' => 'b',
                        ],
                    ],
                ],
            ],
            [
                [
                    'a' => [
                        'b' => 'c',
                    ],
                ],
                [
                    'filterId' => [
                        'filters' => [
                            'a' => [
                                'b' => 'c',
                            ],
                        ],
                    ],
                ],
            ],
            [
                [
                    'a' => [
                        'b' => null,
                    ],
                ],
                [],
            ],
            [
                [
                    'a' => [
                        'b' => 'c',
                        'd' => null,
                    ],
                ],
                [
                    'filterId' => [
                        'filters' => [
                            'a' => [
                                'b' => 'c',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function buildResponse(array $data, bool $isValid): RedirectResponse
    {
        $mockForm = $this->createMock(FormInterface::class);
        $mockForm->method('isSubmitted')->willReturn(true);
        $mockForm->method('isValid')->willReturn($isValid);
        $mockForm->method('getData')->willReturn($data);

        if (!$isValid) {
            $mockFieldConfig = $this->createMock(FormConfigInterface::class);
            $mockFieldConfig->method('getOption')->with('label')->willReturn(self::ERROR_LABEL);
            $mockFormField = $this->createMock(FormInterface::class);
            $mockFormField->method('getConfig')->willReturn($mockFieldConfig);

            $formError = new FormError(self::ERROR_MESSAGE);
            $formError->setOrigin($mockFormField);

            $mockForm->method('getErrors')->willReturn(new FormErrorIterator($mockForm, [$formError]));
        }

        $mockFilterFormFactory = $this->createMock(GridFilterFormFactoryInterface::class);
        $mockFilterFormFactory->method('create')->willReturn($mockForm);

        $mockDefinitionFactory = $this->createMock(GridDefinitionFactoryInterface::class);
        $mockDefinitionFactory->method('getDefinition')->willReturn(
            $this->createMock(GridDefinitionInterface::class)
        );

        $mockRouter = $this->createMock(Router::class);
        $mockRouter->method('generate')->willReturnCallback(function (string $name, array $parameters = []): string {
            return $name . '?' . http_build_query($parameters);
        });

        $mockRequest = $this->createMock(Request::class);
        $mockRequest->setMethod('POST');
        $mockRequest->request = new InputBag();

        $requestStack = $this->createMock(RequestStack::class);
        $session = $this->createMock(Session::class);
        if (!$isValid) {
            $mockFlashBag = $this->createMock(FlashBagInterface::class);
            $mockFlashBag->method('add')->with('error', sprintf('%s: %s', self::ERROR_LABEL, self::ERROR_MESSAGE));
            $session->method('getFlashBag')->willReturn($mockFlashBag);
        }
        $requestStack->method('getSession')->willReturn($session);

        $responseBuilder = new ResponseBuilder(
            $mockFilterFormFactory,
            $mockRouter,
            $this->createMock(AdminFilterRepository::class),
            1,
            1,
            $requestStack
        );

        return $responseBuilder->buildSearchResponse(
            $mockDefinitionFactory,
            $mockRequest,
            'filterId',
            'index',
            []
        );
    }
}
