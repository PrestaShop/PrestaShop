<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\EventListener\Admin;

use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class DatabaseToolsListener
{
    public function __construct(
        private readonly ShopConfigurationInterface $configuration,
    ) {
    }

    public function onKernelController(ControllerEvent $event): void
    {
        // Use the matched route, including shared actions such as grid search.
        $controller = $event->getRequest()->attributes->get('_legacy_controller');
        if (!in_array($controller, ['AdminRequestSql', 'AdminBackup'], true)) {
            return;
        }

        if ($this->configuration->get('_PS_DISABLE_BO_DATABASE_TOOLS_', null, ShopConstraint::allShops())) {
            throw new AccessDeniedHttpException('Back office database tools are disabled.');
        }
    }
}
