<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Address;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Address\AddressExtraPropertiesCopier;
use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinition;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionCollection;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionRepositoryInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionShopFilterInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertySqlIndex;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyType;
use PrestaShop\PrestaShop\Core\ExtraProperty\Value\ExtraPropertyWriterInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class AddressExtraPropertiesCopierTest extends TestCase
{
    private Connection&MockObject $connection;
    private ExtraPropertyDefinitionRepositoryInterface&MockObject $repository;
    private ExtraPropertyDefinitionShopFilterInterface&MockObject $filter;
    private ExtraPropertyWriterInterface&MockObject $writer;
    private AddressExtraPropertiesCopier $copier;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->connection->method('quoteIdentifier')->willReturnCallback(static fn (string $identifier): string => '`' . $identifier . '`');
        $this->repository = $this->createMock(ExtraPropertyDefinitionRepositoryInterface::class);
        $this->filter = $this->createMock(ExtraPropertyDefinitionShopFilterInterface::class);
        $this->writer = $this->createMock(ExtraPropertyWriterInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->copier = new AddressExtraPropertiesCopier($this->connection, 'ps_', $this->repository, $this->filter, $this->writer, $this->logger);
    }

    public function testReadPreservesHiddenAndCoreValuesUsingTheNativeShopFilter(): void
    {
        $hidden = new ExtraPropertyDefinition('address', 'hidden', moduleName: 'copytest', associatedShopIds: [2]);
        $flag = new ExtraPropertyDefinition('address', 'flag', type: ExtraPropertyType::BOOL);
        $unavailable = new ExtraPropertyDefinition('address', 'unavailable', associatedShopIds: [99]);
        $unrelated = new ExtraPropertyDefinition('product', 'unrelated');
        $this->repository->method('getAllDefinitions')->willReturn(new ExtraPropertyDefinitionCollection([$hidden, $flag, $unavailable, $unrelated]));
        $this->filter->expects($this->once())
            ->method('filterByShopConstraint')
            ->with($this->callback(static fn (ExtraPropertyDefinitionCollection $definitions): bool => count($definitions) === 3), ShopConstraint::allShops())
            ->willReturn(new ExtraPropertyDefinitionCollection([$hidden, $flag]));
        $this->connection->expects($this->once())
            ->method('fetchAssociative')
            ->with('SELECT `copytest_hidden`, `flag` FROM `ps_address_extra` WHERE `id_address` = :addressId', ['addressId' => 12])
            ->willReturn(['copytest_hidden' => 'private value', 'flag' => '0']);

        $this->assertSame([
            'copytest' => ['hidden' => 'private value'],
            '_core' => ['flag' => false],
        ], $this->copier->read(12));
    }

    public function testReadPreservesEncodedJson(): void
    {
        $this->prepareRead(new ExtraPropertyDefinitionCollection([
            new ExtraPropertyDefinition('address', 'json_string', type: ExtraPropertyType::JSON),
            new ExtraPropertyDefinition('address', 'json_object', type: ExtraPropertyType::JSON),
        ]));
        $this->connection->method('fetchAssociative')->willReturn([
            'json_string' => '"hello"',
            'json_object' => '{}',
        ]);

        $this->assertSame([
            '_core' => ['json_string' => '"hello"', 'json_object' => '{}'],
        ], $this->copier->read(12));
    }

    public function testReadDoesNotQueryStorageWhenNoDefinitionsAreAvailable(): void
    {
        $this->prepareRead(ExtraPropertyDefinitionCollection::empty());
        $this->connection->expects($this->never())->method('fetchAssociative');

        $this->assertSame([], $this->copier->read(12));
    }

    public function testReadDoesNotInventValuesWhenTheOriginalHasNoExtraRow(): void
    {
        $this->prepareRead(new ExtraPropertyDefinitionCollection([new ExtraPropertyDefinition('address', 'note')]));
        $this->connection->method('fetchAssociative')->willReturn(false);

        $this->assertSame([], $this->copier->read(12));
    }

    public function testReadPropagatesDatabaseFailuresInsteadOfReturningDefaults(): void
    {
        $this->prepareRead(new ExtraPropertyDefinitionCollection([new ExtraPropertyDefinition('address', 'note')]));
        $this->connection->method('fetchAssociative')->willThrowException(new DBALException('Read failed'));
        $this->logger->expects($this->once())->method('error')->with(
            'Unable to read address extra properties. Read failed',
            $this->callback(static fn (array $context): bool => $context['object_id'] === 12 && $context['exception'] instanceof DBALException)
        );
        $this->expectException(AddressException::class);

        $this->copier->read(12);
    }

    /**
     * @dataProvider getExplicitValues
     */
    public function testCopyPreservesExplicitChangesAndOnlyWritesMissingProperties(mixed $explicitValue): void
    {
        $original = [
            'copytest' => ['changed' => 'old', 'hidden' => 'private'],
            '_core' => ['note' => 'core value'],
        ];
        $modified = ['copytest' => ['changed' => $explicitValue, 'hidden' => 'skipped edit']];
        $constraint = ShopConstraint::shop(1);
        $changed = new ExtraPropertyDefinition('address', 'changed', moduleName: 'copytest');
        $hidden = new ExtraPropertyDefinition('address', 'hidden', moduleName: 'copytest', associatedShopIds: [2]);
        $note = new ExtraPropertyDefinition('address', 'note');
        $definitions = new ExtraPropertyDefinitionCollection([$changed, $hidden, $note]);
        $this->repository->method('getAllDefinitions')->willReturn($definitions);
        $this->filter->expects($this->once())
            ->method('filterByShopConstraint')
            ->with($this->equalTo($definitions), $constraint)
            ->willReturn(new ExtraPropertyDefinitionCollection([$changed, $note]));
        $this->writer->expects($this->once())->method('writeAll')->with('address', 'id_address', 42, [
            'copytest' => ['hidden' => 'private'],
            '_core' => ['note' => 'core value'],
        ], ShopConstraint::allShops());

        $this->copier->copy(42, $original, $modified, $constraint);

        $this->assertSame('old', $original['copytest']['changed']);
        $this->assertSame($explicitValue, $modified['copytest']['changed']);
    }

    public static function getExplicitValues(): iterable
    {
        yield 'false' => [false];
        yield 'empty string' => [''];
        yield 'null' => [null];
    }

    public function testCopyPreservesStoredFalseEmptyAndNullValues(): void
    {
        $this->repository->method('getAllDefinitions')->willReturn(new ExtraPropertyDefinitionCollection([
            new ExtraPropertyDefinition('address', 'flag', type: ExtraPropertyType::BOOL, moduleName: 'copytest'),
            new ExtraPropertyDefinition('address', 'note', moduleName: 'copytest'),
            new ExtraPropertyDefinition('address', 'nullable', moduleName: 'copytest'),
        ]));
        $original = ['copytest' => ['flag' => false, 'note' => '', 'nullable' => null]];
        $this->writer->expects($this->once())->method('writeAll')
            ->with('address', 'id_address', 42, $original, ShopConstraint::allShops());

        $this->copier->copy(42, $original, []);
    }

    public function testCopyDoesNotWriteWhenThereIsNothingToPreserve(): void
    {
        $this->prepareRead(new ExtraPropertyDefinitionCollection([new ExtraPropertyDefinition('address', 'note')]));
        $this->writer->expects($this->never())->method('writeAll');

        $this->copier->copy(42, [], []);
        $this->copier->copy(42, ['_core' => ['note' => 'old']], ['_core' => ['note' => null]], ShopConstraint::allShops());
    }

    public function testCopyRejectsAnUnchangedUniqueValueBeforeWriting(): void
    {
        $this->repository->method('getAllDefinitions')->willReturn(new ExtraPropertyDefinitionCollection([
            new ExtraPropertyDefinition('address', 'reference', sqlIndex: ExtraPropertySqlIndex::UNIQUE),
        ]));
        $this->writer->expects($this->never())->method('writeAll');

        $this->expectException(AddressException::class);
        $this->expectExceptionMessage('Cannot copy unique address extra property "reference".');
        $this->copier->copy(42, ['_core' => ['reference' => 'REF-12']], []);
    }

    public function testCopyPropagatesDatabaseFailures(): void
    {
        $this->repository->method('getAllDefinitions')->willReturn(new ExtraPropertyDefinitionCollection([
            new ExtraPropertyDefinition('address', 'note'),
        ]));
        $this->writer->method('writeAll')->willThrowException(new DBALException('Write failed'));
        $this->logger->expects($this->once())->method('error')->willThrowException(new RuntimeException('Logger unavailable'));
        $this->expectException(AddressException::class);
        $this->expectExceptionMessage('Unable to copy extra properties to address "42".');

        $this->copier->copy(42, ['_core' => ['note' => 'value']], []);
    }

    private function prepareRead(ExtraPropertyDefinitionCollection $definitions): void
    {
        $this->repository->method('getAllDefinitions')->willReturn($definitions);
        $this->filter->method('filterByShopConstraint')->willReturn($definitions);
    }
}
