<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
use PrestaShop\PrestaShop\Adapter\Category\CategoryProductSearchProvider;
use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\Category\CategoryLazyArray;
use PrestaShop\PrestaShop\Adapter\Presenter\Category\CategoryPresenter;
use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\RedirectType;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;

class CategoryControllerCore extends ProductListingFrontController
{
    /** @var string Internal controller name */
    public $php_self = 'category';

    /**
     * @var bool If set to false, customer cannot view the current category
     *
     * @deprecated since 9.2.0 and will be removed in 10.0.0, the variable is not used anymore
     */
    public $customer_access = true;

    /** @var bool */
    protected $notFound = false;

    /**
     * @var Category
     */
    protected $category;

    /** @var CategoryPresenter */
    protected $categoryPresenter;

    public function canonicalRedirection(string $canonicalURL = ''): void
    {
        if (Validate::isLoadedObject($this->category)) {
            parent::canonicalRedirection($this->context->link->getCategoryLink($this->category));
        }
    }

    /**
     * Returns canonical URL for current category
     *
     * @return string
     */
    public function getCanonicalURL(): string
    {
        if (!Validate::isLoadedObject($this->category)) {
            return '';
        }

        return $this->buildPaginatedUrl($this->context->link->getCategoryLink($this->category));
    }

    /**
     * Initializes category controller.
     *
     * @see FrontController::init()
     *
     * @throws PrestaShopException
     */
    public function init(): void
    {
        // Get proper IDs
        $id_category = (int) Tools::getValue('id_category');

        // Try to load category object
        $this->category = new Category($id_category, $this->context->language->id);

        /*
         * Call of parent::init() must be here, after initializing the category. Inside FrontController class
         * there is a call to canonical redirection logic, that needs proper category data for it to work.
         * If you move this to the top of init() method, the redirection will stop working.
         */
        parent::init();

        // Show a 404 for a missing category or the virtual root of the entire catalog (normally ID 1).
        // Watch out - the controller goes on, always validate $this->category.
        if (!Validate::isLoadedObject($this->category) || $this->category->isRootCategory()) {
            Hook::exec('actionNotFound');
            header('HTTP/1.1 404 Not Found');
            header('Status: 404 Not Found');
            $this->errors[] = $this->trans('This category is no longer available.', [], 'Shop.Notifications.Error');
            $this->setTemplate('errors/404');
            $this->notFound = true;

            return;
        }

        // If this category is not active or not related to current shop in multistore context,
        // we treat it as not available. We will either redirect away or show error, depending
        // on settings of the category.
        if (!$this->category->active || !$this->category->existsInShop($this->context->shop->id)) {
            // If category should redirect and we don't know where, we take the closest parent
            if (!$this->category->id_type_redirected && in_array($this->category->redirect_type, [RedirectType::TYPE_PERMANENT, RedirectType::TYPE_TEMPORARY])) {
                $this->category->id_type_redirected = $this->getCategoryToRedirectTo();

                if ($this->category->id_type_redirected === null) {
                    $this->category->redirect_type = RedirectType::TYPE_NOT_FOUND;
                }
            }

            // Now, we do as configured in "Redirection when not displayed" field on the category
            switch ($this->category->redirect_type) {
                case RedirectType::TYPE_PERMANENT:
                    header('HTTP/1.1 301 Moved Permanently');
                    header('Location: ' . $this->context->link->getCategoryLink($this->category->id_type_redirected));
                    exit;
                case RedirectType::TYPE_TEMPORARY:
                    header('HTTP/1.1 302 Moved Temporarily');
                    header('Cache-Control: no-cache');
                    header('Location: ' . $this->context->link->getCategoryLink($this->category->id_type_redirected));
                    exit;
                case RedirectType::TYPE_GONE:
                    header('HTTP/1.1 410 Gone');
                    header('Status: 410 Gone');
                    $this->errors[] = $this->trans('This category is no longer available.', [], 'Shop.Notifications.Error');
                    $this->setTemplate('errors/410');
                    $this->notFound = true;

                    break;
                case RedirectType::TYPE_NOT_FOUND:
                default:
                    header('HTTP/1.1 404 Not Found');
                    header('Status: 404 Not Found');
                    $this->errors[] = $this->trans('This category is no longer available.', [], 'Shop.Notifications.Error');
                    $this->setTemplate('errors/404');
                    $this->notFound = true;

                    break;
            }

            return;
        }

        // And one last check, we need to validate if current customer is a member
        // of at least one group allowed to view this category.
        if (!$this->category->checkAccess($this->context->customer->id)) {
            header('HTTP/1.1 403 Forbidden');
            header('Status: 403 Forbidden');
            $this->errors[] = $this->trans('You do not have access to this category.', [], 'Shop.Notifications.Error');
            $this->setTemplate('errors/forbidden');

            return;
        }

        // Initialize presenter, we will use it for all cases
        $this->categoryPresenter = new CategoryPresenter($this->context->link);

        $this->context->smarty->assign([
            'category' => $this->getTemplateVarCategory(),
            'subcategories' => $this->getTemplateVarSubCategories(),
        ]);
    }

