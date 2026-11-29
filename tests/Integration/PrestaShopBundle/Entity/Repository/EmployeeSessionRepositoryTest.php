<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Entity\Repository;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\Session\Repository\CustomerSessionRepository;
use PrestaShop\PrestaShop\Adapter\Session\Repository\EmployeeSessionRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShopBundle\Entity\Employee\Employee;
use PrestaShopBundle\Entity\Employee\EmployeeSession;
use PrestaShopBundle\Entity\Repository\EmployeeRepository;
use PrestaShopBundle\EventListener\Admin\EmployeeSessionSubscriber;
use PrestaShopBundle\Security\Admin\EmployeeProvider;
use PrestaShopBundle\Security\Admin\TokenAttributes;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmployeeSessionRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private EmployeeRepository $employeeRepository;
    private EmployeeSessionRepository $sessionRepository;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $container = self::getContainer();
        $this->entityManager = $container->get('doctrine.orm.default_entity_manager');
        $this->employeeRepository = $container->get(EmployeeRepository::class);
        $this->sessionRepository = $container->get('prestashop.adapter.security.repository.employee_session_repository');
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $connection = $this->entityManager->getConnection();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    public function testSessionCreationAndValidationDoNotInitializeCollection(): void
    {
        // Keep the garbage collector out of this transactional test.
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->method('get')->willReturn(time());
        $configuration->expects($this->never())->method('set');

        $employee = $this->employeeRepository->loadEmployeeByIdentifier('test@prestashop.com');
        self::assertInstanceOf(Employee::class, $employee);
        $sessions = $this->assertUninitializedCollection($employee->getSessions());

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUserIdentifier')->willReturn($employee->getUserIdentifier());
        $createdSession = null;
        $token->expects($this->once())->method('setAttribute')
            ->with(TokenAttributes::EMPLOYEE_SESSION, $this->callback(
                static function (EmployeeSession $session) use (&$createdSession): bool {
                    $createdSession = $session;

                    return true;
                }
            ));
        $event = $this->createMock(AuthenticationTokenCreatedEvent::class);
        $event->method('getAuthenticatedToken')->willReturn($token);

        $subscriber = new EmployeeSessionSubscriber(
            $this->createStub(EmployeeProvider::class),
            $this->employeeRepository,
            $this->entityManager,
            $this->createStub(Security::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(LegacyContext::class),
            $this->createStub(CsrfTokenManagerInterface::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(ConfigurationInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(EmployeeContextBuilder::class),
            $configuration,
            $this->createMock(EmployeeSessionRepository::class),
            $this->createMock(CustomerSessionRepository::class),
        );
        $subscriber->createEmployeeSession($event);

        self::assertInstanceOf(EmployeeSession::class, $createdSession);
        $this->assertUninitializedCollection($sessions);
        self::assertSame($employee, $createdSession->getEmployee());
        self::assertTrue($sessions->unwrap()->contains($createdSession));
        self::assertGreaterThan(0, $createdSession->getDateAdd()->getTimestamp());
        self::assertGreaterThan(0, $createdSession->getDateUpd()->getTimestamp());
        $sessionId = $createdSession->getId();
        $employeeId = $employee->getId();
        self::assertSame($createdSession->getToken(), $this->sessionRepository->getSessionToken($sessionId, $employeeId));
        self::assertFalse($this->sessionRepository->getSessionToken($sessionId, $employeeId + 1));
        $this->assertUninitializedCollection($sessions);

        // The refresh path must also leave sessions lazy and reload the owning relation correctly.
        $this->entityManager->clear();
        $employee = $this->employeeRepository->loadEmployeeByIdentifier('test@prestashop.com', true);
        $this->assertUninitializedCollection($employee->getSessions());
        $reloadedSession = $this->entityManager->find(EmployeeSession::class, $sessionId);
        self::assertSame($employee, $reloadedSession->getEmployee());
        self::assertTrue($employee->getSessions()->contains($reloadedSession));

        // Direct writes must be visible even if Doctrine still manages the session entity.
        $connection = $this->entityManager->getConnection();
        $connection->update(_DB_PREFIX_ . 'employee_session', ['token' => 'AbCdEf'], ['id_employee_session' => $sessionId]);
        self::assertSame('AbCdEf', $this->sessionRepository->getSessionToken($sessionId, $employeeId));
        $connection->update(_DB_PREFIX_ . 'employee_session', ['token' => null], ['id_employee_session' => $sessionId]);
        self::assertNull($this->sessionRepository->getSessionToken($sessionId, $employeeId));
        $connection->delete(_DB_PREFIX_ . 'employee_session', ['id_employee_session' => $sessionId]);
        self::assertFalse($this->sessionRepository->getSessionToken($sessionId, $employeeId));
    }

    private function assertUninitializedCollection(Collection $collection): PersistentCollection
    {
        self::assertInstanceOf(PersistentCollection::class, $collection);
        self::assertFalse($collection->isInitialized());

        return $collection;
    }
}
