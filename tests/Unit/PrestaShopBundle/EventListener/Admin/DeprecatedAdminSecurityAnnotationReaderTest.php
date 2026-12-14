<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\Admin;

use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\EventListener\Admin\DeprecatedAdminSecurityAnnotationReader;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use ReflectionMethod;
use Tests\Unit\PrestaShopBundle\EventListener\Admin\Fixtures\AdminSecurityController;

class DeprecatedAdminSecurityAnnotationReaderTest extends TestCase
{
    #[DataProvider('provideDocCommentsHoldingAnAnnotation')]
    public function testMayHoldAnnotation(string $docComment): void
    {
        $this->assertTrue(DeprecatedAdminSecurityAnnotationReader::mayHoldAnnotation($docComment));
    }

    public static function provideDocCommentsHoldingAnAnnotation(): iterable
    {
        yield 'one line' => ["/**\n * @AdminSecurity(\"is_granted('read', 'X')\")\n */"];
        yield 'arguments on the next line' => ["/**\n * @AdminSecurity\n *   (\"is_granted('read', 'X')\")\n */"];
        yield 'arguments after a blank docblock line' => ["/**\n * @AdminSecurity\n *\n * (\"is_granted('read', 'X')\")\n */"];
        yield 'no arguments' => ["/**\n * @AdminSecurity\n */"];
        yield 'lowercase' => ["/**\n * @adminsecurity(\"is_granted('read', 'X')\")\n */"];
        yield 'fully qualified class name' => ["/**\n * @\\PrestaShopBundle\\Security\\Annotation\\AdminSecurity(\"is_granted('read', 'X')\")\n */"];
        yield 'namespace alias' => ["/**\n * @Security\\AdminSecurity(\"is_granted('read', 'X')\")\n */"];
        yield 'class alias' => ["/**\n * @Secured(\"is_granted('read', 'X')\")\n */"];
        yield 'class alias, arguments on the next line' => ["/**\n * @Secured\n *   (\"is_granted('read', 'X')\")\n */"];
        yield 'class alias, ideographic space' => ["/**\n * @Secured\u{3000}(\"is_granted('read', 'X')\")\n */"];
        yield 'class alias, line separator' => ["/**\n * @Secured\u{2028}(\"is_granted('read', 'X')\")\n */"];
        yield 'class alias, non-breaking space' => ["/**\n * @Secured\u{00A0}(\"is_granted('read', 'X')\")\n */"];
        yield 'invalid UTF-8' => ["/**\n * \xC3\x28\n * @Secured(\"is_granted('read', 'X')\")\n */"];
        yield 'one-line docblock' => ['/** @AdminSecurity("is_granted(\'read\', \'X\')") */'];
    }

    #[DataProvider('provideDocCommentsWithoutAnnotation')]
    public function testMayNotHoldAnnotation(string|false $docComment): void
    {
        $this->assertFalse(DeprecatedAdminSecurityAnnotationReader::mayHoldAnnotation($docComment));
    }

    public static function provideDocCommentsWithoutAnnotation(): iterable
    {
        yield 'no docblock' => [false];
        yield 'description only' => ["/**\n * Lists the employees.\n */"];
        yield 'tags only' => ["/**\n * @param Request \$request\n *\n * @return Response\n *\n * @throws Exception (when the employee is missing)\n */"];
    }

    #[DataProvider('provideAnnotatedMethods')]
    public function testReadsTheAnnotation(string $method, string $expectedAttribute): void
    {
        $annotation = DeprecatedAdminSecurityAnnotationReader::read(
            new AnnotationReader(),
            new ReflectionMethod(AdminSecurityController::class, $method)
        );

        $this->assertInstanceOf(AdminSecurity::class, $annotation);
        $this->assertStringContainsString($expectedAttribute, (string) $annotation->getAttribute());
    }

    public static function provideAnnotatedMethods(): iterable
    {
        yield 'one line' => ['annotationAction', 'AdminAnnotation'];
        yield 'arguments on the next line' => ['multilineAnnotationAction', 'AdminMultiline'];
        yield 'fully qualified class name' => ['fqcnAnnotationAction', 'AdminFqcn'];
        yield 'aliased import' => ['aliasedAnnotationAction', 'AdminAliased'];
    }

    #[DataProvider('provideMethodsWithoutAnnotation')]
    public function testReturnsNullWithoutAnnotation(string $method): void
    {
        $this->assertNull(DeprecatedAdminSecurityAnnotationReader::read(
            new AnnotationReader(),
            new ReflectionMethod(AdminSecurityController::class, $method)
        ));
    }

    public static function provideMethodsWithoutAnnotation(): iterable
    {
        yield 'attribute only' => ['attributeAction'];
        yield 'tags only' => ['unprotectedAction'];
        yield 'no docblock' => ['undocumentedAction'];
    }
}
