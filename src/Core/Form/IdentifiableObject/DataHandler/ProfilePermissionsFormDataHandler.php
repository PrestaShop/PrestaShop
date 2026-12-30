<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler;

use LogicException;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;

/**
 * Updates the permissions of a profile with the rows changed in the form
 */
final class ProfilePermissionsFormDataHandler implements FormDataHandlerInterface
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
    ) {
    }

    public function create(array $data): never
    {
        throw new LogicException('The permissions of a profile can only be updated');
    }

    public function update($id, array $data): void
    {
        $command = new UpdateProfilePermissionsCommand((int) $id);
        if (!empty($data['tab_permissions'])) {
            $command->setTabPermissions($data['tab_permissions']);
        }
        if (!empty($data['module_permissions'])) {
            $command->setModulePermissions($data['module_permissions']);
        }

        $this->commandBus->handle($command);
    }
}
