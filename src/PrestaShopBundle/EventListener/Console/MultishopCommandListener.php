<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\EventListener\Console;

use Closure;
use Doctrine\DBAL\Exception as DoctrineException;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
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

    /**
     * @param Closure(): \Doctrine\DBAL\Connection $connectionFactory
     */
    public function __construct(
        Context $context,
        $rootDir,
        private readonly Closure $connectionFactory,
        private readonly string $databasePrefix
    ) {
        $this->context = $context;
        $this->rootDir = $rootDir;
    }

    public function onConsoleCommand(ConsoleCommandEvent $event)
    {
        if (!$this->isMultistoreUsed()) {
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
     * Replicates the behavior of Shop::isFeatureActive() using Doctrine
     * to avoid direct dependencies on legacy classes.
     *
     * Returns false when the database is unavailable to allow commands
     * that do not require a database connection to run.
     */
    private function isMultistoreUsed(): bool
    {
        try {
            $connection = ($this->connectionFactory)();
            $enabled = $connection->createQueryBuilder()
                ->select('value')
                ->from($this->databasePrefix . 'configuration')
                ->where('name = :name')
                ->setParameter('name', MultistoreConfig::FEATURE_STATUS)
                ->setMaxResults(1)
                ->executeQuery()
                ->fetchOne();

            if (!$enabled) {
                return false;
            }

            $shopCount = $connection->createQueryBuilder()
                ->select('COUNT(*)')
                ->from($this->databasePrefix . 'shop')
                ->executeQuery()
                ->fetchOne();
        } catch (DoctrineException $e) {
            return false;
        }

        return (int) $shopCount > 1;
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
