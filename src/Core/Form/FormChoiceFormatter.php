<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form;

use Collator;
use Locale;

/**
 * Class that formats choices for Symfony forms.
 */
class FormChoiceFormatter
{
    /**
     * Returns a choice list in a format required for Symfony form.
     * Symfony form choice fields accept array with options, where the item name
     * is the key and item ID is the value.
     *
     * So, when there are two items with the same name, they get lost.
     * This will automatically mark duplicate options with their ID.
     *
     * @param array $rawChoices Raw array with data to build the options from
     * @param string $idKey Key name of the item IDs, id_carrier for example
     * @param string $nameKey Key name of the item NAMEs, carrier_name for example
     * @param bool $sortByName Should the list be automatically sorted by name
     *
     * @return array Formatted choices
     */
    public static function formatFormChoices(array $rawChoices, string $idKey, string $nameKey, bool $sortByName = true): array
    {
        // Remove items with duplicate name and ID
        $tmp = [];
        foreach ($rawChoices as $k => $rawChoice) {
            if (!empty($tmp[$rawChoice[$idKey]]) && $tmp[$rawChoice[$idKey]] == $rawChoice[$nameKey]) {
                unset($rawChoices[$k]);
                continue;
            }
            $tmp[$rawChoice[$idKey]] = $rawChoice[$nameKey];
        }
        unset($tmp);

        // Final array with choices
        $finalChoices = [];

        // A slim array with just they keys we processed, so we know what are duplicates
        // We can't use $finalChoices, because once we have the first two duplicates renamed, the third dupe won't match
        $alreadyProcessedKeys = [];

        foreach ($rawChoices as $k => $rawChoice) {
            // If we already came across this exact value name before, we will
            // append the option ID before the name.
            if (in_array($rawChoice[$nameKey], $alreadyProcessedKeys)) {
                // We store it with ID prepended before the name.
                $finalChoices[sprintf('%s (%s)', $rawChoice[$nameKey], $rawChoice[$idKey])] = $rawChoice[$idKey];

                // And if it's the first duplicate (second occurence), we also modify the previous normal one.
                if (isset($finalChoices[$rawChoice[$nameKey]])) {
                    $previousId = $finalChoices[$rawChoice[$nameKey]];
                    $finalChoices = self::replaceArrayKey(
                        $finalChoices,
                        $rawChoice[$nameKey],
                        sprintf('%s (%s)', $rawChoice[$nameKey], $previousId)
                    );
                }
            } else {
                // We store it in the final array normally
                $finalChoices[$rawChoice[$nameKey]] = $rawChoice[$idKey];
            }

            // For next time, we mark that we processed this option
            $alreadyProcessedKeys[] = $rawChoice[$nameKey];

            // And save some memory, we don't need it anymore
            unset($rawChoices[$k]);
        }

        // Order data by displayed value, if desired
        if ($sortByName) {
            self::sortChoicesByLabel($finalChoices);
        }

        return $finalChoices;
    }

    /**
     * Sorts choices by their displayed labels using the current locale by default.
     */
    public static function sortChoicesByLabel(array &$choices, ?string $locale = null): void
    {
        // Compare labels in the selected language and order embedded numbers naturally.
        $collator = new Collator($locale ?? Locale::getDefault());
        $collator->setStrength(Collator::SECONDARY);
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);

        // ICU can only compare valid UTF-8 labels.
        uksort($choices, static function (string $left, string $right) use ($collator): int {
            $result = $collator->compare($left, $right);

            return $result === false ? strnatcasecmp($left, $right) : $result;
        });
    }

    /*
     * Renames a given array key without modifying it's position in the array.
     *
     * @param array $array Array to work on
     * @param string $oldKey Old array key
     * @param string $newKey New array key
     *
     * @return array Array with changed key
     */
    public static function replaceArrayKey($array, $oldKey, $newKey): array
    {
        $keys = array_keys($array);
        $keys[array_search($oldKey, $keys)] = $newKey;

        return array_combine($keys, $array);
    }
}
