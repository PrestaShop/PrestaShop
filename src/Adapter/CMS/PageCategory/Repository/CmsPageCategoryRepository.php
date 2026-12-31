<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\CMS\PageCategory\Repository;

use CMSCategory;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CannotUpdateCmsPageCategoryException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\ValueObject\CmsPageCategoryId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

class CmsPageCategoryRepository extends AbstractObjectModelRepository
{
    /**
     * @throws CmsPageCategoryNotFoundException
     * @throws CoreException
     */
    public function get(CmsPageCategoryId $cmsPageCategoryId): CMSCategory
    {
        /** @var CMSCategory $cmsPageCategory */
        $cmsPageCategory = $this->getObjectModel(
            $cmsPageCategoryId->getValue(),
            CMSCategory::class,
            CmsPageCategoryNotFoundException::class
        );

        return $cmsPageCategory;
    }

    /**
     * @param array<int|string, string|int[]> $propertiesToUpdate
     *
     * @throws CannotUpdateCmsPageCategoryException
     * @throws CoreException
     */
    public function partialUpdate(CMSCategory $cmsPageCategory, array $propertiesToUpdate): void
    {
        $this->partiallyUpdateObjectModel(
            $cmsPageCategory,
            $propertiesToUpdate,
            CannotUpdateCmsPageCategoryException::class
        );
    }
}
