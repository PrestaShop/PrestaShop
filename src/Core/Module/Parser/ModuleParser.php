<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Module\Parser;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeDumper;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use Throwable;

/**
 * This parser scan the PHP code of a module main class and extracts information from
 * static PHP analysis, so it is always up-to-date with the raw PHP content.
 *
 * It was done previously by using include($moduleFile) and accessing data via $module->version,
 * the problem is that ones the class has been included it remains in the same state during the
 * whole process, providing it from being updated even if the file has been changed, which can lead
 * to unexpected values during an upgrade process. This method ensure we always get the most
 * up-to-date value from the PHP files.
 */
class ModuleParser
{
    private const MAX_EXPRESSION_DEPTH = 32;

    private const MAX_ARRAY_ITEMS = 1024;

    private Parser $phpParser;

    private int $expressionDepth = 0;

    private bool $expressionDepthLimitHit = false;

    private string $currentNamespace = '';

    /** @var string[] */
    private array $currentModuleClassNames = [];

    private ?string $currentModuleFileName = null;

    /** @var array<string, Expr> */
    private array $pendingModuleConstants = [];

    /** @var array<string, mixed> */
    private array $resolvedModuleConstants = [];

    /** @var array<string, array<int, mixed>> */
    private array $depthTruncatedModuleConstants = [];

    /** @var array<string, true> */
    private array $resolvingModuleConstants = [];

    private const DEFAULT_EXTRACTED_PROPERTIES = [
        'name',
        'tab',
        'version',
        'ps_versions_compliancy',
        'author',
        'displayName',
        'description',
        'author_uri',
        'dependencies',
        'description_full',
        'is_configurable',
        'need_instance',
        'limited_countries',
        'hooks',
    ];

    private const DEFAULT_MODULE_VALUES = [
        'author' => '',
        'displayName' => '',
        'description' => '',
        'author_uri' => '',
        'dependencies' => [],
        'description_full' => '',
        'is_configurable' => false,
        'need_instance' => true,
        'limited_countries' => [],
        'hooks' => [],
    ];

    /**
     * @param string[] $extractedModuleProperties List of properties to extract (if left empty all properties initialized in constructor are extracted)
     */
    public function __construct(
        private readonly array $extractedModuleProperties = self::DEFAULT_EXTRACTED_PROPERTIES,
    ) {
        foreach ($extractedModuleProperties as $propertyName) {
            if (!is_string($propertyName)) {
                throw new ModuleParserException('List of extracted properties is expected to be an array of string');
            }
        }
        $this->phpParser = (new ParserFactory())->create(ParserFactory::PREFER_PHP7);
    }

    /**
     * @throws ModuleParserException
     */
    public function parseModule(string $moduleClassPath): array
    {
        $this->resetParsingState();
        $this->currentModuleFileName = pathinfo($moduleClassPath, PATHINFO_FILENAME);

        try {
            $statements = $this->parseModuleStatements($moduleClassPath);
            $moduleClassContext = $this->findModuleClassContext($statements);
            if (null !== $moduleClassContext) {
                $this->currentNamespace = $moduleClassContext['namespace'];
                $this->currentModuleClassNames = $this->extractModuleClassNames(
                    $moduleClassContext['class'],
                    $moduleClassContext['namespace']
                );
            }

            $classMethods = $this->getModuleMethods($statements);

            if (empty($classMethods['__construct']) || null === $classMethods['__construct']->stmts) {
                throw new ModuleParserException('Module constructor not found');
            }

            $classAliases = $this->getClassAliases($statements);
            $classConstants = $this->getModuleConstants($statements, $classAliases);

            // First initialize default values based on which properties need to be extracted (when empty array is passed,
            // all the default properties are set)
            $modulesInfos = array_filter(
                self::DEFAULT_MODULE_VALUES,
                fn (string $propertyName): bool => $this->shouldPropertyBeExtracted($propertyName),
                ARRAY_FILTER_USE_KEY
            );

            // Merge extracted values with default ones
            $moduleInfos = array_merge(
                $modulesInfos,
                $this->getModulePropertiesAssignments($classMethods['__construct'], $classAliases, $classConstants)
            );

            if ($this->shouldPropertyBeExtracted('hooks')) {
                $moduleInfos['hooks'] = $this->extractHooks($classMethods);
            }

            return $moduleInfos;
        } finally {
            $this->resetParsingState();
        }
    }

