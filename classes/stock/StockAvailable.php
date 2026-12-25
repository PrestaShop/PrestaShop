<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
use PrestaShop\PrestaShop\Adapter\ServiceLocator;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\StockSettings;

/**
 * Represents quantities available
 * It is either synchronized with Stock or manualy set by the seller.
 */
class StockAvailableCore extends ObjectModel
{
    /** @var int identifier of the current product */
    public $id_product;

    /** @var int identifier of product attribute if necessary */
    public $id_product_attribute;

    /** @var int the shop associated to the current product and corresponding quantity */
    public $id_shop;

    /** @var int the group shop associated to the current product and corresponding quantity */
    public $id_shop_group;

    /** @var int the quantity available for sale */
    public $quantity = 0;

    /**
     * @deprecated since 1.7.8 and will be removed in future version.
     * This property was only relevant to advanced stock management and that feature is not maintained anymore.
     *
     * @var bool determine if the available stock value depends on physical stock
     */
    public $depends_on_stock = false;

    /**
     * Determine if a product is out of stock - it was previously in Product class
     *  - O Deny orders
     *  - 1 Allow orders
     *  - 2 Use global setting
     *
     * @var int
     */
    public $out_of_stock = 0;

    /** @var string the location of the stock for this product / combination */
    public $location = '';

