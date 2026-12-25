<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
use PrestaShop\PrestaShop\Adapter\Presenter\Object\ObjectPresenter;
use PrestaShop\PrestaShop\Core\Domain\Category\SeoSettings;

/**
 * Class MetaCore.
 */
class MetaCore extends ObjectModel
{
    public $page;
    public $configurable = 1;
    public $title;
    public $description;
    public $url_rewrite;

    /**
     * @see ObjectModel::$definition
     */
    public static $definition = [
        'table' => 'meta',
        'primary' => 'id_meta',
        'multilang' => true,
        'multilang_shop' => true,
        'fields' => [
            'page' => ['type' => self::TYPE_STRING, 'validate' => 'isFileName', 'required' => true, 'size' => 64],
            'configurable' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],

            /* Lang fields */
            'title' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'size' => 128],
            'description' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'size' => 255],
            'url_rewrite' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isLinkRewrite', 'size' => 255],
        ],
    ];

    /**
     * Get pages.
     *
     * @param bool $excludeFilled
     * @param bool|string $addPage
     *
     * @return array
     */
    public static function getPages($excludeFilled = false, $addPage = false)
    {
        $selectedPages = [];
        if (!$files = Tools::scandir(_PS_CORE_DIR_ . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'front' . DIRECTORY_SEPARATOR, 'php', '', true)) {
            throw new PrestaShopException(Context::getContext()->getTranslator()->trans('Cannot scan root directory', [], 'Admin.Notifications.Error'));
        }

        $overrideDir = _PS_CORE_DIR_ . DIRECTORY_SEPARATOR . 'override' . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'front' . DIRECTORY_SEPARATOR;
        if (!is_dir($overrideDir)) {
            $overrideFiles = [];
        } elseif (!$overrideFiles = Tools::scandir($overrideDir, 'php', '', true)) {
            throw new PrestaShopException(Context::getContext()->getTranslator()->trans('Cannot scan "override" directory', [], 'Admin.Notifications.Error'));
        }

        $files = array_values(array_unique(array_merge($files, $overrideFiles)));

        // Exclude pages forbidden
        $exludePages = [
            'category',
            'changecurrency',
            'cms',
            'footer',
            'header',
            'pagination',
            'product',
            'product-sort',
            'statistics',
        ];

        foreach ($files as $file) {
            if (basename($file) != 'index.php' && !in_array(strtolower(str_replace('Controller.php', '', basename($file))), $exludePages)) {
                $className = basename($file, '.php');
                $reflection = class_exists($className) ? new ReflectionClass($className) : false;
                $properties = $reflection ? $reflection->getDefaultProperties() : [];
                if (isset($properties['php_self'])) {
                    $selectedPages[$properties['php_self']] = $properties['php_self'];
                } elseif (preg_match('/^[a-z0-9_.-]*\.php$/i', $file)) {
                    $selectedPages[strtolower(str_replace('Controller.php', '', $file))] = strtolower(str_replace('Controller.php', '', $file));
                } elseif (preg_match('/^([a-z0-9_.-]*\/)?[a-z0-9_.-]*\.php$/i', $file)) {
                    $selectedPages[strtolower(Context::getContext()->getTranslator()->trans('File %2$s (in directory %1$s)', [dirname($file), str_replace('Controller.php', '', basename($file))], 'Admin.Notifications.Error'))] = strtolower(str_replace('Controller.php', '', basename($file)));
                }
            }
        }

        // Add modules controllers to list (this function is cool !)
        foreach (glob(_PS_MODULE_DIR_ . '*/controllers/front/*.php') as $file) {
            $filename = Tools::strtolower(basename($file, '.php'));
            if ($filename == 'index') {
                continue;
            }

            $module = Tools::strtolower(basename(dirname(dirname(dirname($file)))));
            $selectedPages[$module . ' - ' . $filename] = 'module-' . $module . '-' . $filename;
        }

        // Exclude page already filled
        if ($excludeFilled) {
            $metas = Meta::getMetas();
            foreach ($metas as $meta) {
                if (in_array($meta['page'], $selectedPages)) {
                    unset($selectedPages[array_search($meta['page'], $selectedPages)]);
                }
            }
        }
        // Add selected page
        if ($addPage) {
            $name = $addPage;
            if (preg_match('#module-([a-z0-9_-]+)-([a-z0-9]+)$#i', $addPage, $m)) {
                $addPage = $m[1] . ' - ' . $m[2];
            }
            $selectedPages[$addPage] = $name;
            asort($selectedPages);
        }

        return $selectedPages;
    }

    /**
     * Get all Metas.
     *
     * @return array|false|mysqli_result|PDOStatement|resource|null
     */
    public static function getMetas()
    {
        return Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS('SELECT * FROM ' . _DB_PREFIX_ . 'meta ORDER BY page ASC');
    }

    /**
     * Get all metas, but filter by Language.
     *
     * @param int $idLang Language ID
     *
     * @return array|false|mysqli_result|PDOStatement|resource|null
     */
    public static function getMetasByIdLang($idLang)
    {
        return Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS('
		SELECT *
		FROM `' . _DB_PREFIX_ . 'meta` m
		LEFT JOIN `' . _DB_PREFIX_ . 'meta_lang` ml ON m.`id_meta` = ml.`id_meta`
		WHERE ml.`id_lang` = ' . (int) $idLang
            . Shop::addSqlRestrictionOnLang('ml') .
        'ORDER BY page ASC');
    }

    /**
     * Get metas by page.
     *
     * @param string $page
     * @param int $idLang Language ID
     *
     * @return array|bool|object|null
     */
    public static function getMetaByPage($page, $idLang)
    {
        return Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow('
        		SELECT *
        		FROM ' . _DB_PREFIX_ . 'meta m
        		LEFT JOIN ' . _DB_PREFIX_ . 'meta_lang ml ON m.id_meta = ml.id_meta
        		WHERE (
        			m.page = "' . pSQL($page) . '"
        			OR m.page = "' . pSQL(str_replace('-', '', strtolower($page))) . '"
        		)
        		AND ml.id_lang = ' . (int) $idLang . '
		' . Shop::addSqlRestrictionOnLang('ml'));
    }

    /**
     * Get all metas.
     *
     * @param int $idLang
     *
     * @return array|false|mysqli_result|PDOStatement|resource|null
     */
    public static function getAllMeta($idLang)
    {
        return Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS('
		SELECT *
		FROM ' . _DB_PREFIX_ . 'meta m
		LEFT JOIN ' . _DB_PREFIX_ . 'meta_lang ml ON m.id_meta = ml.id_meta
		AND ml.id_lang = ' . (int) $idLang . '
		' . Shop::addSqlRestrictionOnLang('ml'));
    }

    /**
     * Updates the current Meta in the database.
     *
     * @param bool $nullValues Whether we want to use NULL values instead of empty quotes values
     *
     * @return bool Indicates whether the Meta has been successfully updated
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function update($nullValues = false)
    {
        if (!parent::update($nullValues)) {
            return false;
        }

        return Tools::generateHtaccess();
    }

    /**
     * Deletes current Meta from the database.
     *
     * @return bool `true` if delete was successful
     *
     * @throws PrestaShopException
     */
    public function delete()
    {
        if (!parent::delete()) {
            return false;
        }

        return Tools::generateHtaccess();
    }

    /**
     * Delete selection.
     *
     * @param array $selection
     *
     * @return bool
     */
    public function deleteSelection(array $selection)
    {
        $result = true;
        foreach ($selection as $id) {
            $this->id = (int) $id;
            $result = $result && $this->delete();
        }

        return $result && Tools::generateHtaccess();
    }

    /**
     * Get equivalent URL rewrite.
     *
     * @param int $newIdLang
     * @param int $idLang
     * @param string $urlRewrite
     *
     * @return false|string|null
     */
    public static function getEquivalentUrlRewrite($newIdLang, $idLang, $urlRewrite)
    {
        return Db::getInstance()->getValue('
		SELECT url_rewrite
		FROM `' . _DB_PREFIX_ . 'meta_lang`
		WHERE id_meta = (
			SELECT id_meta
			FROM `' . _DB_PREFIX_ . 'meta_lang`
			WHERE url_rewrite = \'' . pSQL($urlRewrite) . '\' AND id_lang = ' . (int) $idLang . '
			AND id_shop = ' . Context::getContext()->shop->id . '
		)
		AND id_lang = ' . (int) $newIdLang . '
		AND id_shop = ' . Context::getContext()->shop->id);
    }

    /**
     * Get meta tags.
     */
    public static function getMetaTags($idLang, $pageName, $title = '')
    {
        if (Configuration::get('PS_SHOP_ENABLE') || Tools::isAllowedToBypassMaintenance()) {
            if ($pageName == 'product' && ($idProduct = Tools::getValue('id_product'))) {
                return Meta::getProductMetas($idProduct, $idLang, $pageName);
            } elseif ($pageName == 'category' && ($idCategory = Tools::getValue('id_category'))) {
                return Meta::getCategoryMetas($idCategory, $idLang, $pageName, $title);
            } elseif ($pageName == 'manufacturer' && ($idManufacturer = Tools::getValue('id_manufacturer'))) {
                return Meta::getManufacturerMetas($idManufacturer, $idLang, $pageName);
            } elseif ($pageName == 'supplier' && ($idSupplier = Tools::getValue('id_supplier'))) {
                return Meta::getSupplierMetas($idSupplier, $idLang, $pageName);
            } elseif ($pageName == 'cms' && ($idCms = Tools::getValue('id_cms'))) {
                return Meta::getCmsMetas($idCms, $idLang, $pageName);
            } elseif ($pageName == 'cms' && ($idCmsCategory = Tools::getValue('id_cms_category'))) {
                return Meta::getCmsCategoryMetas($idCmsCategory, $idLang, $pageName);
            }
        }

        return Meta::getHomeMetas($idLang, $pageName);
    }

    /**
     * Get meta tags for a given page.
     *
     * @param int $idLang Language ID
     * @param string $pageName Page name
     *
     * @return array Meta tags
     */
    public static function getHomeMetas($idLang, $pageName)
    {
        $metas = Meta::getMetaByPage($pageName, $idLang);
        $ret['meta_title'] = (isset($metas['title']) && $metas['title']) ? $metas['title'] : Configuration::get('PS_SHOP_NAME');
        $ret['meta_description'] = (isset($metas['description']) && $metas['description']) ? $metas['description'] : '';
        $ret = Meta::completeMetaTags($ret, $ret['meta_title']);

        return $ret;
    }

    /**
     * Get product meta tags.
     *
     * @param int $idProduct
     * @param int $idLang
     * @param string $pageName
     *
     * @return array
     */
    public static function getProductMetas($idProduct, $idLang, $pageName)
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getProductMetas' . (int) $idProduct . '-' . (int) $idLang;
        if (!Cache::isStored($cacheId)) {
            // Check if the product exists and is active, if yes, process the meta, if not, load home metas as a fallback.
            $product = new Product($idProduct, false, $idLang);
            if (Validate::isLoadedObject($product) && $product->active) {
                $row = Meta::getPresentedObject($product);

                // Use the short description as meta description fallback.
                if (empty($row['meta_description'])) {
                    $row['meta_description'] = Meta::getMetaDescriptionFallback($row['description_short']);
                }

                $result = Meta::completeMetaTags($row, $row['name']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    /**
     * Get category meta tags.
     *
     * @param int $idCategory
     * @param int $idLang
     * @param string $pageName
     * @param string $title
     *
     * @return array
     */
    public static function getCategoryMetas($idCategory, $idLang, $pageName, $title = '')
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getCategoryMetas' . (int) $idCategory . '-' . (int) $idLang . '-' . md5((string) $title);
        if (!Cache::isStored($cacheId)) {
            // Check if the category exists and is loaded, if yes, process the meta, if not, load home metas as a fallback.
            $category = new Category($idCategory, $idLang);
            if (Validate::isLoadedObject($category)) {
                $row = Meta::getPresentedObject($category);

                // Use the category description as meta description fallback.
                if (empty($row['meta_description'])) {
                    $row['meta_description'] = Meta::getMetaDescriptionFallback($row['description']);
                }

                // Prefer the provided title, otherwise use the category meta title or name.
                if (is_string($title) && $title !== '') {
                    $row['meta_title'] = $title;
                } else {
                    $row['meta_title'] = $row['meta_title'] ?: $row['name'];
                }

                $result = Meta::completeMetaTags($row, $row['name']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    /**
     * Get manufacturer meta tags.
     *
     * @param int $idManufacturer
     * @param int $idLang
     * @param string $pageName
     *
     * @return array
     */
    public static function getManufacturerMetas($idManufacturer, $idLang, $pageName)
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getManufacturerMetas' . (int) $idManufacturer . '-' . (int) $idLang;
        if (!Cache::isStored($cacheId)) {
            // Check if the manufacturer exists and is loaded, if yes, process the meta, if not, load home metas as a fallback.
            $manufacturer = new Manufacturer($idManufacturer, $idLang);
            if (Validate::isLoadedObject($manufacturer)) {
                $row = Meta::getPresentedObject($manufacturer);

                // Use the manufacturer short description as meta description fallback.
                if (empty($row['meta_description'])) {
                    $row['meta_description'] = Meta::getMetaDescriptionFallback($row['short_description']);
                }

                $result = Meta::completeMetaTags($row, $row['name']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    /**
     * Get supplier meta tags.
     *
     * @param int $idSupplier
     * @param int $idLang
     * @param string $pageName
     *
     * @return array
     */
    public static function getSupplierMetas($idSupplier, $idLang, $pageName)
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getSupplierMetas' . (int) $idSupplier . '-' . (int) $idLang;
        if (!Cache::isStored($cacheId)) {
            // Check if the supplier exists and is loaded, if yes, process the meta, if not, load home metas as a fallback.
            $supplier = new Supplier($idSupplier, $idLang);
            if (Validate::isLoadedObject($supplier)) {
                $row = Meta::getPresentedObject($supplier);

                // Use the supplier description as meta description fallback.
                if (empty($row['meta_description'])) {
                    $row['meta_description'] = Meta::getMetaDescriptionFallback($row['description']);
                }

                $result = Meta::completeMetaTags($row, $row['name']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    /**
     * Get CMS meta tags.
     *
     * @param int $idCms
     * @param int $idLang
     * @param string $pageName
     *
     * @return array
     */
    public static function getCmsMetas($idCms, $idLang, $pageName)
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getCmsMetas' . (int) $idCms . '-' . (int) $idLang;
        if (!Cache::isStored($cacheId)) {
            // Check if the CMS page exists and is loaded, if yes, process the meta, if not, load home metas as a fallback.
            $cms = new CMS($idCms, $idLang);
            if (Validate::isLoadedObject($cms)) {
                $row = Meta::getPresentedObject($cms);
                /*
                 * The CMS page fields are historically misnamed - somebody made a solid mess.
                 * Against what you might think, meta_title stores the page name - the visible one.
                 * While head_seo_title stores the actual meta title used in the page head.
                 */
                $row['meta_title'] = !empty($row['head_seo_title']) ? $row['head_seo_title'] : $row['meta_title'];

                $result = Meta::completeMetaTags($row, $row['meta_title']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    /**
     * Get CMS category meta tags.
     *
     * @param int $idCmsCategory
     * @param int $idLang
     * @param string $pageName
     *
     * @return array
     */
    public static function getCmsCategoryMetas($idCmsCategory, $idLang, $pageName)
    {
        // Get cache key and check if the result is already cached.
        $cacheId = 'Meta::getCmsCategoryMetas' . (int) $idCmsCategory . '-' . (int) $idLang;
        if (!Cache::isStored($cacheId)) {
            // Check if the CMS category exists and is loaded, if yes, process the meta, if not, load home metas as a fallback.
            $cmsCategory = new CMSCategory($idCmsCategory, $idLang);
            if (Validate::isLoadedObject($cmsCategory)) {
                $row = Meta::getPresentedObject($cmsCategory);
                $result = Meta::completeMetaTags($row, $row['name']);
            } else {
                $result = Meta::getHomeMetas($idLang, $pageName);
            }
            Cache::store($cacheId, $result);

            return $result;
        }

        return Cache::retrieve($cacheId);
    }

    public static function completeMetaTags($metaTags, $defaultValue, ?Context $context = null)
    {
        if (!$context) {
            $context = Context::getContext();
        }

        if (empty($metaTags['meta_title'])) {
            $metaTags['meta_title'] = $defaultValue;
        }

        if (!empty($context->controller) && method_exists($context->controller, 'getTemplateVarPagination')) {
            $metaTags['meta_title'] = Meta::paginateTitle($metaTags['meta_title']);
        }

        return $metaTags;
    }

    /**
     * Append the listing page number to the meta title.
     *
     * The suffix is a front-office wording, so a merchant can replace the
     * default "(4)" with another format, for example "- page 4".
     *
     * @param string $title
     *
     * @return string
     */
    public static function paginateTitle(string $title): string
    {
        $page_num = (int) Tools::getValue('page');
        if ($page_num > 1) {
            $title .= ' ' . Context::getContext()->getTranslator()->trans(
                '(%page%)',
                ['%page%' => $page_num],
                'Shop.Theme.Catalog'
            );
        }

        return $title;
    }

    /**
     * Get presented version of an object.
     *
     * @param ObjectModel $object
     *
     * @return array
     */
    protected static function getPresentedObject($object)
    {
        $objectPresenter = new ObjectPresenter();

        return $objectPresenter->present($object);
    }

    /**
     * Convert HTML content to a plain text meta description fallback and trim it to the SEO field limit.
     *
     * @param string $description
     *
     * @return string
     */
    protected static function getMetaDescriptionFallback(string $description): string
    {
        // Convert HTML descriptions to readable text before trimming them for the meta description field.
        $description = Tools::htmlToText($description);

        return mb_substr($description, 0, SeoSettings::MAX_DESCRIPTION_LENGTH);
    }
}
