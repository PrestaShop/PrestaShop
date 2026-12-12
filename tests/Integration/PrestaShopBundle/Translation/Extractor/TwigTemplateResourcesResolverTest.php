<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Translation\Extractor;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\TwigTemplateResourcesResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;

final class TwigTemplateResourcesResolverTest extends TestCase
{
    /**
     * Covers every supported reference form in one graph, including a cycle and duplicates.
     */
    public function testResolvesStaticDependenciesOnce(): void
    {
        $directory = dirname(__DIR__, 4) . '/Resources/mail_themes/translation_extraction/graph';
        $loader = new FilesystemLoader($directory);
        $loader->addPath($directory, 'Alias');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::anything(),
            self::callback(static fn (array $context): bool => 'missing.twig' === $context['template'])
        );
        $resolver = new TwigTemplateResourcesResolver(new Environment($loader), $logger);

        $resources = $resolver->resolve(['root.twig', '@Alias/root.twig', '']);
        $expected = array_map(static fn (string $name): string => realpath($directory . '/' . $name), [
            'root.twig', 'layout.twig', 'trait.twig', 'macros.twig', 'cycle_a.twig',
            'cycle_b.twig', 'function.twig', 'embedded.twig', 'partial.twig',
        ]);

        self::assertEqualsCanonicalizing($expected, $resources);
    }

    /**
     * Invalid sources must not prevent a valid resource from being returned.
     */
    public function testSkipsInvalidSourcesAndContinues(): void
    {
        $directory = sys_get_temp_dir() . '/ps-mail-resolver-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        try {
            $filesystem->dumpFile($directory . '/invalid.twig', '{% if %}');
            $filesystem->dumpFile($directory . '/valid.twig', 'Valid template');
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::exactly(2))->method('warning');
            $resolver = new TwigTemplateResourcesResolver(new Environment(new FilesystemLoader($directory)), $logger);

            self::assertSame([realpath($directory . '/valid.twig')], $resolver->resolve([
                'valid.twig', 'invalid.twig', 'missing.twig',
            ]));
            self::assertSame([], $resolver->resolve(['invalid.twig', 'missing.twig']));
        } finally {
            $filesystem->remove($directory);
        }

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $resolver = new TwigTemplateResourcesResolver(new Environment(new ArrayLoader(['virtual.twig' => 'Virtual'])), $logger);
        self::assertSame([], $resolver->resolve(['virtual.twig']));
    }
}
