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
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormConfigInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Removes the array filter values that the matching field of the grid filter form cannot hold.
 *
 * Filter values come from the query string or from the filters persisted for the employee, so a crafted URL
 * or a stale persisted filter can send an array where the query builder and the filter form expect a scalar.
 * Only arrays are inspected, and only for filters declared in the form: scalar values and filters unknown
 * to the form are left untouched.
 */
final class GridFilterValueSanitizer
{
    /**
     * Must be called before the search criteria reach the grid data factory and the filter form.
     * Only Filters can be changed: other search criteria are built by code, not from the request.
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
        foreach ($filterValues as $filterName => $filterValue) {
            if (!is_array($filterValue) || !$filterForm->has((string) $filterName)) {
                continue;
            }

            $sanitizedValue = $this->sanitizeArrayValue($filterForm->get((string) $filterName), $filterValue);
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
            }

            if (null !== $childValue) {
                $sanitizedValue[$childName] = $childValue;
            }
        }

        return empty($sanitizedValue) ? null : $sanitizedValue;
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
