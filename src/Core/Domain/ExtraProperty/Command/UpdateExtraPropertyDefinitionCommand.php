<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ExtraProperty\Command;

use PrestaShop\PrestaShop\Core\Domain\ExtraProperty\Exception\ExtraPropertyConstraintException;
use PrestaShop\PrestaShop\Core\Domain\ExtraProperty\ValueObject\ExtraPropertyDefinitionId;
use PrestaShop\PrestaShop\Core\ExtraProperty\Constraint\ExtraPropertyConstraintParser;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertySqlIndex;
use Symfony\Component\Validator\Constraint;

/**
 * Updates editable metadata for a core extra property definition.
 *
 * Structural fields (entity_name, property_name, type, scope) are intentionally absent —
 * changing them implies moving storage tables / converting data, which is not supported
 * without unregister + register.
 *
 * nullable, size, enumValues and sqlIndex ARE editable, but only in the non-destructive
 * direction (relaxing nullable, increasing size, adding enum values, changing the index
 * strategy) — the registry (ExtraPropertyRegistry::hasStorageChanges()) refuses any
 * destructive attempt and the write simply fails.
 *
 * Use a builder pattern: construct with the id, then call setters as needed.
 */
class UpdateExtraPropertyDefinitionCommand
{
    /**
     * @var ExtraPropertyDefinitionId
     */
    protected ExtraPropertyDefinitionId $id;

    /**
     * @var bool|null
     */
    protected ?bool $displayFront = null;

    /**
     * @var bool|null
     */
    protected ?bool $required = null;

    /**
     * @var bool|null
     */
    protected ?bool $nullable = null;

    /**
     * @var int|null
     */
    protected ?int $size = null;

    /**
     * @var list<string>|null
     */
    protected ?array $enumValues = null;

    /**
     * @var ExtraPropertySqlIndex|null
     */
    protected ?ExtraPropertySqlIndex $sqlIndex = null;

    /**
     * @var string|null
     */
    protected ?string $labelWording = null;

    /**
     * @var string|null
     */
    protected ?string $labelDomain = null;

    /**
     * @var string|null
     */
    protected ?string $descriptionWording = null;

    /**
     * @var string|null
     */
    protected ?string $descriptionDomain = null;

    /**
     * Null = never set (untouched); [] = explicit clear. Parsed from the DSL input, see
     * setConstraints().
     *
     * @var list<Constraint>|null
     */
    protected ?array $constraints = null;

    /**
     * @var string|null
     */
    protected ?string $formType = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $formOptions = null;

    /**
     * @var list<string>|null
     */
    protected ?array $associatedForms = null;

    /**
     * @var list<string>|null
     */
    protected ?array $associatedGrids = null;

    /**
     * @var list<string>|null
     */
    protected ?array $associatedApis = null;

    /**
     * Null = never set; [] = explicit revert to fallback (see setAssociatedShopIds()).
     *
     * @var list<int>|null
     */
    protected ?array $associatedShopIds = null;

    /**
     * @param int $id
     */
    public function __construct(int $id)
    {
        $this->id = new ExtraPropertyDefinitionId($id);
    }

    public function getId(): ExtraPropertyDefinitionId
    {
        return $this->id;
    }

    public function getDisplayFront(): ?bool
    {
        return $this->displayFront;
    }

    /**
     * @param bool $displayFront
     */
    public function setDisplayFront(bool $displayFront): self
    {
        $this->displayFront = $displayFront;

        return $this;
    }

    public function getRequired(): ?bool
    {
        return $this->required;
    }

    /**
     * @param bool $required
     */
    public function setRequired(bool $required): self
    {
        $this->required = $required;

        return $this;
    }

    public function getNullable(): ?bool
    {
        return $this->nullable;
    }