    /**
     * Parse the whole module and dump it, very convenient for debugging.
     *
     * @throws ModuleParserException
     */
    public function dumpModuleNodes(string $moduleClassPath): string
    {
        $nodeDumper = new NodeDumper();
        $statements = $this->parseModuleStatements($moduleClassPath);

        return $nodeDumper->dump($statements);
    }

    protected function getModulePropertiesAssignments(Node\Stmt\ClassMethod $constructorMethod, array $classAliases, array $classConstants): array
    {
        if (null === $constructorMethod->stmts) {
            return [];
        }

        $assignedProperties = [];
        /** @var Node\Stmt $stmt */
        foreach ($constructorMethod->stmts as $stmt) {
            // We only look for assignment expressions on the class properties, like "$this->name = something;"
            if (!$stmt instanceof Node\Stmt\Expression
                || !$stmt->expr instanceof Expr\Assign
                || !$stmt->expr->var instanceof Expr\PropertyFetch
                || !$stmt->expr->var->var instanceof Expr\Variable
                || $stmt->expr->var->var->name !== 'this'
                || !$stmt->expr->var->name instanceof Node\Identifier) {
                continue;
            }

            $propertyName = $stmt->expr->var->name->name;
            if (!$this->shouldPropertyBeExtracted($propertyName)) {
                continue;
            }

            // The returned array is only filled with non-null values
            $propertyValue = $this->getExpressionValue($stmt->expr->expr, $classAliases, $classConstants);
            if (null !== $propertyValue) {
                $assignedProperties[$propertyName] = $propertyValue;
            }
        }

        return $assignedProperties;
    }

    protected function getExpressionValue(Expr $expr, array $classAliases, array $classConstants): mixed
    {
        if ($this->expressionDepth >= self::MAX_EXPRESSION_DEPTH) {
            $this->expressionDepthLimitHit = true;

            return null;
        }

        ++$this->expressionDepth;

        try {
            if ($expr instanceof Node\Scalar\String_) {
                return $expr->value;
            }
            if ($expr instanceof Node\Scalar\DNumber) {
                return $expr->value;
            }
            if ($expr instanceof Node\Scalar\LNumber) {
                return $expr->value;
            }
            if ($expr instanceof Expr\ConstFetch) {
                return $this->getConstValue($expr);
            }
            if ($expr instanceof Expr\ClassConstFetch) {
                return $this->getClassConstValue($expr, $classAliases, $classConstants);
            }
            if ($expr instanceof Expr\Array_) {
                return $this->getArrayValue($expr, $classAliases, $classConstants);
            }
            if ($expr instanceof Expr\MethodCall) {
                return $this->getMethodCallValue($expr, $classAliases, $classConstants);
            }

            return null;
        } finally {
            --$this->expressionDepth;
        }
    }

    protected function getMethodCallValue(Expr\MethodCall $methodCall, array $classAliases, array $classConstants): mixed
    {
        if (!$methodCall->name instanceof Node\Identifier) {
            return null;
        }

        $methodName = strtolower($methodCall->name->name);
        if ($methodName !== 'trans' && $methodName !== 'l') {
            return null;
        }

        if (empty($methodCall->args)) {
            return null;
        }

        $firstArg = $methodCall->args[0];
        if (!$firstArg instanceof Node\Arg) {
            return null;
        }

        if (null === $firstArg->name) {
            if ($firstArg->unpack) {
                return null;
            }

            return $this->getExpressionValue($firstArg->value, $classAliases, $classConstants);
        }

        $expectedArgName = $methodName === 'trans' ? 'id' : 'string';
        foreach ($methodCall->args as $arg) {
            if ($arg instanceof Node\Arg && null !== $arg->name && $arg->name->name === $expectedArgName && !$arg->unpack) {
                return $this->getExpressionValue($arg->value, $classAliases, $classConstants);
            }
        }

        return null;
    }