    /**
     * Assign template vars related to page content.
     *
     * @see FrontController::initContent()
     */
    public function initContent(): void
    {
        parent::initContent();

        // Skip product listing for error pages or when access is denied
        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            return;
        }

        $this->doProductSearch(
            'catalog/listing/category',
            [
                'entity' => 'category',
                'id' => $this->category->id,
            ]
        );
    }

    /**
     * overrides layout if category is not visible.
     *
     * @return bool|string
     */
    public function getLayout(): bool|string
    {
        // Use the error layout for error pages or when access is denied
        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            return $this->context->shop->theme->getLayoutRelativePathForPage('error');
        }

        return parent::getLayout();
    }

    protected function getAjaxProductSearchVariables(): array
    {
        // Basic data with rendered products, facets, active filters etc.
        $data = parent::getAjaxProductSearchVariables();

        // Extra data for category pages, so we can dynamically update also these parts
        $rendered_category_header = $this->render('catalog/_partials/category-header', ['listing' => $data]);
        $data['rendered_products_header'] = $rendered_category_header;
        $rendered_category_footer = $this->render('catalog/_partials/category-footer', ['listing' => $data]);
        $data['rendered_products_footer'] = $rendered_category_footer;

        return $data;
    }

    /**
     * Gets the product search query for the controller. This is a set of information that
     * a filtering module or the default provider will use to fetch our products.
     *
     * @return ProductSearchQuery
     *
     * @throws PrestaShop\PrestaShop\Core\Product\Search\Exception\InvalidSortOrderDirectionException
     */
    protected function getProductSearchQuery(): ProductSearchQuery
    {
        $query = new ProductSearchQuery();
        $query
            ->setQueryType('category')
            ->setIdCategory($this->category->id)
            ->setSortOrder(new SortOrder('product', Tools::getProductsOrder('by'), Tools::getProductsOrder('way')));

        return $query;
    }

    /**
     * Default product search provider used if no filtering module stood up for the job
     *
     * @return CategoryProductSearchProvider
     */
    protected function getDefaultProductSearchProvider(): CategoryProductSearchProvider
    {
        return new CategoryProductSearchProvider(
            $this->getTranslator(),
            $this->category
        );
    }

    protected function getTemplateVarCategory(): CategoryLazyArray
    {
        $categoryVar = $this->categoryPresenter->present(
            $this->category,
            $this->context->language
        );

        $filteredCategory = Hook::exec(
            'filterCategoryContent',
            ['object' => $categoryVar],
            $id_module = null,
            $array_return = false,
            $check_exceptions = true,
            $use_push = false,
            $id_shop = null,
            $chain = true
        );
        if (!empty($filteredCategory['object'])) {
            $categoryVar = $filteredCategory['object'];
        }

        return $categoryVar;
    }

    protected function getTemplateVarSubCategories(): array
    {
        $subcategories = $this->category->getSubCategories($this->context->language->id);

        foreach ($subcategories as &$subcategory) {
            $subcategory = $this->categoryPresenter->present(
                $subcategory,
                $this->context->language
            );
        }

        return $subcategories;
    }

    /**
     * @deprecated since 9.0.0 and will be removed in 10.0.0
     */
    protected function getImage(Category $object, int $id_image)
    {
        $retriever = new ImageRetriever(
            $this->context->link
        );

        return $retriever->getImage($object, $id_image);
    }

    public function getBreadcrumbLinks(): array
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        // No breadcrumbs for error pages
        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            return $breadcrumb;
        }

        foreach ($this->category->getAllParents() as $category) {
            /** @var Category $category */
            // Watch out: despite their similar names, these checks exclude two different categories from the breadcrumb.
            // isRootCategory() checks for the virtual root of the entire catalog (id_parent = 0, usually ID 1).
            // The is_root_category flag marks a shop's Home category (usually ID 2 for the default shop).
            if (!$category->isRootCategory() && !$category->is_root_category && $category->active) {
                $breadcrumb['links'][] = [
                    'title' => $category->name,
                    'url' => $this->context->link->getCategoryLink($category),
                ];
            }
        }

        // Both root checks also apply to the current category: isRootCategory() excludes the virtual catalog root,
        // and is_root_category excludes a shop's Home category. Only active categories appear in the breadcrumb.
        if (!$this->category->isRootCategory() && !$this->category->is_root_category && $this->category->active) {
            $breadcrumb['links'][] = [
                'title' => $this->category->name,
                'url' => $this->context->link->getCategoryLink($this->category),
            ];
        }

        return $breadcrumb;
    }

    /**
     * @return Category
     */
    public function getCategory(): Category
    {
        return $this->category;
    }

    /**
     * Initializes a set of commonly used variables related to the current page, available for use
     * in the template. @see FrontController::assignGeneralPurposeVariables for more information.
     *
     * @return array
     */
    public function getTemplateVarPage(): array
    {
        $page = parent::getTemplateVarPage();

        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            $page['page_name'] = 'pagenotfound';
            $page['body_classes']['pagenotfound'] = true;
            $page['title'] = $this->trans('The page you are looking for was not found.', [], 'Shop.Theme.Global');
        } else {
            $page['body_classes']['category-id-' . $this->category->id] = true;
            $page['body_classes']['category-' . $this->category->name] = true;
            $page['body_classes']['category-id-parent-' . $this->category->id_parent] = true;
            $page['body_classes']['category-depth-level-' . $this->category->level_depth] = true;
        }

        return $page;
    }

    public function getListingLabel(): string
    {
        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            return '';
        }

        return $this->trans(
            'Category: %category_name%',
            ['%category_name%' => $this->category->name],
            'Shop.Theme.Catalog'
        );
    }

    /**
     * Returns a category that we will redirect into, in case we need 301/302 redirect.
     * We will try to get the closest active parent of the current category.
     *
     * @return int|null category ID to redirect to, or null if no active parent category is found
     */
    private function getCategoryToRedirectTo(): ?int
    {
        $categoryToRedirectTo = null;
        foreach ($this->category->getParentsCategories() as $category) {
            /*
             * Or new favourite category is a one that:
             * - Is not the current one
             * - Is active
             * - Is either the first candidate or deeper than the previous one
             */
            if ($category['id_category'] != $this->category->id
                && $category['active'] == 1
                && ($categoryToRedirectTo === null || $category['level_depth'] > $categoryToRedirectTo['level_depth'])
            ) {
                $categoryToRedirectTo = $category;
            }
        }

        return $categoryToRedirectTo !== null
            ? (int) $categoryToRedirectTo['id_category']
            : null;
    }

    /**
     * Generates structured data for this page. We use a custom implementation different from
     * ProductListingFrontController because we need to handle pages where the category cannot be loaded.
     *
     * @return array
     */
    public function getStructuredData(): array
    {
        // No structured data for error pages
        if ($this->notFound || !$this->category->checkAccess($this->context->customer->id)) {
            return FrontController::getStructuredData();
        }

        return parent::getStructuredData();
    }
}
