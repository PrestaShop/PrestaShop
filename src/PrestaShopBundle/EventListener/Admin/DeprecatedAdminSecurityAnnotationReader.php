<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\EventListener\Admin;

use Doctrine\Common\Annotations\Reader;
use PrestaShopBundle\Security\Annotation\AdminSecurity as AdminSecurityAnnotation;
use ReflectionMethod;

/**
 * Skips the annotation reader on docblocks that cannot hold the deprecated AdminSecurity annotation.
 *
 * A skipped annotation is a dropped permission check, so the test only rules out what the reader
 * could never parse as one: when in doubt, the reader is called.
 *
 * @internal
 */
final class DeprecatedAdminSecurityAnnotationReader
{
    public static function read(Reader $reader, ReflectionMethod $method): ?AdminSecurityAnnotation
    {
        if (!self::mayHoldAnnotation($method->getDocComment())) {
            return null;
        }

        return $reader->getMethodAnnotation($method, AdminSecurityAnnotation::class);
    }

    public static function mayHoldAnnotation(string|false $docComment): bool
    {
        if (false === $docComment) {
            return false;
        }

        // Short name, FQCN or namespace alias, wherever the arguments start
        if (false !== stripos($docComment, 'AdminSecurity')) {
            return true;
        }

        // Class alias: the reader skips stars and Unicode whitespace between the name and its required arguments.
        // Invalid UTF-8 makes preg_match() return false: the reader is called then.
        return 0 !== preg_match('/@[\\\\\w:]+[\s*]*\(/u', $docComment);
    }
}
