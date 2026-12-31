<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

use PrestaShopBundle\Form\Admin\Type\FormattedTextareaType;

/**
 * Class StoreCore.
 */
class StoreCore extends ObjectModel
{
    /** @var int Store id */
    public $id;

    /** @var int|bool Store id */
    public $id_image;

    /** @var int Country id */
    public $id_country;

    /** @var int|null State id */
    public $id_state;

    /** @var string|array<string> Name */
    public $name;

    /** @var string|array<string> Address first line */
    public $address1;

    /** @var string|array<string> Address second line (optional) */
    public $address2;

    /** @var string Postal code */
    public $postcode;

    /** @var string City */
    public $city;

    /** @var string|null Latitude */
    public $latitude;

    /** @var string|null Longitude */
    public $longitude;

    /** @var string|array Store hours (PHP serialized) */
    public $hours;

    /** @var string Phone number */
    public $phone;

    /** @var string Fax number */
    public $fax;

    /** @var string|array<string> Note */
    public $note;

    /** @var string e-mail */
    public $email;

    /** @var string Object creation date */
    public $date_add;

    /** @var string Object last modification date */
    public $date_upd;

    /** @var bool Store status */
    public $active = true;

    /**
     * @see ObjectModel::$definition
     */
    public static $definition = [
        'table' => 'store',
        'primary' => 'id_store',
        'multilang' => true,
        'fields' => [
            'id_country' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_state' => ['type' => self::TYPE_INT, 'validate' => 'isNullOrUnsignedId'],
            'postcode' => ['type' => self::TYPE_STRING, 'size' => 12],
            'city' => ['type' => self::TYPE_STRING, 'validate' => 'isCityName', 'required' => true, 'size' => 64],
            'latitude' => ['type' => self::TYPE_FLOAT, 'validate' => 'isCoordinate', 'size' => 13],
            'longitude' => ['type' => self::TYPE_FLOAT, 'validate' => 'isCoordinate', 'size' => 13],
            'phone' => ['type' => self::TYPE_STRING, 'validate' => 'isPhoneNumber', 'size' => 16],
            'fax' => ['type' => self::TYPE_STRING, 'validate' => 'isPhoneNumber', 'size' => 16],
            'email' => ['type' => self::TYPE_STRING, 'validate' => 'isEmail', 'size' => 255],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool', 'required' => true],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],

            /* Lang fields */
            'name' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'required' => true, 'size' => 255],
            'address1' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isAddress', 'required' => true, 'size' => 255],
            'address2' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isAddress', 'size' => 255],
            'hours' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isJson', 'size' => FormattedTextareaType::LIMIT_MEDIUMTEXT_UTF8_MB4],
            'note' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isCleanHtml', 'size' => FormattedTextareaType::LIMIT_MEDIUMTEXT_UTF8_MB4],
        ],
    ];

    protected $webserviceParameters = [
        'fields' => [
            'id_country' => ['xlink_resource' => 'countries'],
            'id_state' => ['xlink_resource' => 'states'],
            'hours' => ['getter' => 'getWsHours', 'setter' => 'setWsHours'],
        ],
    ];

    /**
     * StoreCore constructor.
     *
     * @param int|null $idStore
     * @param int|null $idLang
     */
    public function __construct($idStore = null, $idLang = null)
    {
        parent::__construct($idStore, $idLang);
        $this->id_image = ($this->id && file_exists(_PS_STORE_IMG_DIR_ . (int) $this->id . '.jpg')) ? (int) $this->id : false;
        $this->image_dir = _PS_STORE_IMG_DIR_;
    }

    /**
     * Deletes the store, then its images. While another shop still has the
     * store, only the shops of id_shop_list let it go and deleteImage() keeps
     * the files; once no shop has it, nothing would ever read them again.
     *
     * @see ObjectModel::delete()
     */
    public function delete()
    {
        if (!parent::delete()) {
            return false;
        }

        return $this->deleteImage();
    }

    /**
     * Get Stores by language.
     *
     * @param int $idLang
     *
     * @return array
     */
    public static function getStores($idLang)
    {
        return Db::getInstance()->executeS(
            'SELECT s.id_store AS id, s.*, sl.*
            FROM ' . Db::quoteIdentifier(_DB_PREFIX_ . 'store') . ' s  ' . Shop::addSqlAssociation('store', 's') . '
            LEFT JOIN ' . Db::quoteIdentifier(_DB_PREFIX_ . 'store_lang') . ' sl ON (sl.id_store = s.id_store AND sl.id_lang = ' . (int) $idLang . ')
            WHERE s.active = 1
            ORDER BY sl.name ASC'
        );
    }

    /**
     * Get hours for webservice.
     *
     * @return string
     */
    public function getWsHours()
    {
        return $this->hours;
    }

    /**
     * Set hours for webservice.
     *
     * @param string $hours
     *
     * @return bool
     */
    public function setWsHours($hours)
    {
        if (!is_string($hours)) {
            return false;
        }

        $this->hours = $hours;

        return true;
    }

    /**
     * This method is allow to know if a store exists for AdminImportController.
     *
     * @return bool
     */
    public static function storeExists($idStore)
    {
        return (bool) Db::getInstance()->getValue(
            '
            SELECT id_store
            FROM ' . Db::quoteIdentifier(_DB_PREFIX_ . 'store') . ' a
            WHERE a.id_store = ' . (int) $idStore,
            false
        );
    }

    /**
     * This method checks if at least one store is configured
     *
     * @return bool
     */
    public static function atLeastOneStoreExists()
    {
        return (bool) Db::getInstance()->getValue('SELECT s.id_store FROM ' . Db::quoteIdentifier(_DB_PREFIX_ . 'store') . ' s ' . Shop::addSqlAssociation('store', 's') . ' WHERE s.active = 1', false);
    }
}
