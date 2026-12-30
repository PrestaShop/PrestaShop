<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Category\CommandHandler;

use Category;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\CommandHandler\EditCategoryHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotEditCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotEditRootCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;

/**
 * Class EditCategoryHandler.
 *
 * @internal
 */
#[AsCommandHandler]
final class EditCategoryHandler extends AbstractEditCategoryHandler implements EditCategoryHandlerInterface
{
    use LocalizedObjectModelTrait;

    /**
     * {@inheritdoc}
     *
     * @throws CategoryNotFoundException
     * @throws CannotEditRootCategoryException
     */
    public function handle(EditCategoryCommand $command)
    {
        $category = new Category($command->getCategoryId()->getValue());

        if (!$category->id) {
            throw new CategoryNotFoundException($command->getCategoryId(), sprintf('Category with id "%s" cannot be found.', $command->getCategoryId()->getValue()));
        }

        if ($category->isRootCategory()) {
            throw new CannotEditRootCategoryException();
        }

        $this->updateCategoryFromCommandData($category, $command);

        $this->categoryImageUploader->uploadImages(
            $command->getCategoryId(),
            $command->getCoverImage(),
            $command->getThumbnailImage()
        );
    }

    /**
     * Updates legacy object model with data from command
     *
     * @param Category $category
     * @param EditCategoryCommand $command
     *
     * @throws CannotEditCategoryException
     */
    private function updateCategoryFromCommandData(Category $category, EditCategoryCommand $command)
    {
        // These fields are computed by Category::update()
        $propertiesToUpdate = ['level_depth', 'is_root_category'];

        if (null !== $command->isActive()) {
            $category->active = $command->isActive();
            $propertiesToUpdate[] = 'active';
        }

        if (null !== $command->getParentCategoryId()) {
            $category->id_parent = $command->getParentCategoryId();
            $propertiesToUpdate[] = 'id_parent';
        }

        if (null !== $command->getLocalizedNames()) {
            $this->fillLocalizedValues($category, 'name', $command->getLocalizedNames(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedLinkRewrites()) {
            $this->fillLocalizedValues($category, 'link_rewrite', $command->getLocalizedLinkRewrites(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedDescriptions()) {
            $this->fillLocalizedValues($category, 'description', $command->getLocalizedDescriptions(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedAdditionalDescriptions()) {
            $this->fillLocalizedValues($category, 'additional_description', $command->getLocalizedAdditionalDescriptions(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedMetaTitles()) {
            $this->fillLocalizedValues($category, 'meta_title', $command->getLocalizedMetaTitles(), $propertiesToUpdate);
        }

        if (null !== $command->getLocalizedMetaDescriptions()) {
            $this->fillLocalizedValues($category, 'meta_description', $command->getLocalizedMetaDescriptions(), $propertiesToUpdate);
        }

        if (null !== $command->getAssociatedGroupIds()) {
            $category->groupBox = $command->getAssociatedGroupIds();
        }

        if (null !== $command->getRedirectOption()) {
            $this->fillWithRedirectOption($category, $command->getRedirectOption());
            $propertiesToUpdate[] = 'redirect_type';
            $propertiesToUpdate[] = 'id_type_redirected';
        }

        if (false === $category->validateFields(false)) {
            throw new CannotEditCategoryException('Invalid data for updating category.');
        }

        if (false === $category->validateFieldsLang(false)) {
            throw new CannotEditCategoryException('Invalid language data for updating category.');
        }

        $this->categoryRepository->partialUpdate($category, $propertiesToUpdate);

        if ($command->getAssociatedShopIds()) {
            $this->associateWithShops($category, $command->getAssociatedShopIds());
        }
    }
}
