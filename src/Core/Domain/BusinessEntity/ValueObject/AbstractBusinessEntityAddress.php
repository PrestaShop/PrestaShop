<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\CountryId;
use PrestaShop\PrestaShop\Core\Domain\State\Exception\StateConstraintException;
use PrestaShop\PrestaShop\Core\Domain\State\ValueObject\NoStateId;
use PrestaShop\PrestaShop\Core\Domain\State\ValueObject\StateId;
use PrestaShop\PrestaShop\Core\Domain\State\ValueObject\StateIdInterface;

/**
 * @phpstan-type NewAddressData array{alias: string, address1: string, address2?: ?string, city: string, postcode: string, countryId: int, default: bool, stateId?: ?int, phone?: ?string, phoneMobile?: ?string, dni?: ?string}
 */
abstract class AbstractBusinessEntityAddress
{
    private readonly CountryId $countryId;
    private readonly StateIdInterface $stateId;

    /**
     * @throws CountryConstraintException
     * @throws StateConstraintException
     */
    final public function __construct(
        private readonly string $alias,
        private readonly string $address1,
        private readonly ?string $address2,
        private readonly string $city,
        private readonly string $postcode,
        int $countryId,
        private readonly bool $default,
        ?int $stateId,
        private readonly ?string $phone = null,
        private readonly ?string $phoneMobile = null,
        private readonly ?string $dni = null,
    ) {
        $this->countryId = new CountryId($countryId);
        $this->stateId = $stateId !== null ? new StateId($stateId) : new NoStateId();
    }

    /**
     * @param NewAddressData $address
     *
     * @throws CountryConstraintException
     * @throws StateConstraintException
     */
    public static function fromArray(array $address): static
    {
        return new static(
            $address['alias'],
            $address['address1'],
            $address['address2'] ?? null,
            $address['city'],
            $address['postcode'],
            $address['countryId'],
            $address['default'],
            $address['stateId'] ?? null,
            $address['phone'] ?? null,
            $address['phoneMobile'] ?? null,
            $address['dni'] ?? null,
        );
    }

    public function getCountryId(): CountryId
    {
        return $this->countryId;
    }

    public function getAlias(): string
    {
        return $this->alias;
    }

    public function getAddress1(): string
    {
        return $this->address1;
    }

    public function getAddress2(): ?string
    {
        return $this->address2;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getPostcode(): string
    {
        return $this->postcode;
    }

    public function getStateId(): StateIdInterface
    {
        return $this->stateId;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getPhoneMobile(): ?string
    {
        return $this->phoneMobile;
    }

    public function getDni(): ?string
    {
        return $this->dni;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }
}