    protected function getClassConstValue(Expr\ClassConstFetch $constFetch, array $classAliases, array $classConstants): mixed
    {
        if (!$constFetch->name instanceof Node\Identifier) {
            return null;
        }

        $constantShortName = $constFetch->name->toString();

        if ($constFetch->class instanceof Expr\Variable && $constFetch->class->name === 'this') {
            return $this->resolveModuleConstant($constantShortName, $classAliases, $classConstants);
        }

        if (!$constFetch->class instanceof Node\Name) {
            return null;
        }

        $lowerClassName = strtolower($constFetch->class->toString());

        if ($lowerClassName === 'self' || $lowerClassName === 'static') {
            return $this->resolveModuleConstant($constantShortName, $classAliases, $classConstants);
        }

        if ($lowerClassName === 'parent') {
            return null;
        }

        $className = $this->resolveClassName($constFetch->class, $classAliases);
        if (in_array(strtolower($className), $this->currentModuleClassNames, true)) {
            return $this->resolveModuleConstant($constantShortName, $classAliases, $classConstants);
        }

        if ('class' === strtolower($constantShortName)) {
            return null;
        }

        try {
            if (class_exists($className) || interface_exists($className)) {
                $constantName = $className . '::' . $constantShortName;

                return defined($constantName) ? constant($constantName) : null;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    protected function getConstValue(Expr\ConstFetch $constFetch): mixed
    {
        $constName = $constFetch->name->toString();
        $lowerConstName = strtolower($constName);

        if (!$constFetch->name->isRelative()) {
            if ('true' === $lowerConstName) {
                return true;
            }
            if ('false' === $lowerConstName) {
                return false;
            }
            if ('null' === $lowerConstName) {
                return null;
            }
        }

        if ($constFetch->name->isRelative()) {
            $constName = '' !== $this->currentNamespace
                ? $this->currentNamespace . '\\' . $constName
                : $constName;
        } elseif (!$constFetch->name->isFullyQualified() && '' !== $this->currentNamespace) {
            $namespacedConst = $this->currentNamespace . '\\' . $constName;
            if (defined($namespacedConst)) {
                return constant($namespacedConst);
            }
            if ($constFetch->name->isQualified()) {
                return null;
            }
        }

        // Basic const defined by the define function (like global legacy PrestaShop consts: _PS_VERSION_, _DB_PREFIX_, ...)
        if (defined($constName)) {
            return constant($constName);
        }

        return null;
    }

    protected function getArrayValue(Expr\Array_ $array, array $classAliases, array $classConstants): ?array
    {
        $arrayValue = [];
        foreach ($array->items as $item) {
            if (count($arrayValue) >= self::MAX_ARRAY_ITEMS) {
                break;
            }

            if (!$item instanceof Expr\ArrayItem) {
                continue;
            }

            if ($item->unpack) {
                $unpackedValue = $this->getExpressionValue($item->value, $classAliases, $classConstants);
                if (is_array($unpackedValue)) {
                    foreach ($unpackedValue as $unpackedKey => $unpackedItem) {
                        if (count($arrayValue) >= self::MAX_ARRAY_ITEMS) {
                            break;
                        }

                        if (is_int($unpackedKey)) {
                            if (!array_key_exists(PHP_INT_MAX, $arrayValue)) {
                                $arrayValue[] = $unpackedItem;
                            }
                        } else {
                            $arrayValue[$unpackedKey] = $unpackedItem;
                        }
                    }
                }
                continue;
            }

            if ($item->key instanceof Expr) {
                $keyValue = $this->getExpressionValue($item->key, $classAliases, $classConstants);
                if (is_int($keyValue) || is_string($keyValue)) {
                    $arrayValue[$keyValue] = $this->getExpressionValue($item->value, $classAliases, $classConstants);
                } elseif (is_bool($keyValue)) {
                    $arrayValue[(int) $keyValue] = $this->getExpressionValue($item->value, $classAliases, $classConstants);
                }
                continue;
            }

            if (!array_key_exists(PHP_INT_MAX, $arrayValue)) {
                $arrayValue[] = $this->getExpressionValue($item->value, $classAliases, $classConstants);
            }
        }

        return !empty($arrayValue) ? $arrayValue : null;
    }

    /**
     * @param Node\Stmt[] $statements
     *
     * @return array<string, Node\Stmt\ClassMethod>
     */
    protected function getModuleMethods(array $statements): array
    {
        $moduleClassContext = $this->findModuleClassContext($statements);
        if (null === $moduleClassContext) {
            return [];
        }

        $mappedMethods = [];
        foreach ($moduleClassContext['class']->getMethods() as $classMethod) {
            $methodName = $classMethod->name->name;
            $key = '__construct' === strtolower($methodName) ? '__construct' : $methodName;
            $mappedMethods[$key] = $classMethod;
        }

        return $mappedMethods;
    }

    /**
     * @param string $moduleClassPath
     *
     * @return Node\Stmt[]
     *
     * @throws ModuleParserException
     */
    protected function parseModuleStatements(string $moduleClassPath): array
    {
        if (str_contains($moduleClassPath, "\0") || !file_exists($moduleClassPath)) {
            throw new ModuleParserException('Module file not found: ' . $moduleClassPath);
        }

        if (!is_file($moduleClassPath) || !is_readable($moduleClassPath)) {
            throw new ModuleParserException('Could not read module file: ' . $moduleClassPath);
        }

        $fileContent = @file_get_contents($moduleClassPath);
        if (false === $fileContent) {
            throw new ModuleParserException('Could not read module file: ' . $moduleClassPath);
        }

        try {
            $statements = $this->phpParser->parse($fileContent);
            if (empty($statements)) {
                throw new ModuleParserException('Could not parse module file: ' . $moduleClassPath);
            }
        } catch (Error) {
            throw new ModuleParserException('Could not parse module file: ' . $moduleClassPath);
        }

        return $statements;
    }

    /**
     * @param Node\Stmt\ClassMethod[] $classMethods
     *
     * @return string[]
     */
    protected function extractHooks(array $classMethods): array
    {
        $hooks = [];
        foreach ($classMethods as $classMethod) {
            if (!$classMethod->isPublic()) {
                continue;
            }

            $methodName = $classMethod->name->name;
            if (str_starts_with(strtolower($methodName), 'hook') && strlen($methodName) > 4) {
                // Remove the prefix hook to get the hook name
                $hooks[] = lcfirst(substr($methodName, 4));
            }
        }

        return $hooks;
    }

    /**
     * @param Node\Stmt[] $statements
     *
     * @return array<string, string>
     */
    protected function getClassAliases(array $statements): array
    {
        $classAliases = [];
        $moduleClassContext = $this->findModuleClassContext($statements);
        $scopeStatementsList = null !== $moduleClassContext
            ? [$moduleClassContext['scopeStatements']]
            : $this->collectAliasScopeStatements($statements);

        foreach ($scopeStatementsList as $scopeStatements) {
            foreach ($scopeStatements as $stmt) {
                if ($stmt instanceof Node\Stmt\Use_) {
                    if ($stmt->type !== Node\Stmt\Use_::TYPE_NORMAL) {
                        continue;
                    }

                    foreach ($stmt->uses as $useStatement) {
                        $className = $useStatement->name->toString();
                        $alias = null !== $useStatement->alias
                            ? $useStatement->alias->toString()
                            : $useStatement->name->getLast();
                        $classAliases[$alias] = $className;
                    }
                } elseif ($stmt instanceof Node\Stmt\GroupUse) {
                    $prefix = $stmt->prefix->toString();
                    foreach ($stmt->uses as $useStatement) {
                        $effectiveType = $useStatement->type === Node\Stmt\Use_::TYPE_UNKNOWN
                            ? $stmt->type
                            : $useStatement->type;
                        if ($effectiveType !== Node\Stmt\Use_::TYPE_NORMAL) {
                            continue;
                        }

                        $className = $prefix . '\\' . $useStatement->name->toString();
                        $alias = null !== $useStatement->alias
                            ? $useStatement->alias->toString()
                            : $useStatement->name->getLast();
                        $classAliases[$alias] = $className;
                    }
                }
            }
        }

        return $classAliases;
    }

    /**
     * @param Node\Stmt[] $statements
     * @param array<string, string> $classAliases
     *
     * @return array<string, mixed>
     */
    protected function getModuleConstants(array $statements, array $classAliases): array
    {
        $moduleClassContext = $this->findModuleClassContext($statements);
        if (null === $moduleClassContext) {
            return [];
        }

        /** @var array<string, Expr> $constExprMap */
        $constExprMap = [];
        foreach ($moduleClassContext['class']->getConstants() as $classConst) {
            foreach ($classConst->consts as $constNode) {
                $constExprMap[$constNode->name->toString()] = $constNode->value;
            }
        }

        if (empty($constExprMap)) {
            return [];
        }

        $hadModuleClassNames = !empty($this->currentModuleClassNames);
        $previousNamespace = $this->currentNamespace;
        $previousModuleClassNames = $this->currentModuleClassNames;

        if (!$hadModuleClassNames) {
            $this->currentNamespace = $moduleClassContext['namespace'];
            $this->currentModuleClassNames = $this->extractModuleClassNames(
                $moduleClassContext['class'],
                $moduleClassContext['namespace']
            );
        }

        $this->pendingModuleConstants = $constExprMap;
        $this->resolvedModuleConstants = [];
        $this->depthTruncatedModuleConstants = [];
        $this->resolvingModuleConstants = [];
        $this->expressionDepthLimitHit = false;

        try {
            $constants = [];
            foreach (array_keys($constExprMap) as $constName) {
                $constValue = $this->resolveModuleConstant($constName, $classAliases, []);
                if (null !== $constValue) {
                    $constants[$constName] = $constValue;
                }
            }

            return $constants;
        } finally {
            $this->pendingModuleConstants = [];
            $this->resolvedModuleConstants = [];
            $this->depthTruncatedModuleConstants = [];
            $this->resolvingModuleConstants = [];
            $this->expressionDepthLimitHit = false;
            if (!$hadModuleClassNames) {
                $this->currentNamespace = $previousNamespace;
                $this->currentModuleClassNames = $previousModuleClassNames;
            }
        }
    }

    /**
     * We only extract properties defined for this parser in $this->extractedModuleProperties,
     * unless it is empty then all properties are extracted
     *
     * @param string $propertyName
     *
     * @return bool
     */
    protected function shouldPropertyBeExtracted(string $propertyName): bool
    {
        return empty($this->extractedModuleProperties) || in_array($propertyName, $this->extractedModuleProperties, true);
    }

    private function resetParsingState(): void
    {
        $this->expressionDepth = 0;
        $this->expressionDepthLimitHit = false;
        $this->currentNamespace = '';
        $this->currentModuleClassNames = [];
        $this->currentModuleFileName = null;
        $this->pendingModuleConstants = [];
        $this->resolvedModuleConstants = [];
        $this->depthTruncatedModuleConstants = [];
        $this->resolvingModuleConstants = [];
    }

    /**
     * Resolves a module class constant on demand with memoization and cycle protection.
     *
     * @param array<array-key, mixed> $classAliases
     * @param array<array-key, mixed> $classConstants
     */
    private function resolveModuleConstant(string $constantName, array $classAliases, array $classConstants): mixed
    {
        if (array_key_exists($constantName, $classConstants)) {
            return $classConstants[$constantName];
        }

        if (array_key_exists($constantName, $this->resolvedModuleConstants)) {
            return $this->resolvedModuleConstants[$constantName];
        }

        if (!array_key_exists($constantName, $this->pendingModuleConstants)) {
            return null;
        }

        if (isset($this->resolvingModuleConstants[$constantName])) {
            return null;
        }

        $entryDepth = $this->expressionDepth;
        if ($entryDepth >= self::MAX_EXPRESSION_DEPTH) {
            $this->expressionDepthLimitHit = true;

            return null;
        }

        if (
            isset($this->depthTruncatedModuleConstants[$constantName])
            && array_key_exists($entryDepth, $this->depthTruncatedModuleConstants[$constantName])
        ) {
            $this->expressionDepthLimitHit = true;

            return $this->depthTruncatedModuleConstants[$constantName][$entryDepth];
        }

        $this->resolvingModuleConstants[$constantName] = true;
        $outerDepthLimitHit = $this->expressionDepthLimitHit;
        $this->resetExpressionDepthLimitHit();
        $hitDepthLimit = false;

        try {
            $value = $this->getExpressionValue($this->pendingModuleConstants[$constantName], $classAliases, $classConstants);
            $hitDepthLimit = $this->expressionDepthLimitHit;
        } finally {
            unset($this->resolvingModuleConstants[$constantName]);
            $this->expressionDepthLimitHit = $outerDepthLimitHit || $this->expressionDepthLimitHit;
        }

        if (!$hitDepthLimit || 0 === $entryDepth) {
            $this->resolvedModuleConstants[$constantName] = $value;
        } else {
            $this->depthTruncatedModuleConstants[$constantName][$entryDepth] = $value;
        }

        return $value;
    }

    private function resetExpressionDepthLimitHit(): void
    {
        $this->expressionDepthLimitHit = false;
    }

    /**
     * Locates the primary named module class along with its enclosing namespace and statements.
     *
     * @param Node\Stmt[] $statements
     *
     * @return array{class: Node\Stmt\Class_, namespace: string, scopeStatements: Node\Stmt[]}|null
     */
    private function findModuleClassContext(array $statements): ?array
    {
        $candidates = $this->collectNamedClasses($statements);
        if (empty($candidates)) {
            return null;
        }

        if (1 === count($candidates)) {
            return $candidates[0];
        }

        $targetFileName = null !== $this->currentModuleFileName && '' !== $this->currentModuleFileName
            ? strtolower($this->currentModuleFileName)
            : null;

        $bestCandidate = $candidates[0];
        $bestScore = -1;

        foreach ($candidates as $candidate) {
            $class = $candidate['class'];
            $hasConcreteConstructor = $this->hasConcreteConstructor($class);
            $isConcrete = !$class->isAbstract();
            $matchesFileName = null !== $targetFileName
                && null !== $class->name
                && strtolower($class->name->toString()) === $targetFileName;
            $extendsModule = null !== $class->extends
                && str_contains(strtolower($class->extends->getLast()), 'module');

            $score = 0;
            if ($isConcrete && $hasConcreteConstructor && $matchesFileName) {
                $score = 5;
            } elseif ($isConcrete && $hasConcreteConstructor && $extendsModule) {
                $score = 4;
            } elseif ($isConcrete && $hasConcreteConstructor) {
                $score = 3;
            } elseif ($hasConcreteConstructor) {
                $score = 2;
            } elseif ($matchesFileName) {
                $score = 1;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCandidate = $candidate;
            }
        }

        return $bestCandidate;
    }

    /**
     * @param Node\Stmt[] $statements
     *
     * @return list<array{class: Node\Stmt\Class_, namespace: string, scopeStatements: Node\Stmt[]}>
     */
    private function collectNamedClasses(array $statements): array
    {
        $candidates = [];

        $namespaceNodes = array_values(array_filter(
            $statements,
            static fn (Node $stmt): bool => $stmt instanceof Node\Stmt\Namespace_
        ));

        if (!empty($namespaceNodes)) {
            foreach ($namespaceNodes as $namespaceNode) {
                $namespaceName = null !== $namespaceNode->name ? $namespaceNode->name->toString() : '';
                foreach ($this->findNamedClassesInStatements($namespaceNode->stmts) as $classNode) {
                    $candidates[] = [
                        'class' => $classNode,
                        'namespace' => $namespaceName,
                        'scopeStatements' => $namespaceNode->stmts,
                    ];
                }
            }

            return $candidates;
        }

        foreach ($this->findNamedClassesInStatements($statements) as $classNode) {
            $candidates[] = [
                'class' => $classNode,
                'namespace' => '',
                'scopeStatements' => $statements,
            ];
        }

        return $candidates;
    }

    /**
     * @param Node\Stmt[] $statements
     *
     * @return list<Node\Stmt[]>
     */
    private function collectAliasScopeStatements(array $statements): array
    {
        $scopes = [];
        foreach ($statements as $stmt) {
            if ($stmt instanceof Node\Stmt\Namespace_) {
                $scopes[] = $stmt->stmts;
            }
        }

        return !empty($scopes) ? $scopes : [$statements];
    }

    /**
     * Finds named class declarations at file/namespace scope (including inside conditional guards
     * such as `if (!class_exists(...))` and braced `declare(...)` blocks), without descending into
     * class or function bodies.
     *
     * @param Node\Stmt[] $statements
     *
     * @return Node\Stmt\Class_[]
     */
    private function findNamedClassesInStatements(array $statements, int $depth = 0): array
    {
        if ($depth >= self::MAX_EXPRESSION_DEPTH) {
            return [];
        }

        $classes = [];
        foreach ($statements as $stmt) {
            if ($stmt instanceof Node\Stmt\Class_ && null !== $stmt->name) {
                $classes[] = $stmt;
                continue;
            }

            if ($stmt instanceof Node\Stmt\If_) {
                array_push($classes, ...$this->findNamedClassesInStatements($stmt->stmts, $depth + 1));
                foreach ($stmt->elseifs as $elseif) {
                    array_push($classes, ...$this->findNamedClassesInStatements($elseif->stmts, $depth + 1));
                }
                if (null !== $stmt->else) {
                    array_push($classes, ...$this->findNamedClassesInStatements($stmt->else->stmts, $depth + 1));
                }
                continue;
            }

            if ($stmt instanceof Node\Stmt\Declare_ && null !== $stmt->stmts) {
                array_push($classes, ...$this->findNamedClassesInStatements($stmt->stmts, $depth + 1));
            }
        }

        return $classes;
    }

    private function hasConcreteConstructor(Node\Stmt\Class_ $class): bool
    {
        foreach ($class->getMethods() as $method) {
            if ('__construct' === strtolower($method->name->name) && null !== $method->stmts) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    private function extractModuleClassNames(Node\Stmt\Class_ $class, string $namespace): array
    {
        if (null === $class->name) {
            return [];
        }

        $shortName = $class->name->toString();
        $fqcn = '' !== $namespace ? $namespace . '\\' . $shortName : $shortName;

        return [strtolower($fqcn)];
    }

    /**
     * @param array<array-key, mixed> $classAliases
     */
    private function resolveClassName(Node\Name $nameNode, array $classAliases): string
    {
        if ($nameNode->isFullyQualified()) {
            return $nameNode->toString();
        }

        if ($nameNode->isRelative()) {
            return '' !== $this->currentNamespace
                ? $this->currentNamespace . '\\' . $nameNode->toString()
                : $nameNode->toString();
        }

        $firstPart = strtolower($nameNode->getFirst());
        foreach ($classAliases as $alias => $fqcn) {
            if (!is_string($alias) || !is_string($fqcn)) {
                continue;
            }

            if (strtolower($alias) === $firstPart) {
                $rest = $nameNode->slice(1);

                return null !== $rest ? $fqcn . '\\' . $rest->toString() : $fqcn;
            }
        }

        if ('' !== $this->currentNamespace) {
            return $this->currentNamespace . '\\' . $nameNode->toString();
        }

        return $nameNode->toString();
    }
}
