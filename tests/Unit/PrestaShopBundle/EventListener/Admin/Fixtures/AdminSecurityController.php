<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\Admin\Fixtures;

use PrestaShopBundle\Security\Annotation\AdminSecurity;
use PrestaShopBundle\Security\Annotation\AdminSecurity as SecuredBy;
use PrestaShopBundle\Security\Attribute\AdminSecurity as AdminSecurityAttribute;

class AdminSecurityController
{
    #[AdminSecurityAttribute("is_granted('read', 'AdminAttribute')", redirectRoute: 'admin_attribute_redirect')]
    public function attributeAction(): void
    {
    }

    /**
     * Modules may still protect their controllers with the deprecated annotation.
     *
     * @AdminSecurity("is_granted('read', 'AdminAnnotation')", redirectRoute="admin_annotation_redirect")
     */
    public function annotationAction(): void
    {
    }

    /**
     * @AdminSecurity
     *   ("is_granted('read', 'AdminMultiline')", redirectRoute="admin_multiline_redirect")
     */
    public function multilineAnnotationAction(): void
    {
    }

    /**
     * @\PrestaShopBundle\Security\Annotation\AdminSecurity("is_granted('read', 'AdminFqcn')")
     */
    public function fqcnAnnotationAction(): void
    {
    }

    /**
     * @SecuredBy("is_granted('read', 'AdminAliased')")
     */
    public function aliasedAnnotationAction(): void
    {
    }

    /**
     * @param int $id
     *
     * @return void
     */
    public function unprotectedAction(int $id): void
    {
    }

    public function undocumentedAction(): void
    {
    }
}
