<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataProvider;

/**
 * The form data only holds the rows changed by the user, so there is none when the page opens.
 * The current permissions are options of the form, see ProfilePermissionsFormOptionsProvider.
 */
final class ProfilePermissionsFormDataProvider implements FormDataProviderInterface
{
    public function getData($id): array
    {
        return $this->getDefaultData();
    }

    public function getDefaultData(): array
    {
        return [
            'tab_permissions' => [],
            'module_permissions' => [],
        ];
    }
}