    /**
     * @see ObjectModel::$definition
     */
    public static $definition = [
        'table' => 'stock_available',
        'primary' => 'id_stock_available',
        'fields' => [
            'id_product' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_product_attribute' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_shop_group' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'quantity' => ['type' => self::TYPE_INT, 'validate' => 'isInt', 'required' => true, 'range' => ['min' => StockSettings::INT_32_MAX_NEGATIVE, 'max' => StockSettings::INT_32_MAX_POSITIVE]],
            'depends_on_stock' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool', 'required' => true],
            'out_of_stock' => ['type' => self::TYPE_INT, 'validate' => 'isInt', 'required' => true],
            'location' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 255],
        ],
    ];

    /**
     * @see ObjectModel::$webserviceParameters
     */
    protected $webserviceParameters = [
        'fields' => [
            'id_product' => ['xlink_resource' => 'products'],
            'id_product_attribute' => ['xlink_resource' => 'combinations'],
            'id_shop' => ['xlink_resource' => 'shops'],
            'id_shop_group' => ['xlink_resource' => 'shop_groups'],
        ],
        'hidden_fields' => [
        ],
        'objectMethods' => [
            'add' => 'addWs',
            'update' => 'updateWs',
        ],
    ];

    /**
     * @return bool
     */
    public function updateWs()
    {
        return $this->update();
    }

    public static function getStockAvailableIdByProductId($id_product, $id_product_attribute = null, $id_shop = null)
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }

        $query = new DbQuery();
        $query->select('id_stock_available');
        $query->from('stock_available');
        $query->where('id_product = ' . (int) $id_product);

        if ($id_product_attribute !== null) {
            $query->where('id_product_attribute = ' . (int) $id_product_attribute);
        }

        $query = StockAvailable::addSqlShopRestriction($query, $id_shop);

        return (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue($query);
    }

    /**
     * For a given id_product, synchronizes StockAvailable::quantity with Stock::usable_quantity.
     *
     * @param int $id_product
     *
     * @deprecated Since 9.0 and will be removed in 10.0
     */
    public static function synchronize($id_product, $order_id_shop = null)
    {
        @trigger_error(sprintf(
            '%s is deprecated since 9.0 and will be removed in 10.0.',
            __METHOD__
        ), E_USER_DEPRECATED);

        return true;
    }

    /**
     * For a given id_product, sets if product is available out of stocks.
     *
     * @param int $id_product
     * @param int|bool $out_of_stock Optional false by default
     * @param int|null $id_shop Optional gets context by default
     * @param int $id_product_attribute
     */
    public static function setProductOutOfStock($id_product, $out_of_stock = false, $id_shop = null, $id_product_attribute = 0)
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }

        $existing_id = (int) StockAvailable::getStockAvailableIdByProductId((int) $id_product, (int) $id_product_attribute, $id_shop);

        if ($existing_id > 0) {
            Db::getInstance()->update(
                'stock_available',
                ['out_of_stock' => (int) $out_of_stock],
                'id_product = ' . (int) $id_product .
                (($id_product_attribute) ? ' AND id_product_attribute = ' . (int) $id_product_attribute : '') .
                StockAvailable::addSqlShopRestriction(null, $id_shop)
            );
        } else {
            $params = [
                'out_of_stock' => (int) $out_of_stock,
                'id_product' => (int) $id_product,
                'id_product_attribute' => (int) $id_product_attribute,
            ];

            StockAvailable::addSqlShopParams($params, $id_shop);
            Db::getInstance()->insert('stock_available', $params, false, true, Db::ON_DUPLICATE_KEY);
        }
    }

    /**
     * @param int $id_product
     * @param string $location
     * @param int $id_shop Optional
     * @param int $id_product_attribute Optional
     *
     * @return void
     *
     * @throws PrestaShopDatabaseException
     */
    public static function setLocation($id_product, $location, $id_shop = null, $id_product_attribute = 0)
    {
        if (
            false === Validate::isUnsignedId($id_product)
            || ((false === Validate::isUnsignedId($id_shop)) && (null !== $id_shop))
            || (false === Validate::isUnsignedId($id_product_attribute))
            || (false === Validate::isString($location))
        ) {
            $serializedInputData = [
                'id_product' => $id_product,
                'id_shop' => $id_shop,
                'id_product_attribute' => $id_product_attribute,
                'location' => $location,
            ];

            throw new InvalidArgumentException(sprintf('Could not update location as input data is not valid: %s', json_encode($serializedInputData)));
        }

        $existing_id = StockAvailable::getStockAvailableIdByProductId($id_product, $id_product_attribute, $id_shop);

        if ($existing_id > 0) {
            Db::getInstance()->update(
                'stock_available',
                ['location' => pSQL($location)],
                'id_product = ' . (int) $id_product .
                (($id_product_attribute) ? ' AND id_product_attribute = ' . (int) $id_product_attribute : '') .
                StockAvailable::addSqlShopRestriction(null, $id_shop)
            );
        } else {
            $params = [
                'location' => pSQL($location),
                'id_product' => (int) $id_product,
                'id_product_attribute' => (int) $id_product_attribute,
            ];

            StockAvailable::addSqlShopParams($params, $id_shop);
            Db::getInstance()->insert('stock_available', $params, false, true, Db::ON_DUPLICATE_KEY);
        }
    }

    /**
     * For a given id_product and id_product_attribute, gets its stock available.
     *
     * @param int $id_product
     * @param int $id_product_attribute Optional
     * @param int $id_shop Optional : gets context by default
     *
     * @return int Quantity
     */
    public static function getQuantityAvailableByProduct($id_product = null, $id_product_attribute = null, $id_shop = null)
    {
        $quantity = Hook::exec(
            'actionOverrideQuantityAvailableByProduct',
            [
                'id_product' => $id_product,
                'id_product_attribute' => $id_product_attribute,
                'id_shop' => $id_shop,
            ],
            null,
            false,
            true,
            false,
            null,
            true
        );

        if (is_int($quantity)) {
            return $quantity;
        }

        // if null, it's a product without attributes
        if ($id_product_attribute === null) {
            $id_product_attribute = 0;
        }

        $key = 'StockAvailable::getQuantityAvailableByProduct_' . (int) $id_product . '-' . (int) $id_product_attribute . '-' . (int) $id_shop;
        if (!Cache::isStored($key)) {
            $query = new DbQuery();
            $query->select('SUM(quantity)');
            $query->from('stock_available');

            // if null, it's a product without attributes
            if ($id_product !== null) {
                $query->where('id_product = ' . (int) $id_product);
            }

            $query->where('id_product_attribute = ' . (int) $id_product_attribute);
            $query = StockAvailable::addSqlShopRestriction($query, $id_shop);
            $result = (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue($query);
            Cache::store($key, $result);

            return $result;
        }

        return Cache::retrieve($key);
    }

    /**
     * Loads in one query, for the context shop, the quantities getQuantityAvailableByProduct() returns
     * for the given product and combination pairs, when they are not loaded yet.
     *
     * @param array<int, array{0: int|string, 1: int|string|null}> $productAttributePairs [id_product, id_product_attribute]
     */
    public static function prefetchQuantityAvailableByProducts(array $productAttributePairs): void
    {
        // A module answering one of these hooks replaces the stock read, which would leave the prefetched values unused.
        if (
            Hook::getHookModuleExecList('actionOverrideQuantityAvailableByProduct')
            || Hook::getHookModuleExecList('actionOverrideProductQuantity')
        ) {
            return;
        }

        $pairsToLoad = [];
        foreach ($productAttributePairs as [$idProduct, $idProductAttribute]) {
            // Same key as getQuantityAvailableByProduct() without a shop id.
            $key = 'StockAvailable::getQuantityAvailableByProduct_' . (int) $idProduct . '-' . (int) $idProductAttribute . '-0';
            if ((int) $idProduct > 0 && !Cache::isStored($key)) {
                $pairsToLoad[$key] = [(int) $idProduct, (int) $idProductAttribute];
            }
        }
        // A single pair costs getQuantityAvailableByProduct() the same one query.
        if (count($pairsToLoad) < 2) {
            return;
        }

        $query = new DbQuery();
        $query->select('id_product, id_product_attribute, SUM(quantity) AS quantity');
        $query->from('stock_available');
        $query->where('id_product IN (' . implode(',', array_unique(array_column($pairsToLoad, 0))) . ')');
        $query->where('id_product_attribute IN (' . implode(',', array_unique(array_column($pairsToLoad, 1))) . ')');
        $query = StockAvailable::addSqlShopRestriction($query, null);
        $query->groupBy('id_product, id_product_attribute');

        $quantities = [];
        foreach (Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS($query) ?: [] as $row) {
            $quantities[(int) $row['id_product'] . '-' . (int) $row['id_product_attribute']] = (int) $row['quantity'];
        }
        foreach ($pairsToLoad as $key => [$idProduct, $idProductAttribute]) {
            Cache::store($key, $quantities[$idProduct . '-' . $idProductAttribute] ?? 0);
        }
    }

    /**
     * Upgrades total_quantity_available after having saved.
     *
     * @see ObjectModel::add()
     */
    public function add($autodate = true, $null_values = false)
    {
        if (!parent::add($autodate, $null_values)) {
            return false;
        }

        return $this->postSave();
    }

    /**
     * Upgrades total_quantity_available after having update.
     *
     * @see ObjectModel::update()
     */
    public function update($null_values = false)
    {
        if (!parent::update($null_values)) {
            return false;
        }

        return $this->postSave();
    }

    /**
     * Updates the total quantity of the given product.
     *
     * If a product has combinations, the quantity id_product = X, id_product_attribute = 0 entry
     * is the sum of quantities of all the combinations. After a quantity of any combination has been
     * updated, we also have to update this sum.
     *
     * @see StockAvailableCore::update()
     * @see StockAvailableCore::add()
     */
    public function postSave()
    {
        // If there are no combinations, we can just consider it finished
        if ($this->id_product_attribute == 0) {
            return true;
        }

        // If shop list was explicitly set we ignore the shop context
        if (count($this->id_shop_list)) {
            $id_shop = reset($this->id_shop_list);
        } else {
            $id_shop = (Shop::getContext() != Shop::CONTEXT_GROUP && $this->id_shop ? $this->id_shop : null);
        }

        // Get the total quantity of all combinations
        $total_quantity = (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue(
            '
			SELECT SUM(quantity) as quantity
			FROM ' . _DB_PREFIX_ . 'stock_available
			WHERE id_product = ' . (int) $this->id_product . '
			AND id_product_attribute <> 0 ' .
            StockAvailable::addSqlShopRestriction(null, $id_shop)
        );

        // And write it to the id_product = X, id_product_attribute = 0 entry
        $this->setQuantity($this->id_product, 0, $total_quantity, $id_shop, false);

        return true;
    }

    /**
     * For a given id_product and id_product_attribute updates the quantity available
     * If $avoid_parent_pack_update is true, then packs containing the given product won't be updated.
     *
     * @param int $id_product
     * @param int|null $id_product_attribute Optional
     * @param int $delta_quantity The delta quantity to update
     * @param int $id_shop Optional
     * @param bool $add_movement Optional
     * @param array $params Optional
     */
    public static function updateQuantity($id_product, $id_product_attribute, $delta_quantity, $id_shop = null, $add_movement = false, $params = [])
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }
        $product = new Product((int) $id_product);
        if (!Validate::isLoadedObject($product)) {
            return false;
        }

        $stockManager = ServiceLocator::get('\\PrestaShop\\PrestaShop\\Core\\Stock\\StockManager');
        $stockManager->updateQuantity($product, $id_product_attribute, $delta_quantity, $id_shop, $add_movement, $params);

        return true;
    }

    /**
     * For a given id_product and id_product_attribute sets the quantity available.
     *
     * @param int $id_product
     * @param int $id_product_attribute
     * @param int $quantity
     * @param int|null $id_shop
     * @param bool $add_movement
     *
     * @return bool|void
     */
    public static function setQuantity($id_product, $id_product_attribute, $quantity, $id_shop = null, $add_movement = true)
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }
        $context = Context::getContext();
        // if there is no $id_shop, gets the context one
        if ($id_shop === null && Shop::getContext() != Shop::CONTEXT_GROUP) {
            $id_shop = (int) $context->shop->id;
        }

        // Try to set available quantity if product does not depend on physical stock
        $stockManager = ServiceLocator::get('\\PrestaShop\\PrestaShop\\Core\\Stock\\StockManager');

        $id_stock_available = (int) StockAvailable::getStockAvailableIdByProductId($id_product, $id_product_attribute, $id_shop);
        if ($id_stock_available) {
            $stock_available = new StockAvailable($id_stock_available);

            $deltaQuantity = (int) $quantity - (int) $stock_available->quantity;

            $stock_available->quantity = (int) $quantity;
            $stock_available->update();

            if (true === $add_movement && 0 != $deltaQuantity) {
                $stockManager->saveMovement($id_product, $id_product_attribute, $deltaQuantity);
            }
        } else {
            $out_of_stock = StockAvailable::outOfStock($id_product, $id_shop);
            $stock_available = new StockAvailable();
            $stock_available->out_of_stock = (int) $out_of_stock;
            $stock_available->id_product = (int) $id_product;
            $stock_available->id_product_attribute = (int) $id_product_attribute;
            $stock_available->quantity = (int) $quantity;
            if ($id_shop === null) {
                $shop_group = Shop::getContextShopGroup();
            } else {
                $shop_group = new ShopGroup((int) Shop::getGroupFromShop((int) $id_shop));
            }
            // if quantities are shared between shops of the group
            if ($shop_group->share_stock) {
                $stock_available->id_shop = 0;
                $stock_available->id_shop_group = (int) $shop_group->id;
            } else {
                $stock_available->id_shop = (int) $id_shop;
                $stock_available->id_shop_group = 0;
            }
            $stock_available->add();

            if (true === $add_movement && 0 != $quantity) {
                $stockManager->saveMovement($id_product, $id_product_attribute, (int) $quantity);
            }
        }

        Hook::exec(
            'actionUpdateQuantity',
            [
                'id_product' => $id_product,
                'id_product_attribute' => $id_product_attribute,
                'quantity' => $stock_available->quantity,
                'delta_quantity' => $deltaQuantity ?? null,
                'id_shop' => $id_shop,
            ]
        );
        Cache::clean('StockAvailable::getQuantityAvailableByProduct_' . (int) $id_product . '*');
    }

    /**
     * Removes a given product from the stock available.
     *
     * @param int $id_product
     * @param int|null $id_product_attribute Optional
     * @param Shop|int|null $shop Shop id or shop object Optional
     *
     * @return bool
     */
    public static function removeProductFromStockAvailable($id_product, $id_product_attribute = null, $shop = null)
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }

        if (null !== $shop) {
            if (!($shop instanceof Shop)) {
                $shop = new Shop($shop);
            }
            $groupSharedStock = (bool) $shop->getGroup()->share_stock;
        } else {
            $groupSharedStock = Shop::getContext() == Shop::CONTEXT_SHOP && (bool) Shop::getContextShopGroup()->share_stock;
        }

        // If stock is shared by group and the product is still associated to some shops from the group no need to delete the stock
        if ($groupSharedStock) {
            $pa_sql = '';
            if ($id_product_attribute !== null) {
                $pa_sql = '_attribute';
                $id_product_attribute_sql = $id_product_attribute;
            } else {
                $id_product_attribute_sql = $id_product;
            }

            if ((int) Db::getInstance()->getValue('SELECT COUNT(*)
						FROM ' . _DB_PREFIX_ . 'product' . $pa_sql . '_shop
						WHERE id_product' . $pa_sql . '=' . (int) $id_product_attribute_sql . '
							AND id_shop IN (' . implode(',', array_map('intval', Shop::getContextListShopID(Shop::SHARE_STOCK))) . ')')) {
                return true;
            }
        }

        $res = Db::getInstance()->execute('
		DELETE FROM ' . _DB_PREFIX_ . 'stock_available
		WHERE id_product = ' . (int) $id_product .
            ($id_product_attribute ? ' AND id_product_attribute = ' . (int) $id_product_attribute : '') .
            StockAvailable::addSqlShopRestriction(null, $shop));

        if ($id_product_attribute) {
            if ($shop === null || !Validate::isLoadedObject($shop)) {
                $shop_datas = [];
                StockAvailable::addSqlShopParams($shop_datas);
                $id_shop = (int) $shop_datas['id_shop'];
            } else {
                $id_shop = (int) $shop->id;
            }

            $stock_available = new StockAvailable();
            $stock_available->id_product = (int) $id_product;
            $stock_available->id_product_attribute = (int) $id_product_attribute;
            $stock_available->id_shop = (int) $id_shop;
            $stock_available->postSave();
        }

        Cache::clean('StockAvailable::getQuantityAvailableByProduct_' . (int) $id_product . '*');

        return $res;
    }

    /**
     * Removes all product quantities from all a group of shops
     * If stocks are shared, remoe all old available quantities for all shops of the group
     * Else remove all available quantities for the current group.
     *
     * @param ShopGroup $shop_group the ShopGroup object
     */
    public static function resetProductFromStockAvailableByShopGroup(ShopGroup $shop_group)
    {
        $shop_list = $shop_group->share_stock ? Shop::getShops(false, $shop_group->id, true) : [];

        if (count($shop_list) > 0) {
            $id_shops_list = implode(', ', array_map('intval', $shop_list));

            $db = Db::getInstance();

            $db->update(
                'stock_available',
                ['quantity' => 0],
                'id_shop IN (' . $id_shops_list . ')'
            );

            // Keep one row per product/combination before switching to group scope,
            // otherwise multiple shop-level rows could collide on the shared-stock unique key.
            // Collect the lower-priority duplicate ids first, then delete by primary key:
            // a self-join DELETE crashes the optimizer on MariaDB 10.10-11.4 (CVE-2023-52971).
            $duplicate_ids = $db->executeS('
                SELECT DISTINCT sa.id_stock_available
                FROM ' . _DB_PREFIX_ . 'stock_available sa
                INNER JOIN ' . _DB_PREFIX_ . 'stock_available duplicate
                    ON duplicate.id_product = sa.id_product
                    AND duplicate.id_product_attribute = sa.id_product_attribute
                    AND duplicate.id_shop IN (' . $id_shops_list . ')
                    AND duplicate.id_shop < sa.id_shop
                WHERE sa.id_shop IN (' . $id_shops_list . ')
            ');

            if (!empty($duplicate_ids)) {
                $ids = array_map(
                    'intval',
                    array_column($duplicate_ids, 'id_stock_available')
                );

                foreach (array_chunk($ids, 1000) as $ids_chunk) {
                    $db->execute('
                        DELETE FROM ' . _DB_PREFIX_ . 'stock_available
                        WHERE id_stock_available IN (' . implode(', ', $ids_chunk) . ')
                    ');
                }
            }

            // A row may already exist at group scope for this product/combination
            // (id_shop = 0, id_shop_group = X). Moving a shop-level row onto it would hit the
            // `product_sqlstock` unique key, so drop that stale group-scope row first; the
            // reset shop-level row then takes its place at quantity 0.
            $stale_group_ids = $db->executeS('
                SELECT DISTINCT sa.id_stock_available
                FROM ' . _DB_PREFIX_ . 'stock_available sa
                INNER JOIN ' . _DB_PREFIX_ . 'stock_available shop_row
                    ON shop_row.id_product = sa.id_product
                    AND shop_row.id_product_attribute = sa.id_product_attribute
                    AND shop_row.id_shop IN (' . $id_shops_list . ')
                WHERE sa.id_shop = 0
                    AND sa.id_shop_group = ' . (int) $shop_group->id . '
            ');

            if (!empty($stale_group_ids)) {
                $ids = array_map(
                    'intval',
                    array_column($stale_group_ids, 'id_stock_available')
                );

                foreach (array_chunk($ids, 1000) as $ids_chunk) {
                    $db->execute('
                        DELETE FROM ' . _DB_PREFIX_ . 'stock_available
                        WHERE id_stock_available IN (' . implode(', ', $ids_chunk) . ')
                    ');
                }
            }

            // Move the remaining rows to the shared stock scope expected by shop groups.
            return $db->update(
                'stock_available',
                [
                    'id_shop' => 0,
                    'id_shop_group' => (int) $shop_group->id,
                ],
                'id_shop IN (' . $id_shops_list . ')'
            );
        }

        return Db::getInstance()->update(
            'stock_available',
            ['quantity' => 0],
            'id_shop_group = ' . (int) $shop_group->id
        );
    }

    /**
     * Recreates shop-scoped stock rows before a group stops sharing stock.
     *
     * @param int $idShopGroup
     *
     * @return bool
     */
    public static function restoreShopStockAfterDisablingSharing($idShopGroup)
    {
        $db = Db::getInstance();
        $shops = $db->executeS(
            'SELECT id_shop FROM ' . _DB_PREFIX_ . 'shop WHERE id_shop_group = ' . (int) $idShopGroup
        );

        if ($shops === false) {
            return false;
        }

        foreach ($shops as $shop) {
            $idShop = (int) $shop['id_shop'];
            $scope = ' AND ps.id_shop = ' . $idShop;
            $attributeAssociation = ' AND (sa.id_product_attribute = 0 OR EXISTS (
                SELECT 1 FROM ' . _DB_PREFIX_ . 'product_attribute_shop pas
                WHERE pas.id_product_attribute = sa.id_product_attribute AND pas.id_shop = ' . $idShop . '
            ))';
            $sharedAttributeAssociation = ' AND (shared.id_product_attribute = 0 OR EXISTS (
                SELECT 1 FROM ' . _DB_PREFIX_ . 'product_attribute_shop pas
                WHERE pas.id_product_attribute = shared.id_product_attribute AND pas.id_shop = ' . $idShop . '
            ))';

            if (!$db->execute('
                UPDATE ' . _DB_PREFIX_ . 'stock_available sa
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = sa.id_product' . $scope . '
                INNER JOIN ' . _DB_PREFIX_ . 'stock_available shared
                    ON shared.id_product = sa.id_product
                    AND shared.id_product_attribute = sa.id_product_attribute
                    AND shared.id_shop = 0 AND shared.id_shop_group = ' . (int) $idShopGroup . '
                SET sa.quantity = 0
                WHERE sa.id_shop = ' . $idShop . ' AND sa.id_shop_group = 0
                    ' . $attributeAssociation
            )) {
                return false;
            }

            if (!$db->execute('
                INSERT INTO ' . _DB_PREFIX_ . 'stock_available
                    (id_product, id_product_attribute, id_shop, id_shop_group, quantity, physical_quantity,
                     reserved_quantity, depends_on_stock, out_of_stock, location)
                SELECT shared.id_product, shared.id_product_attribute, ' . $idShop . ', 0, 0, 0, 0,
                    shared.depends_on_stock, shared.out_of_stock, shared.location
                FROM ' . _DB_PREFIX_ . 'stock_available shared
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps
                    ON ps.id_product = shared.id_product AND ps.id_shop = ' . $idShop . '
                WHERE shared.id_shop = 0 AND shared.id_shop_group = ' . (int) $idShopGroup . $sharedAttributeAssociation . '
                    AND NOT EXISTS (
                        SELECT 1 FROM ' . _DB_PREFIX_ . 'stock_available existing
                        WHERE existing.id_product = shared.id_product
                            AND existing.id_product_attribute = shared.id_product_attribute
                            AND existing.id_shop = ' . $idShop . ' AND existing.id_shop_group = 0
                    )
            ')) {
                return false;
            }
        }

        // Stock movements reference id_stock_available; removing shared rows can hide their history in stock movement queries.
        if (!$db->delete('stock_available', 'id_shop = 0 AND id_shop_group = ' . (int) $idShopGroup)) {
            return false;
        }

        Cache::clean('StockAvailable::getQuantityAvailableByProduct_*');

        return true;
    }

    /**
     * For a given product, get its "out of stock" flag.
     *
     * @param int $id_product
     * @param int|null $id_shop Optional : gets context if null @see Context::getContext()
     *
     * @return int|bool out_of_stock flag
     */
    public static function outOfStock($id_product, $id_shop = null)
    {
        if (!Validate::isUnsignedId($id_product)) {
            return false;
        }

        $query = new DbQuery();
        $query->select('out_of_stock');
        $query->from('stock_available');
        $query->where('id_product = ' . (int) $id_product);
        $query->where('id_product_attribute = 0');

        $query = StockAvailable::addSqlShopRestriction($query, $id_shop);

        return (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue($query);
    }

    /**
     * @param int $id_product
     * @param int|null $id_product_attribute Optional
     * @param int|null $id_shop Optional
     *
     * @return bool|string
     */
    public static function getLocation($id_product, $id_product_attribute = null, $id_shop = null)
    {
        $id_product = (int) $id_product;

        if (null === $id_product_attribute) {
            $id_product_attribute = 0;
        } else {
            $id_product_attribute = (int) $id_product_attribute;
        }

        $query = new DbQuery();
        $query->select('location');
        $query->from('stock_available');
        $query->where('id_product = ' . $id_product);
        $query->where('id_product_attribute = ' . $id_product_attribute);

        $query = StockAvailable::addSqlShopRestriction($query, $id_shop);

        return Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue($query);
    }

    /**
     * Add an sql restriction for shops fields - specific to StockAvailable.
     *
     * @param DbQuery|string|null $sql Reference to the query object
     * @param Shop|int|null $shop Optional : The shop ID
     * @param string|null $alias Optional : The current table alias
     *
     * @return string|DbQuery DbQuery object or the sql restriction string
     */
    public static function addSqlShopRestriction($sql = null, $shop = null, $alias = null)
    {
        $context = Context::getContext();

        if (!empty($alias)) {
            $alias .= '.';
        }

        // if there is no $id_shop, gets the context one
        // get shop group too
        if ($shop === null || $shop === $context->shop->id) {
            if (Shop::getContext() == Shop::CONTEXT_GROUP) {
                $shop_group = Shop::getContextShopGroup();
            } else {
                $shop_group = $context->shop->getGroup();
            }
            $shop = $context->shop;
        } elseif (is_object($shop)) {
            /** @var Shop $shop */
            $shop_group = $shop->getGroup();
        } else {
            $shop = new Shop($shop);
            $shop_group = $shop->getGroup();
        }

        // if quantities are shared between shops of the group
        if ($shop_group->share_stock) {
            if (is_object($sql)) {
                $sql->where(pSQL($alias) . 'id_shop_group = ' . (int) $shop_group->id);
                $sql->where(pSQL($alias) . 'id_shop = 0');
            } else {
                $sql = ' AND ' . pSQL($alias) . 'id_shop_group = ' . (int) $shop_group->id . ' ';
                $sql .= ' AND ' . pSQL($alias) . 'id_shop = 0 ';
            }
        } else {
            if (is_object($sql)) {
                $sql->where(pSQL($alias) . 'id_shop = ' . (int) $shop->id);
                $sql->where(pSQL($alias) . 'id_shop_group = 0');
            } else {
                $sql = ' AND ' . pSQL($alias) . 'id_shop = ' . (int) $shop->id . ' ';
                $sql .= ' AND ' . pSQL($alias) . 'id_shop_group = 0 ';
            }
        }

        return $sql;
    }

    /**
     * Add sql params for shops fields - specific to StockAvailable.
     *
     * @param array $params Reference to the params array
     * @param int $id_shop Optional : The shop ID
     */
    public static function addSqlShopParams(&$params, $id_shop = null)
    {
        $context = Context::getContext();
        $group_ok = false;

        // if there is no $id_shop, gets the context one
        // get shop group too
        if ($id_shop === null) {
            if (Shop::getContext() == Shop::CONTEXT_GROUP) {
                $shop_group = Shop::getContextShopGroup();
            } else {
                $shop_group = $context->shop->getGroup();
                $id_shop = $context->shop->id;
            }
        } else {
            $shop = new Shop($id_shop);
            $shop_group = $shop->getGroup();
        }

        // if quantities are shared between shops of the group
        if ($shop_group->share_stock) {
            $params['id_shop_group'] = (int) $shop_group->id;
            $params['id_shop'] = 0;

            $group_ok = true;
        } else {
            $params['id_shop_group'] = 0;
        }

        // if no group specific restriction, set simple shop restriction
        if (!$group_ok) {
            $params['id_shop'] = (int) $id_shop;
        }
    }

    /**
     * Copies stock available content table.
     *
     * @param int $src_shop_id
     * @param int $dst_shop_id
     *
     * @return bool
     */
    public static function copyStockAvailableFromShopToShop($src_shop_id, $dst_shop_id)
    {
        if (!$src_shop_id || !$dst_shop_id) {
            return false;
        }

        $query = '
			INSERT INTO ' . _DB_PREFIX_ . 'stock_available
			(
				id_product,
				id_product_attribute,
				id_shop,
				id_shop_group,
				quantity,
				depends_on_stock,
				out_of_stock,
				location
			)
			(
				SELECT id_product, id_product_attribute, ' . (int) $dst_shop_id . ', 0, quantity, depends_on_stock, out_of_stock, location
				FROM ' . _DB_PREFIX_ . 'stock_available
				WHERE id_shop = ' . (int) $src_shop_id .
            ')';

        return Db::getInstance()->execute($query);
    }
}
