<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Translation\Storage\Extractor;

use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Node\EmbedNode;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;

/**
 * Resolves file-backed Twig templates and their static dependencies without rendering them.
 */
final class TwigTemplateResourcesResolver
{
    /**
     * @var array<string, string|null> resolved filenames, including failed lookups
     */
    private array $filenames = [];

    /**
     * @var array<string, list<string>|null> dependencies indexed by canonical filename
     */
    private array $dependencies = [];

    /**
     * The environment shares the mail renderer's loader but owns its parsing state.
     */
    public function __construct(
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Returns unique filenames, following static extends, include, embed, use and macro imports.
     * All literal candidates in template lists are included; dynamic expressions are not evaluated.
     * Results and failed lookups are memoized for this instance's lifetime.
     *
     * @param iterable<string> $templates twig names, including loader namespaces
     *
     * @return list<string>
     */
    public function resolve(iterable $templates): array
    {
        $pending = [];
        foreach ($templates as $template) {
            if ('' !== $template) {
                $pending[] = $template;
            }
        }

        $resources = [];
        while ([] !== $pending) {
            $template = array_pop($pending);

            $filename = $this->resolveTemplate($template);
            if (null === $filename || isset($resources[$filename])) {
                continue;
            }

            $resources[$filename] = true;
            foreach ($this->dependencies[$filename] as $dependency) {
                $pending[] = $dependency;
            }
        }

        return array_keys($resources);
    }

    /**
     * Resolves through Twig rather than inferring filesystem paths from namespace conventions.
     */
    private function resolveTemplate(string $template): ?string
    {
        if (array_key_exists($template, $this->filenames)) {
            return $this->filenames[$template];
        }

        $this->filenames[$template] = null;
        try {
            $source = $this->twig->getLoader()->getSourceContext($template);
            $filename = realpath($source->getPath());
            if (false === $filename || !is_file($filename) || !is_readable($filename)) {
                $this->logger->warning('Cannot extract a Twig template without a readable source file.', [
                    'template' => $template,
                ]);

                return null;
            }

            if (!array_key_exists($filename, $this->dependencies)) {
                $this->dependencies[$filename] = null;
                $node = $this->twig->parse($this->twig->tokenize($source));
                $this->dependencies[$filename] = array_values(array_unique($this->collectDependencies($node)));
            }

            if (null !== $this->dependencies[$filename]) {
                $this->filenames[$template] = $filename;
            }
        } catch (Error $exception) {
            $this->logger->warning('Cannot resolve a Twig template for translation extraction.', [
                'template' => $template,
                'exception' => $exception,
            ]);
        }

        return $this->filenames[$template];
    }

    /**
     * Uses Twig's AST; no template code or translation parsing is duplicated here.
     *
     * @return list<string>
     */
    private function collectDependencies(Node $node): array
    {
        $dependencies = [];
        if ($node instanceof ModuleNode) {
            if ($node->hasNode('parent')) {
                $dependencies = $this->getTemplateNames($node->getNode('parent'));
            }
            foreach ($node->getNode('traits') as $trait) {
                $dependencies = array_merge($dependencies, $this->getTemplateNames($trait->getNode('template')));
            }
            // Embedded modules are attributes, not child nodes, in Twig's AST.
            foreach ($node->getAttribute('embedded_templates') as $embedded) {
                $dependencies = array_merge($dependencies, $this->collectDependencies($embedded));
            }
        } elseif (($node instanceof IncludeNode && !$node instanceof EmbedNode) || $node instanceof ImportNode) {
            $dependencies = $this->getTemplateNames($node->getNode('expr'));
        } elseif ($node instanceof FunctionExpression && 'include' === $node->getAttribute('name')) {
            $arguments = $node->getNode('arguments');
            if ($arguments->hasNode('template')) {
                $dependencies = $this->getTemplateNames($arguments->getNode('template'));
            } elseif ($arguments->hasNode('0')) {
                $dependencies = $this->getTemplateNames($arguments->getNode('0'));
            }
        }

        foreach ($node as $child) {
            $dependencies = array_merge($dependencies, $this->collectDependencies($child));
        }

        return $dependencies;
    }

    /**
     * Only literal names and literal entries of template lists can be resolved statically.
     *
     * @return list<string>
     */
    private function getTemplateNames(Node $expression): array
    {
        if ($expression instanceof ConstantExpression) {
            $value = $expression->getAttribute('value');

            return is_string($value) && '' !== $value ? [$value] : [];
        }

        $names = [];
        if ($expression instanceof ArrayExpression) {
            foreach ($expression->getKeyValuePairs() as $pair) {
                $names = array_merge($names, $this->getTemplateNames($pair['value']));
            }
        }

        return $names;
    }
}
