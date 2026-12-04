<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Translation\Storage\Extractor;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\TwigTemplateResourcesResolver;
use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Node\BodyNode;
use Twig\Node\MacrosNode;
use Twig\Node\ModuleNode;
use Twig\Node\Nodes;
use Twig\Source;
use Twig\TokenStream;

final class TwigTemplateResourcesResolverTest extends TestCase
{
    public function testMemoizesSuccessfulAndMissingLookups(): void
    {
        $filename = realpath(dirname(__DIR__, 5) . '/Resources/mail_themes/translation_extraction/graph/partial.twig');
        self::assertIsString($filename);
        $source = new Source('Template', 'partial.twig', $filename);
        $loader = $this->createMock(LoaderInterface::class);
        $loader->expects(self::exactly(3))->method('getSourceContext')
            ->willReturnCallback(static function (string $name) use ($source): Source {
                if ('missing.twig' === $name) {
                    throw new LoaderError('Missing fixture');
                }

                self::assertContains($name, ['partial.twig', '@Alias/partial.twig']);

                return $source;
            });
        $twig = $this->createMock(Environment::class);
        $twig->method('getLoader')->willReturn($loader);
        $twig->expects(self::once())->method('tokenize')->with($source)->willReturn(new TokenStream([], $source));
        $twig->expects(self::once())->method('parse')->willReturn(new ModuleNode(
            new BodyNode(), null, new Nodes(), new MacrosNode(), new Nodes(), new Nodes(), $source
        ));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $resolver = new TwigTemplateResourcesResolver($twig, $logger);

        self::assertSame([$filename], $resolver->resolve(['partial.twig', '@Alias/partial.twig', 'missing.twig', 'missing.twig']));
        self::assertSame([$filename], $resolver->resolve(['missing.twig', 'partial.twig']));
    }
}
