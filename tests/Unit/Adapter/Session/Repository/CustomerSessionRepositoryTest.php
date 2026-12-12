<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Session\Repository;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Session\Repository\CustomerSessionRepository;
use PrestaShop\PrestaShop\Core\Domain\Exception\BulkCommandExceptionInterface;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotBulkDeleteCustomerSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotDeleteCustomerSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\SessionNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Security\ValueObject\CustomerSessionId;

class CustomerSessionRepositoryTest extends TestCase
{
    public function testBulkDeleteContinuesPastUnknownIdsAndReportsEachFailure(): void
    {
        $notFound = new SessionNotFoundException('CustomerSession #999999 was not found');
        $cannotDelete = new CannotDeleteCustomerSessionException('Session #25 could not be deleted');

        $repository = $this->createPartialMock(CustomerSessionRepository::class, ['delete']);
        $deletedIds = [];
        $repository->expects($this->exactly(4))->method('delete')->willReturnCallback(
            static function (CustomerSessionId $sessionId) use (&$deletedIds, $notFound, $cannotDelete): void {
                match ($sessionId->getValue()) {
                    999999 => throw $notFound,
                    25 => throw $cannotDelete,
                    default => $deletedIds[] = $sessionId->getValue(),
                };
            }
        );

        try {
            $repository->bulkDelete([
                new CustomerSessionId(23),
                new CustomerSessionId(999999),
                new CustomerSessionId(24),
                new CustomerSessionId(25),
            ]);
            self::fail('A bulk delete with failed ids must throw');
        } catch (CannotBulkDeleteCustomerSessionException $e) {
            self::assertInstanceOf(BulkCommandExceptionInterface::class, $e);
            self::assertSame([999999, 25], $e->getSessionIds());
            self::assertSame([$notFound, $cannotDelete], $e->getExceptions());
        }

        // The sessions before and after the unknown id are deleted
        self::assertSame([23, 24], $deletedIds);
    }

    public function testBulkDeleteWithOnlyKnownIdsDoesNotThrow(): void
    {
        $repository = $this->createPartialMock(CustomerSessionRepository::class, ['delete']);
        $repository->expects($this->exactly(2))->method('delete');

        $repository->bulkDelete([new CustomerSessionId(23), new CustomerSessionId(24)]);
    }
}
