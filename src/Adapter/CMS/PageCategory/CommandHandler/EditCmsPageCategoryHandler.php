<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\CMS\PageCategory\CommandHandler;

use CMSCategory;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\EditCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\CommandHandler\EditCmsPageCategoryHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CannotUpdateCmsPageCategoryException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryNotFoundException;
use PrestaShopException;

/**
 * Edits cms page category.
 */
#[AsCommandHandler]
final class EditCmsPageCategoryHandler extends AbstractCmsPageCategoryHandler implements EditCmsPageCategoryHandlerInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws CmsPageCategoryException
     */
    public function handle(EditCmsPageCategoryCommand $command)
    {
        try {
            $cmsPageCategory = new CMSCategory($command->getCmsPageCategoryId()->getValue());

            if (0 >= $cmsPageCategory->id) {
                throw new CmsPageCategoryNotFoundException(sprintf('Unable to find cms page category with id "%s"', $cmsPageCategory->id));
            }

            // This field is computed by CMSCategory::update()
            $fieldsToUpdate = ['level_depth' => true];

            if (null !== $command->getLocalisedName()) {
                if (!$this->assertHasDefaultLanguage($command->getLocalisedName())) {
                    throw new CmsPageCategoryConstraintException('Missing name in default language', CmsPageCategoryConstraintException::MISSING_DEFAULT_LANGUAGE_FOR_NAME);
                }
                $this->fillLocalizedField($cmsPageCategory, 'name', $command->getLocalisedName(), $fieldsToUpdate);
            }

            if (null !== $command->isDisplayed()) {
                $cmsPageCategory->active = $command->isDisplayed();
                $fieldsToUpdate['active'] = true;
            }

            if (null !== $command->getParentId()) {
                $this->assertParentCategoryExists($command->getParentId());
                $this->assertCmsCategoryCanBeMovedToParent(
                    $command->getCmsPageCategoryId()->getValue(),
                    $command->getParentId()->getValue()
                );
                $cmsPageCategory->id_parent = $command->getParentId()->getValue();
                $fieldsToUpdate['id_parent'] = true;
            }

            if (null !== $command->getLocalisedDescription()) {
                $this->assertDescriptionContainsCleanHtml($command->getLocalisedDescription());
                $this->fillLocalizedField($cmsPageCategory, 'description', $command->getLocalisedDescription(), $fieldsToUpdate);
            }

            if (null !== $command->getLocalisedMetaTitle()) {
                $this->fillLocalizedField($cmsPageCategory, 'meta_title', $command->getLocalisedMetaTitle(), $fieldsToUpdate);
            }

            if (null !== $command->getLocalisedMetaDescription()) {
                $this->fillLocalizedField($cmsPageCategory, 'meta_description', $command->getLocalisedMetaDescription(), $fieldsToUpdate);
            }

            if (null !== $command->getLocalisedFriendlyUrl()) {
                if (!$this->assertHasDefaultLanguage($command->getLocalisedFriendlyUrl())) {
                    throw new CmsPageCategoryConstraintException('Missing friendly url in default language', CmsPageCategoryConstraintException::MISSING_DEFAULT_LANGUAGE_FOR_FRIENDLY_URL);
                }
                $this->assertIsValidLinkRewrite($command->getLocalisedFriendlyUrl());

                $this->fillLocalizedField($cmsPageCategory, 'link_rewrite', $command->getLocalisedFriendlyUrl(), $fieldsToUpdate);
            }

            $cmsPageCategory->setFieldsToUpdate($fieldsToUpdate);
            if (false === $cmsPageCategory->update()) {
                throw new CannotUpdateCmsPageCategoryException('Failed to update cms page category');
            }

            if (null !== $command->getShopAssociation()) {
                $this->associateWithShops($cmsPageCategory, $command->getShopAssociation());
            }
        } catch (PrestaShopException $exception) {
            throw new CmsPageCategoryException('An unexpected error occurred when updating cms page category', 0, $exception);
        }
    }

    /**
     * Adds if the current category is not being moved to the same category or its own child.
     *
     * @param int $cmsCategoryId
     * @param int $cmsCategoryParentId
     *
     * @throws CmsPageCategoryConstraintException
     */
    private function assertCmsCategoryCanBeMovedToParent($cmsCategoryId, $cmsCategoryParentId)
    {
        if (!CMSCategory::checkBeforeMove($cmsCategoryId, $cmsCategoryParentId)) {
            throw new CmsPageCategoryConstraintException(sprintf('Unable to move cms category "%s" to parent category "%s"', $cmsCategoryId, $cmsCategoryParentId), CmsPageCategoryConstraintException::CANNOT_MOVE_CATEGORY_TO_PARENT);
        }
    }
}
