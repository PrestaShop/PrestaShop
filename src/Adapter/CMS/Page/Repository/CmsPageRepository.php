<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\CMS\Page\Repository;

use CMS;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CannotEditCmsPageException;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CmsPageNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\ValueObject\CmsPageId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

class CmsPageRepository extends AbstractObjectModelRepository
{
    /**
     * @throws CmsPageNotFoundException
     * @throws CoreException
     */
    public function get(CmsPageId $cmsPageId): CMS
    {
        /** @var CMS $cmsPage */
        $cmsPage = $this->getObjectModel(
            $cmsPageId->getValue(),
            CMS::class,
            CmsPageNotFoundException::class
        );

        return $cmsPage;
    }

    /**
     * @param array<int|string, string|int[]> $propertiesToUpdate
     *
     * @throws CannotEditCmsPageException
     * @throws CoreException
     */
    public function partialUpdate(CMS $cmsPage, array $propertiesToUpdate): void
    {
        $this->partiallyUpdateObjectModel(
            $cmsPage,
            $propertiesToUpdate,
            CannotEditCmsPageException::class
        );
    }
}
