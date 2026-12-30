<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Category\CommandHandler;

use Category;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditRootCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\CommandHandler\EditRootCategoryHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotEditCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotEditRootCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;
use PrestaShopDatabaseException;
use PrestaShopException;

/**
 * Class EditRootCategoryHandler.
 */
#[AsCommandHandler]
final class EditRootCategoryHandler extends AbstractEditCategoryHandler implements EditRootCategoryHandlerInterface
{
    use LocalizedObjectModelTrait;

    /**
     * {@inheritdoc}
     *
     * @param EditRootCategoryCommand $command
     *
     * @throws CannotEditCategoryException
     * @throws CannotEditRootCategoryException
     * @throws CategoryException
     * @throws CategoryNotFoundException
     */
    public function handle(EditRootCategoryCommand $command)
    {
        $category = new Category($command->getCategoryId()->getValue());

        if (!$category->id) {
            throw new CategoryNotFoundException($command->getCategoryId(), sprintf('Category with id "%s" cannot be found.', $command->getCategoryId()->getValue()));
        }

        if ($category->isRootCategory()) {
            throw new CannotEditRootCategoryException();
        }

        $this->updateRootCategoryFromCommandData($category, $command);

        $this->categoryImageUploader->uploadImages(
            $command->getCategoryId(),
            $command->getCoverImage(),
            $command->getThumbnailImage()
        );
    }

    /**
     * @param Category $category
     * @param EditRootCategoryCommand $command
     *
     * @throws CannotEditCategoryException
     * @throws CategoryException
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    private function updateRootCategoryFromCommandData(Category $category, EditRootCategoryCommand $command)
    {
        // These fields are computed by Category::update()
        $propertiesToUpdate = ['level_depth', 'is_root_category'];

        if (null !== $command->isActive()) {
            $category->active = $command->isActive();
            $propertiesToUpdate[] = 'active';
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

        if ($command->getAssociatedShopIds()) {
            $this->associateWithShops($category, $command->getAssociatedShopIds());
        }

        if (false === $category->validateFields(false)) {
            throw new CategoryException('Invalid data for updating root category.');
        }

        if (false === $category->validateFieldsLang(false)) {
            throw new CategoryException('Invalid language data for updating root category.');
        }

        $this->categoryRepository->partialUpdate($category, $propertiesToUpdate);
    }
}
