<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Grid\Filter;

use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Search\Filters;
use Symfony\Component\Form\Button;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\DataMapper\DataMapper;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormConfigInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Util\FormUtil;

/**
 * Removes the filter values that the matching field of the grid filter form cannot hold.
 * A scalar value is only removed when the field's own data transformers reject it, so a value the form
 * accepts is always kept, whatever its locale. Filters unknown to the form are left untouched.
 */
final class GridFilterValueSanitizer
{
    /**
     * Only Filters are changed: other search criteria are built by code, not from the request.
     */
    public function sanitizeSearchCriteria(FormInterface $filterForm, SearchCriteriaInterface $searchCriteria): void
    {
        if (!$searchCriteria instanceof Filters) {
            return;
        }

        $filterValues = $searchCriteria->getFilters();
        $sanitizedFilterValues = $this->sanitize($filterForm, $filterValues);
        if ($sanitizedFilterValues !== $filterValues) {
            $searchCriteria->set('filters', $sanitizedFilterValues);
        }
    }

    /**
     * @param FormInterface $filterForm Grid filter form, as built by GridFilterFormFactoryInterface
     * @param array<int|string, mixed> $filterValues
     *
     * @return array<int|string, mixed>
     */
    public function sanitize(FormInterface $filterForm, array $filterValues): array
    {
        $checkScalarValues = $this->mapsDataToChildrenAsIs($filterForm);
        foreach ($filterValues as $filterName => $filterValue) {
            if (!$filterForm->has((string) $filterName)) {
                continue;
            }

            $field = $filterForm->get((string) $filterName);
            if (!is_array($filterValue)) {
                if ($checkScalarValues && !$this->canHoldScalarValue($field, $filterValue)) {
                    unset($filterValues[$filterName]);
                }

                continue;
            }

            $sanitizedValue = $this->sanitizeArrayValue($field, $filterValue);
            if (null === $sanitizedValue) {
                unset($filterValues[$filterName]);
            } else {
                $filterValues[$filterName] = $sanitizedValue;
            }
        }

        return $filterValues;
    }

    /**
     * @param array<int|string, mixed> $value
     *
     * @return array<int|string, mixed>|null Null when the field cannot hold this value at all
     */
    private function sanitizeArrayValue(FormInterface $field, array $value): ?array
    {
        if ($field instanceof Button) {
            return null;
        }

        $config = $field->getConfig();
        // Checked before compound: an expanded choice is compound, yet its data is a list of choices, not its children
        if ($this->isFieldOfType($config, ChoiceType::class)) {
            return $config->getOption('multiple') && $this->containsOnlyScalars($value) ? $value : null;
        }

        // A collection only creates its entry children when its data is set, so they cannot be checked here
        if ($this->isFieldOfType($config, CollectionType::class)) {
            return $value;
        }

        if (!$config->getCompound()) {
            // A model transformer may legitimately turn an array into the field value, so it is trusted
            return empty($config->getModelTransformers()) ? null : $value;
        }

        $checkScalarValues = $this->mapsDataToChildrenAsIs($field);
        $sanitizedValue = [];
        foreach ($value as $childName => $childValue) {
            if (!$field->has((string) $childName)) {
                continue;
            }

            $child = $field->get((string) $childName);
            if (is_array($childValue)) {
                $childValue = $this->sanitizeArrayValue($child, $childValue);
            } elseif ($child instanceof Button) {
                $childValue = null;
            } elseif ($checkScalarValues && !$this->canHoldScalarValue($child, $childValue)) {
                $childValue = null;
            }

            if (null !== $childValue) {
                $sanitizedValue[$childName] = $childValue;
            }
        }

        return empty($sanitizedValue) ? null : $sanitizedValue;
    }

    /**
     * Mirrors Form::setData(): returns false only when setting this value as the field data would throw.
     * When the value would not reach the field as is, or could be changed before being transformed, it is kept.
     */
    private function canHoldScalarValue(FormInterface $field, mixed $value): bool
    {
        // Every field accepts null, and buttons ignore their data
        if (null === $value || $field instanceof Button || !$this->receivesParentDataAsIs($field)) {
            return true;
        }

        $config = $field->getConfig();
        // A PRE_SET_DATA listener may change the value before it is transformed, so it cannot be predicted
        if ($config->getEventDispatcher()->hasListeners(FormEvents::PRE_SET_DATA)) {
            return true;
        }

        try {
            foreach ($config->getModelTransformers() as $transformer) {
                $value = $transformer->transform($value);
            }
            foreach ($config->getViewTransformers() as $transformer) {
                $value = $transformer->transform($value);
            }
        } catch (TransformationFailedException) {
            // e.g. text on a number field, or a scalar on a multiple choice field
            return false;
        }

        // A non-empty view data must be an instance of the data class
        $dataClass = $config->getDataClass();
        if (null !== $dataClass && !FormUtil::isEmpty($value) && !$value instanceof $dataClass) {
            return false;
        }

        // The default data mapper only maps an array, an object or empty data to the children of a compound field.
        // Only null and [] count as empty data there, so an empty string is rejected too.
        return !$config->getCompound()
            || 0 === count($field)
            || !$this->usesDefaultDataMapper($config)
            || null === $value
            || is_array($value)
            || is_object($value);
    }

    /**
     * Whether the parent data mapper passes the parent data entry named after the field to its setData(), unchanged.
     */
    private function receivesParentDataAsIs(FormInterface $field): bool
    {
        $config = $field->getConfig();

        return $config->getMapped()
            && !$config->getInheritData()
            && !$config->getDataLocked()
            && '[' . $field->getName() . ']' === (string) $field->getPropertyPath();
    }

    /**
     * Whether the entries of a value set as this form data reach its children unchanged.
     */
    private function mapsDataToChildrenAsIs(FormInterface $form): bool
    {
        $config = $form->getConfig();

        return $this->usesDefaultDataMapper($config)
            && empty($config->getModelTransformers())
            && empty($config->getViewTransformers())
            && !$config->getEventDispatcher()->hasListeners(FormEvents::PRE_SET_DATA);
    }

    /**
     * Other data mappers (e.g. the ones of expanded choices, or a subclass) may accept other values.
     */
    private function usesDefaultDataMapper(FormConfigInterface $config): bool
    {
        $dataMapper = $config->getDataMapper();

        return null !== $dataMapper && DataMapper::class === get_class($dataMapper);
    }

    /**
     * @param class-string $typeClass
     */
    private function isFieldOfType(FormConfigInterface $config, string $typeClass): bool
    {
        for ($type = $config->getType(); null !== $type; $type = $type->getParent()) {
            if ($type->getInnerType() instanceof $typeClass) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    private function containsOnlyScalars(array $values): bool
    {
        foreach ($values as $value) {
            if (null !== $value && !is_scalar($value)) {
                return false;
            }
        }

        return true;
    }
}
