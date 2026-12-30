<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\CMS\PageCategory\CommandHandler;

use CMSCategory;
use PrestaShop\PrestaShop\Adapter\CMS\PageCategory\Repository\CmsPageCategoryRepository;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\EditCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\CommandHandler\EditCmsPageCategoryHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShopException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Edits cms page category.
 */
#[AsCommandHandler]
final class EditCmsPageCategoryHandler extends AbstractCmsPageCategoryHandler implements EditCmsPageCategoryHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        ValidatorInterface $validator,
        private readonly CmsPageCategoryRepository $cmsPageCategoryRepository,
    ) {
        parent::__construct($validator);
    }

    /**
     * {@inheritdoc}
     *
     * @throws CmsPageCategoryException
     */
    public function handle(EditCmsPageCategoryCommand $command)
    {
        $cmsPageCategory = $this->cmsPageCategoryRepository->get($command->getCmsPageCategoryId());

        try {
            // This field is computed by CMSCategory::update()
            $propertiesToUpdate = ['level_depth'];

            if (null !== $command->getLocalisedName()) {
                if (!$this->assertHasDefaultLanguage($command->getLocalisedName())) {
                    throw new CmsPageCategoryConstraintException('Missing name in default language', CmsPageCategoryConstraintException::MISSING_DEFAULT_LANGUAGE_FOR_NAME);
                }
                $this->fillLocalizedValues($cmsPageCategory, 'name', $command->getLocalisedName(), $propertiesToUpdate);
            }

            if (null !== $command->isDisplayed()) {
                $cmsPageCategory->active = $command->isDisplayed();
                $propertiesToUpdate[] = 'active';
            }

            if (null !== $command->getParentId()) {
                $this->assertParentCategoryExists($command->getParentId());
                $this->assertCmsCategoryCanBeMovedToParent(
                    $command->getCmsPageCategoryId()->getValue(),
                    $command->getParentId()->getValue()
                );
                $cmsPageCategory->id_parent = $command->getParentId()->getValue();
                $propertiesToUpdate[] = 'id_parent';
            }

            if (null !== $command->getLocalisedDescription()) {
                $this->assertDescriptionContainsCleanHtml($command->getLocalisedDescription());
                $this->fillLocalizedValues($cmsPageCategory, 'description', $command->getLocalisedDescription(), $propertiesToUpdate);
            }

            if (null !== $command->getLocalisedMetaTitle()) {
                $this->fillLocalizedValues($cmsPageCategory, 'meta_title', $command->getLocalisedMetaTitle(), $propertiesToUpdate);
            }

            if (null !== $command->getLocalisedMetaDescription()) {
                $this->fillLocalizedValues($cmsPageCategory, 'meta_description', $command->getLocalisedMetaDescription(), $propertiesToUpdate);
            }

            if (null !== $command->getLocalisedFriendlyUrl()) {
                if (!$this->assertHasDefaultLanguage($command->getLocalisedFriendlyUrl())) {
                    throw new CmsPageCategoryConstraintException('Missing friendly url in default language', CmsPageCategoryConstraintException::MISSING_DEFAULT_LANGUAGE_FOR_FRIENDLY_URL);
                }
                $this->assertIsValidLinkRewrite($command->getLocalisedFriendlyUrl());

                $this->fillLocalizedValues($cmsPageCategory, 'link_rewrite', $command->getLocalisedFriendlyUrl(), $propertiesToUpdate);
            }

            $this->cmsPageCategoryRepository->partialUpdate($cmsPageCategory, $propertiesToUpdate);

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