    /**
     * @param bool $nullable
     */
    public function setNullable(bool $nullable): self
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    /**
     * @param int $size
     */
    public function setSize(int $size): self
    {
        $this->size = $size;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getEnumValues(): ?array
    {
        return $this->enumValues;
    }

    /**
     * @param list<string>|null $enumValues
     */
    public function setEnumValues(?array $enumValues): self
    {
        $this->enumValues = $enumValues;

        return $this;
    }

    public function getSqlIndex(): ?ExtraPropertySqlIndex
    {
        return $this->sqlIndex;
    }

    /**
     * @param ExtraPropertySqlIndex $sqlIndex
     */
    public function setSqlIndex(ExtraPropertySqlIndex $sqlIndex): self
    {
        $this->sqlIndex = $sqlIndex;

        return $this;
    }

    public function getLabelWording(): ?string
    {
        return $this->labelWording;
    }

    /**
     * @param string|null $labelWording
     */
    public function setLabelWording(?string $labelWording): self
    {
        $this->labelWording = $labelWording;

        return $this;
    }

    public function getLabelDomain(): ?string
    {
        return $this->labelDomain;
    }

    /**
     * @param string|null $labelDomain
     */
    public function setLabelDomain(?string $labelDomain): self
    {
        $this->labelDomain = $labelDomain;

        return $this;
    }

    public function getDescriptionWording(): ?string
    {
        return $this->descriptionWording;
    }

    /**
     * @param string|null $descriptionWording
     */
    public function setDescriptionWording(?string $descriptionWording): self
    {
        $this->descriptionWording = $descriptionWording;

        return $this;
    }

    public function getDescriptionDomain(): ?string
    {
        return $this->descriptionDomain;
    }

    /**
     * @param string|null $descriptionDomain
     */
    public function setDescriptionDomain(?string $descriptionDomain): self
    {
        $this->descriptionDomain = $descriptionDomain;

        return $this;
    }

    /**
     * @return list<Constraint>|null Null = never set (constraints untouched), [] = every constraint
     *                               removed, otherwise the replacement constraints
     */
    public function getConstraints(): ?array
    {
        return $this->constraints;
    }

    /**
     * @param string|null $constraints Validation constraints in the extra property constraint DSL
     *                                 (one per line or comma-separated, e.g. "NotBlank\nLength(min: 2, max: 64)");
     *                                 null or empty removes every constraint
     *
     * @throws ExtraPropertyConstraintException when the DSL cannot be parsed
     */
    public function setConstraints(?string $constraints): self
    {
        $decoded = ExtraPropertyConstraintParser::parse($constraints);
        if ($decoded->hasRejections()) {
            throw new ExtraPropertyConstraintException(
                sprintf('Invalid extra property constraints: %s', implode(' ', $decoded->getRejectionMessages())),
                ExtraPropertyConstraintException::INVALID_CONSTRAINTS
            );
        }
        $this->constraints = $decoded->getConstraints() ?? [];

        return $this;
    }

    public function getFormType(): ?string
    {
        return $this->formType;
    }

    /**
     * @param string|null $formType
     */
    public function setFormType(?string $formType): self
    {
        $this->formType = $formType;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getFormOptions(): ?array
    {
        return $this->formOptions;
    }

    /**
     * @param array<string, mixed>|null $formOptions
     */
    public function setFormOptions(?array $formOptions): self
    {
        $this->formOptions = $formOptions;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getAssociatedForms(): ?array
    {
        return $this->associatedForms;
    }

    /**
     * @param list<string>|null $associatedForms
     */
    public function setAssociatedForms(?array $associatedForms): self
    {
        $this->associatedForms = $associatedForms;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getAssociatedGrids(): ?array
    {
        return $this->associatedGrids;
    }

    /**
     * @param list<string>|null $associatedGrids
     */
    public function setAssociatedGrids(?array $associatedGrids): self
    {
        $this->associatedGrids = $associatedGrids;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getAssociatedApis(): ?array
    {
        return $this->associatedApis;
    }

    /**
     * @param list<string>|null $associatedApis
     */
    public function setAssociatedApis(?array $associatedApis): self
    {
        $this->associatedApis = $associatedApis;

        return $this;
    }

    /**
     * Null = never set (association untouched); [] = explicit revert to the fallback
     * behavior (core-owned: all shops, module-owned: the module's enabled shops).
     *
     * @return list<int>|null
     */
    public function getAssociatedShopIds(): ?array
    {
        return $this->associatedShopIds;
    }

    /**
     * The only modification accepted on a module-owned definition — every other setter
     * used together with a module-owned id makes the handler throw
     * ProtectedModuleExtraPropertyDefinitionException.
     *
     * @param list<int> $associatedShopIds Empty = revert to the fallback behavior
     */
    public function setAssociatedShopIds(array $associatedShopIds): self
    {
        $this->associatedShopIds = $associatedShopIds;

        return $this;
    }
}
