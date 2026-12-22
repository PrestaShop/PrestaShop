<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\CMS\Page\CommandHandler;

use CMS;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\EditCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\CommandHandler\EditCmsPageHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CannotEditCmsPageException;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CmsPageException;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CmsPageNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShopException;

/**
 * Edits cms page
 */
#[AsCommandHandler]
final class EditCmsPageHandler extends AbstractCmsPageHandler implements EditCmsPageHandlerInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws CmsPageException
     * @throws CmsPageCategoryException
     */
    public function handle(EditCmsPageCommand $command)
    {
        $cms = $this->createCmsFromCommand($command);

        try {
            if (false === $cms->validateFields(false) || false === $cms->validateFieldsLang(false)) {
                throw new CmsPageException('Cms page contains invalid field values');
            }
            if (false === $cms->update()) {
                throw new CannotEditCmsPageException(sprintf('Failed to update cms page with id %s', $command->getCmsPageId()->getValue()));
            }
            if (null !== $command->getShopAssociation()) {
                $this->associateWithShops($cms, $command->getShopAssociation());
            }
        } catch (PrestaShopException $e) {
            throw new CmsPageException(sprintf('An unexpected error occurred when editing cms page with id %s', $command->getCmsPageId()->getValue()), 0, $e);
        }
    }

    /**
     * @param EditCmsPageCommand $command
     *
     * @return CMS
     *
     * @throws CmsPageException
     * @throws CmsPageNotFoundException
     * @throws CmsPageCategoryException
     */
    private function createCmsFromCommand(EditCmsPageCommand $command)
    {
        $cms = $this->getCmsPageIfExistsById($command->getCmsPageId()->getValue());
        $fieldsToUpdate = [];

        if (null !== $command->getCmsPageCategoryId()) {
            $this->assertCmsCategoryExists($command->getCmsPageCategoryId()->getValue());

            $cms->id_cms_category = $command->getCmsPageCategoryId()->getValue();
            $fieldsToUpdate['id_cms_category'] = true;
        }

        if (null !== $command->getLocalizedTitle()) {
            $this->fillLocalizedField($cms, 'meta_title', $command->getLocalizedTitle(), $fieldsToUpdate);
        }

        if (null !== $command->getLocalizedMetaTitle()) {
            $this->fillLocalizedField($cms, 'head_seo_title', $command->getLocalizedMetaTitle(), $fieldsToUpdate);
        }

        if (null !== $command->getLocalizedMetaDescription()) {
            $this->fillLocalizedField($cms, 'meta_description', $command->getLocalizedMetaDescription(), $fieldsToUpdate);
        }

        if (null !== $command->getLocalizedFriendlyUrl()) {
            $this->fillLocalizedField($cms, 'link_rewrite', $command->getLocalizedFriendlyUrl(), $fieldsToUpdate);
        }

        if (null !== $command->getLocalizedContent()) {
            $this->fillLocalizedField($cms, 'content', $command->getLocalizedContent(), $fieldsToUpdate);
        }

        if (null !== $command->isIndexedForSearch()) {
            $cms->indexation = $command->isIndexedForSearch();
            $fieldsToUpdate['indexation'] = true;
        }

        if (null !== $command->isDisplayed()) {
            $cms->active = $command->isDisplayed();
            $fieldsToUpdate['active'] = true;
        }

        $cms->setFieldsToUpdate($fieldsToUpdate);

        return $cms;
    }
}
