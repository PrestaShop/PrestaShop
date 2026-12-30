<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\CMS\Page\CommandHandler;

use CMS;
use PrestaShop\PrestaShop\Adapter\CMS\Page\Repository\CmsPageRepository;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\EditCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\CommandHandler\EditCmsPageHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CmsPageException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShopException;

/**
 * Edits cms page
 */
#[AsCommandHandler]
final class EditCmsPageHandler extends AbstractCmsPageHandler implements EditCmsPageHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        private readonly CmsPageRepository $cmsPageRepository,
    ) {
    }

    /**
     * {@inheritdoc}
     *
     * @throws CmsPageException
     * @throws CmsPageCategoryException
     */
    public function handle(EditCmsPageCommand $command)
    {
        $cms = $this->cmsPageRepository->get($command->getCmsPageId());
        $propertiesToUpdate = $this->fillCmsFromCommand($cms, $command);

        try {
            if (false === $cms->validateFields(false) || false === $cms->validateFieldsLang(false)) {
                throw new CmsPageException('Cms page contains invalid field values');
            }
            $this->cmsPageRepository->partialUpdate($cms, $propertiesToUpdate);
            if (null !== $command->getShopAssociation()) {
                $this->associateWithShops($cms, $command->getShopAssociation());
            }
        } catch (PrestaShopException $e) {
            throw new CmsPageException(sprintf('An unexpected error occurred when editing cms page with id %s', $command->getCmsPageId()->getValue()), 0, $e);
        }
    }

    /**
     * @return array<int|string, string|int[]> the properties to update
     *
     * @throws CmsPageCategoryException
     */
    private function fillCmsFromCommand(CMS $cms, EditCmsPageCommand $command): array
    {
        $propertiesToUpdate = [];

        if (null !== $command->getCmsPageCategoryId()) {
            $this->assertCmsCategoryExists($command->getCmsPageCategoryId()->getValue());

            $cms->id_cms_category = $command->getCmsPageCategoryId()->getValue();
            $propertiesToUpdate[] = 'id_cms_category';
        }

        if (null !== $command->getLocalizedTitle()) {
            $this->fillLocalizedValues($cms, 'meta_title', $command->getLocalizedTitle(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedMetaTitle()) {
            $this->fillLocalizedValues($cms, 'head_seo_title', $command->getLocalizedMetaTitle(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedMetaDescription()) {
            $this->fillLocalizedValues($cms, 'meta_description', $command->getLocalizedMetaDescription(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedFriendlyUrl()) {
            $this->fillLocalizedValues($cms, 'link_rewrite', $command->getLocalizedFriendlyUrl(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedContent()) {
            $this->fillLocalizedValues($cms, 'content', $command->getLocalizedContent(), $propertiesToUpdate);
        }

        if (null !== $command->isIndexedForSearch()) {
            $cms->indexation = $command->isIndexedForSearch();
            $propertiesToUpdate[] = 'indexation';
        }

        if (null !== $command->isDisplayed()) {
            $cms->active = $command->isDisplayed();
            $propertiesToUpdate[] = 'active';
        }

        return $propertiesToUpdate;
    }
}
