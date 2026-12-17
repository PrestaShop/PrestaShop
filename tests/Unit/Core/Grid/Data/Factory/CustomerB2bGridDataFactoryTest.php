<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CustomerB2bGridDataFactory;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShopBundle\Entity\Enum\CustomerB2bStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

class CustomerB2bGridDataFactoryTest extends TestCase
{
    private TranslatorInterface&Stub $translator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->translator = $this->createStub(TranslatorInterface::class);
        $this->translator
            ->method('trans')
            ->willReturnArgument(0);
    }

    public static function getMultipleRolesFlags(): iterable
    {
        yield 'integers' => [0, 1];
        yield 'numeric strings' => ['0', '1'];
    }

    public static function getStatuses(): iterable
    {
        foreach (CustomerB2bStatus::cases() as $status) {
            yield $status->name => [$status];
        }
    }

    #[DataProvider('getMultipleRolesFlags')]
    public function testMultipleRolesReplaceTheRole(int|string $singleRoleFlag, int|string $multipleRolesFlag): void
    {
        $records = $this->getRecords([
            $this->createRecord(role: 'Buyer', hasMultipleRoles: $singleRoleFlag),
            $this->createRecord(role: 'Admin', hasMultipleRoles: $multipleRolesFlag),
        ]);

        $this->assertSame('Buyer', $records[0]['role']);
        $this->assertSame('Multiple', $records[1]['role']);
    }

    #[DataProvider('getStatuses')]
    public function testStatusLabelIsTheTranslatedStatus(CustomerB2bStatus $status): void
    {
        $records = $this->getRecords([
            $this->createRecord(status: $status),
        ]);

        $this->assertSame($status->trans($this->translator), $records[0]['status_label']);
    }

    /**
     * @param array<int, array<string, mixed>> $records
     *
     * @return array<int, array<string, mixed>>
     */
    private function getRecords(array $records): array
    {
        $dataFactory = $this->createStub(GridDataFactoryInterface::class);
        $dataFactory
            ->method('getData')
            ->willReturn(new GridData(new RecordCollection($records), \count($records)));

        return (new CustomerB2bGridDataFactory($dataFactory, $this->translator))
            ->getData($this->createStub(SearchCriteriaInterface::class))
            ->getRecords()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function createRecord(CustomerB2bStatus $status = CustomerB2bStatus::ACTIVE, ?string $role = null, int|string $hasMultipleRoles = 0): array
    {
        return [
            'status' => $status->value,
            'role' => $role,
            'has_multiple_roles' => $hasMultipleRoles,
        ];
    }
}
