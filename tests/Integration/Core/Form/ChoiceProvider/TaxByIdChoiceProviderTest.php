<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Form\ChoiceProvider;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\TaxByIdChoiceProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TaxByIdChoiceProviderTest extends KernelTestCase
{
    public function testSoftDeletedTaxIsExcludedEvenWhenActive(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $prefix = self::getContainer()->getParameter('database_prefix');
        $provider = new TaxByIdChoiceProvider($connection, $prefix, 1);

        // Isolate the tax and its translation from other tests.
        $connection->beginTransaction();
        try {
            // An active tax is available when creating a rule.
            $connection->insert($prefix . 'tax', ['rate' => 21, 'active' => 1, 'deleted' => 0]);
            $taxId = (int) $connection->lastInsertId();
            $connection->insert($prefix . 'tax_lang', ['id_tax' => $taxId, 'id_lang' => 1, 'name' => 'Tax choice test']);
            self::assertContains($taxId, $provider->getChoices());

            // Taxes used in orders can remain active after soft deletion.
            $connection->update($prefix . 'tax', ['deleted' => 1], ['id_tax' => $taxId]);
            self::assertNotContains($taxId, $provider->getChoices());
        } finally {
            $connection->rollBack();
        }
    }
}
