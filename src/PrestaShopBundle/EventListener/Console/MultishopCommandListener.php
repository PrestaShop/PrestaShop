<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\EventListener\Console;

use PrestaShop\PrestaShop\Adapter\Feature\MultistoreFeature;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShopException;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Input\InputOption;

/**
 * Registers multishop options and sets the shop context.
 */
class MultishopCommandListener
{
    public $context;

    /**
     * Path to root dir, needed to require config file.
     *
     * @var string
     */
    public $rootDir;

    public function __construct(
        Context $context,
        string $rootDir,
        private readonly MultistoreFeature $multistoreFeature,
    ) {
        $this->context = $context;
        $this->rootDir = $rootDir;
    }

    public function onConsoleCommand(ConsoleCommandEvent $event)
    {
        // The multistore check uses the legacy database, which may be unavailable during CLI bootstrap.
        try {
            if (!$this->multistoreFeature->isUsed()) {
                return;
            }
        } catch (PrestaShopException $e) {
            // Allow CLI commands to continue when the multistore check fails.
            return;
        }

        $command = $event->getCommand();
        $command->addOption('id_shop', null, InputOption::VALUE_OPTIONAL, 'Specify shop context.');
        $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL, 'Specify shop group context.');

        $input = $event->getInput();
        $input->bind($command->getDefinition());

        $id_shop = $input->getOption('id_shop');
        $id_shop_group = $input->getOption('id_shop_group');

        if ($id_shop && $id_shop_group) {
            throw new LogicException('Do not specify an ID shop and an ID group shop at the same time.');
        }

        if ($id_shop) {
            // Unfortunately, there is SQL requests executed in the legacy. I have to include the config file.
            $this->fixUnloadedConfig();
            $this->context->setShopContext($id_shop);
        }
        if ($id_shop_group) {
            $this->context->setShopGroupContext($id_shop_group);
        }
    }

    /**
     * This function is an hack.
     * Calling setShopContext will trigger a sql request, we need to be sure the config is properly loaded.
     */
    private function fixUnloadedConfig()
    {
        if (!defined('_DB_PREFIX_')) {
            require_once $this->rootDir . '/../config/config.inc.php';
        }
    }
}
