<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission\CommandHandler;

use Access;
use PrestaShop\PrestaShop\Adapter\Module\Repository\ModuleRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateModulePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\CommandHandler\UpdateModulePermissionsHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\PermissionUpdateException;
use Profile;

/**
 * Updates permissions for modules using legacy object model
 *
 * @internal
 */
#[AsCommandHandler]
final class UpdateModulePermissionsHandler implements UpdateModulePermissionsHandlerInterface
{
    /**
     * Access::updateLgcModuleAccess() applies the permission to every module with this id
     */
    private const ALL_MODULES_ID = -1;

    public function __construct(
        private readonly ModuleRepository $moduleRepository,
    ) {
    }

    /**
     * @param UpdateModulePermissionsCommand $command
     *
     * @throws ModuleNotFoundException
     * @throws PermissionUpdateException
     * @throws ProfileNotFoundException
     */
    public function handle(UpdateModulePermissionsCommand $command): void
    {
        $profileId = $command->getProfileId()->getValue();
        if (!Profile::existsInDatabase($profileId, 'profile')) {
            throw new ProfileNotFoundException(sprintf('Profile with id "%d" was not found', $profileId));
        }

        if (self::ALL_MODULES_ID !== $command->getModuleId()->getValue()) {
            $this->moduleRepository->assertModuleExists($command->getModuleId());
        }

        $result = (new Access())->updateLgcModuleAccess(
            $profileId,
            $command->getModuleId()->getValue(),
            $command->getPermission()->getValue(),
            $command->isActive()
        );

        if ('error' === $result) {
            throw new PermissionUpdateException('Failed to update module permissions');
        }
    }
}
