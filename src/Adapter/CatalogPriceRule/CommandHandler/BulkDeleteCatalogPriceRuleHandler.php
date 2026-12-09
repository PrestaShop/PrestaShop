<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\CatalogPriceRule\CommandHandler;

use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\AbstractBulkCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\BulkDeleteCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\CommandHandler\BulkDeleteCatalogPriceRuleHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\BulkCatalogPriceRuleException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CannotDeleteCatalogPriceRuleException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CatalogPriceRuleException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CatalogPriceRuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\ValueObject\CatalogPriceRuleId;
use PrestaShop\PrestaShop\Core\Domain\Exception\BulkCommandExceptionInterface;
use PrestaShopException;
use SpecificPriceRule;

/**
 * Deletes catalog prices rules in bulk action using legacy object model
 */
#[AsCommandHandler]
final class BulkDeleteCatalogPriceRuleHandler extends AbstractBulkCommandHandler implements BulkDeleteCatalogPriceRuleHandlerInterface
{
    /**
     * {@inheritdoc}
     */
    public function handle(BulkDeleteCatalogPriceRuleCommand $command)
    {
        $this->handleBulkAction($command->getCatalogPriceRuleIds(), CatalogPriceRuleException::class);
    }

    /**
     * @param CatalogPriceRuleId $id
     */
    protected function handleSingleAction(mixed $id, mixed $command): void
    {
        try {
            $specificPriceRule = new SpecificPriceRule($id->getValue());
            if ($specificPriceRule->id !== $id->getValue()) {
                throw new CatalogPriceRuleNotFoundException(sprintf('SpecificPriceRule with id "%s" was not found.', $id->getValue()));
            }
            $deleted = $specificPriceRule->delete();
        } catch (PrestaShopException $e) {
            throw new CatalogPriceRuleException(sprintf('An error occurred when deleting SpecificPriceRule object with id "%s".', $id->getValue()), 0, $e);
        }

        if (!$deleted) {
            throw new CannotDeleteCatalogPriceRuleException(sprintf('Cannot delete SpecificPriceRule object with id "%s".', $id->getValue()), CannotDeleteCatalogPriceRuleException::FAILED_DELETE);
        }
    }

    protected function buildBulkException(array $caughtExceptions): BulkCommandExceptionInterface
    {
        return new BulkCatalogPriceRuleException(
            $caughtExceptions,
            'Errors occurred during catalog price rule bulk delete action',
            BulkCatalogPriceRuleException::FAILED_BULK_DELETE
        );
    }

    protected function supports($id): bool
    {
        return $id instanceof CatalogPriceRuleId;
    }
}
