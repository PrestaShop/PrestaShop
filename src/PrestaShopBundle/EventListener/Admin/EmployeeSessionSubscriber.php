<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\EventListener\Admin;

use Doctrine\ORM\EntityManagerInterface;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\Session\Repository\CustomerSessionRepository;
use PrestaShop\PrestaShop\Adapter\Session\Repository\EmployeeSessionRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Entity\Employee\Employee;
use PrestaShopBundle\Entity\Employee\EmployeeSession;
use PrestaShopBundle\Entity\Repository\EmployeeRepository;
use PrestaShopBundle\Security\Admin\EmployeeProvider;
use PrestaShopBundle\Security\Admin\TokenAttributes;
use PrestaShopBundle\Service\Routing\Router;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\FormLoginAuthenticator;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * This subscriber watches the various authentication events and saves or removes persisted
 * Employee sessions accordingly. It also handles successful login logging and maintains
 * backward compatibility with the legacy cookie.
 */
class EmployeeSessionSubscriber implements EventSubscriberInterface
{
    use TargetPathTrait;

    private const SESSION_LAST_CLEANUP_CONFIGURATION_KEY = 'PS_SESSION_LAST_CLEANUP';
    private const SESSION_CLEANUP_INTERVAL = 86400;

    public function __construct(
        private readonly EmployeeProvider $employeeProvider,
        private readonly EmployeeRepository $employeeRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
        private readonly LegacyContext $legacyContext,
        private readonly CsrfTokenManagerInterface $tokenManager,
        private readonly RouterInterface $router,
        private readonly ConfigurationInterface $configuration,
        private readonly TranslatorInterface $translator,
        private readonly EmployeeContextBuilder $employeeContextBuilder,
        private readonly ShopConfigurationInterface $shopConfiguration,
        #[Autowire(
            service: 'prestashop.adapter.security.repository.employee_session_repository',
            lazy: true,
        )]
        private readonly EmployeeSessionRepository $employeeSessionRepository,
        #[Autowire(
            service: 'prestashop.adapter.security.repository.customer_session_repository',
            lazy: true,
        )]
        private readonly CustomerSessionRepository $customerSessionRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AuthenticationTokenCreatedEvent::class => 'createEmployeeSession',
            LoginSuccessEvent::class => 'onLoginSuccess',
            // Must be executed after the firewall listener
            KernelEvents::REQUEST => [['onKernelRequest', 7]],
            KernelEvents::RESPONSE => 'onKernelResponse',
            LogoutEvent::class => 'onLogout',
            TokenDeauthenticatedEvent::class => 'cleanEmployeeSessions',
        ];
    }

    public function createEmployeeSession(AuthenticationTokenCreatedEvent $event): void
    {
        $this->clearOutdatedSessions();

        // Load doctrine employee because the event may contain an unserialized object not recognized by the Entity manager
        $employee = $this->employeeRepository->loadEmployeeByIdentifier($event->getAuthenticatedToken()->getUserIdentifier());

        // Create new employee session
        $employeeSession = new EmployeeSession();
        $employeeSession->setToken(sha1(time() . uniqid()));
        $employeeSession->setEmployee($employee);
        // Append the new session without initializing the existing collection.
        $employee->getSessions()->add($employeeSession);
        $this->entityManager->persist($employeeSession);
        $this->entityManager->flush();

        // Update EmployeeContextBuilder so the EmployeeContext is ready to be built in early request events,
        // like in ShopContextSubscriber::initShopContextOnLogin for example
        $this->employeeContextBuilder->setEmployeeId($employee->getId());

        // Set the EmployeeSession as a token attribute so that it is serialized in the session
        $event->getAuthenticatedToken()->setAttribute(TokenAttributes::EMPLOYEE_SESSION, $employeeSession);
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        // At the end of login success Symfony has a mechanism that removes all CSRF tokens for security, but it means it also remove
        // our CSRF token used for URL token validation, thus the redirect url will be invalid and display a compromised page To avoid
        // this we replace the URL token at the last minute with a fresh token that will be valid for the redirected url
        $eventResponse = $event->getResponse();
        if ($eventResponse instanceof RedirectResponse) {
            $tokenizedUrl = Router::generateTokenizedUrl($eventResponse->getTargetUrl(), $this->tokenManager->refreshToken($event->getAuthenticatedToken()->getUserIdentifier())->getValue());
            $eventResponse->setTargetUrl($tokenizedUrl);
            $event->setResponse($eventResponse);
        }

        // Save the IP used when the user logged in
        if ((bool) $this->configuration->get('PS_COOKIE_CHECKIP')) {
            $requestIpAddress = $event->getRequest()->getClientIp();
            $event->getAuthenticatedToken()->setAttribute(TokenAttributes::IP_ADDRESS, $requestIpAddress);
        }

        // Update the cookie after successful login
        $this->updateLegacyCookie($event->getRequest(), true);

        $this->logSuccessfulLogin($event);
    }

    private function logSuccessfulLogin(LoginSuccessEvent $event): void
    {
        try {
            if (!($event->getAuthenticator() instanceof FormLoginAuthenticator)) {
                return;
            }

            $employee = $event->getUser();

            if (!$employee instanceof Employee) {
                return;
            }

            $this->logger->info(
                $this->translator->trans(
                    'Back office connection from %ip%',
                    ['%ip%' => $event->getRequest()->getClientIp()],
                    'Admin.Advparameters.Feature'
                ),
                [
                    'allow_duplicate' => true,
                    'id_employee' => $employee->getId(),
                ]
            );
        } catch (Throwable) {
            // Logging must not prevent a successful login.
        }
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$this->security->getUser() instanceof Employee) {
            return;
        }

        $employeeSession = $this->getEmployeeSessionFromToken();
        if (!$employeeSession instanceof EmployeeSession) {
            $this->logger->debug('User is logout because no EmployeeSession was found in token');
            $this->logoutAndStopEvent($event);

            return;
        }

        /** @var Employee $employee */
        $employee = $this->security->getUser();
        // Check that session is still persisted and matches the initial saved token
        $sessionToken = $this->employeeSessionRepository->getSessionToken($employeeSession->getId(), $employee->getId());
        if ($sessionToken === false || $sessionToken !== $employeeSession->getToken()) {
            $this->logger->debug(sprintf('Employee lo longer has this session token: %d:%s', $employeeSession->getId(), $employeeSession->getToken()));
            $this->logoutAndStopEvent($event);

            return;
        }

        if ((bool) $this->configuration->get('PS_COOKIE_CHECKIP') && $this->getIpAddressFromToken() !== $event->getRequest()->getClientIp()) {
            $this->logger->debug('Employee IP Address does not match with the expected one');
            $this->logoutAndStopEvent($event);

            return;
        }

        // Update the legacy cookie on each request in case it has been modified, this way we make sure the legacy modules and
        // legacy controllers that rely on it always have up-to-date info
        $this->updateLegacyCookie($event->getRequest());
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $this->legacyContext->getContext()->cookie->write();
    }

    public function cleanEmployeeSessions(TokenDeauthenticatedEvent $event): void
    {
        /** @var Employee $employee */
        $employee = $this->employeeProvider->loadUserByIdentifier($event->getOriginalToken()->getUserIdentifier());
        if ($employee instanceof Employee) {
            // If the employee has been forcefully deauthenticated, it is safe to assume that all his related sessions
            // can no longer be considered safe, so they are all removed, thus the employee will be logged out on all
            // their devices
            $employee->removeAllSessions();
            $this->entityManager->flush();
        }
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()->getUser();
        $employeeSession = $this->getEmployeeSessionFromToken();
        if ($employeeSession instanceof EmployeeSession) {
            // Fetch the Doctrine employee to modify the DB content
            /** @var Employee $employee */
            $employee = $this->employeeProvider->loadUserByIdentifier($user->getUserIdentifier());
            $employee->removeSessionById($employeeSession->getId());
            $this->entityManager->flush();
        }

        // Logout cookie for backward compatibility
        $this->legacyContext->getContext()->cookie->logout();
    }

    private function clearOutdatedSessions(): void
    {
        // Session cleanup is triggered by Back Office logins and, after a successful cleanup,
        // is skipped for the next 24 hours to avoid running maintenance queries on every authentication.
        if (!$this->shouldClearOutdatedSessions()) {
            return;
        }

        $cleanupSucceeded = true;

        try {
            $this->employeeSessionRepository->clearOutdatedSessions();
        } catch (Throwable $e) {
            $cleanupSucceeded = false;
            $this->logger->warning(
                'Failed to clear outdated employee sessions.',
                ['exception' => $e],
            );
        }

        try {
            $this->customerSessionRepository->clearOutdatedSessions();
        } catch (Throwable $e) {
            $cleanupSucceeded = false;
            $this->logger->warning(
                'Failed to clear outdated customer sessions.',
                ['exception' => $e],
            );
        }

        // Update the last cleanup time only if both employee and customer cleanups succeeded,
        // so a failed cleanup can be retried on the next Back Office login.
        if (!$cleanupSucceeded) {
            return;
        }

        try {
            // Store the cleanup timestamp globally because session cleanup is installation-wide,
            // regardless of the current multistore context.
            $this->shopConfiguration->set(
                self::SESSION_LAST_CLEANUP_CONFIGURATION_KEY,
                time(),
                ShopConstraint::allShops(),
            );
        } catch (Throwable $e) {
            $this->logger->warning(
                'Failed to update the last session cleanup time.',
                ['exception' => $e],
            );
        }
    }

    private function shouldClearOutdatedSessions(): bool
    {
        try {
            $lastCleanup = (int) $this->shopConfiguration->get(
                self::SESSION_LAST_CLEANUP_CONFIGURATION_KEY,
                0,
                ShopConstraint::allShops(),
            );
        } catch (Throwable $e) {
            $this->logger->warning(
                'Failed to read the last session cleanup time.',
                ['exception' => $e],
            );

            return true;
        }

        return $lastCleanup === 0
            || time() - $lastCleanup >= self::SESSION_CLEANUP_INTERVAL;
    }

    protected function logoutAndStopEvent(RequestEvent $event): void
    {
        // Logout the user
        $this->security->logout(false);

        // Set the redirection so the process stops right away
        $event->setResponse(new RedirectResponse($this->router->generate('admin_login')));

        // Save the target path so the next login will redirect to the url requested at the moment of the logout, avoid saving
        // ajax requests or not GET request because the redirection would fail
        if ($event->getRequest()->hasSession() && $event->getRequest()->isMethodSafe() && !$event->getRequest()->isXmlHttpRequest()) {
            $this->saveTargetPath($event->getRequest()->getSession(), 'main', $event->getRequest()->getUri());
        }

        // Stop the event propagation, nothing more needs to happen except for redirection, and it prevents the event to
        // keep travelling and be caught by other unwanted listeners (like the TokenizedUrlsListener)
        $event->stopPropagation();

        $session = $event->getRequest()->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('warning', $this->translator->trans('You have been logged out for security reasons', [], 'Admin.Login.Feature'));
        }
    }

    protected function getEmployeeSessionFromToken(): ?EmployeeSession
    {
        if (!$this->security->getToken()?->hasAttribute(TokenAttributes::EMPLOYEE_SESSION)) {
            return null;
        }

        return $this->security->getToken()->getAttribute(TokenAttributes::EMPLOYEE_SESSION);
    }

    protected function getIpAddressFromToken(): ?string
    {
        if (!$this->security->getToken()?->hasAttribute(TokenAttributes::IP_ADDRESS)) {
            return null;
        }

        return $this->security->getToken()->getAttribute(TokenAttributes::IP_ADDRESS);
    }

    /**
     * Update legacy cookie for backward compatibility, values are always set but we only
     * write it on login success.
     */
    protected function updateLegacyCookie(Request $request, bool $write = false): void
    {
        $legacyCookie = $this->legacyContext->getContext()->cookie;

        // Mimic AdminLogin login action
        $legacyCookie->remote_addr = (int) ip2long($request->getClientIp());
        $employee = $this->security->getUser();
        if ($employee instanceof Employee) {
            $legacyCookie->id_employee = $employee->getId();
            $legacyCookie->email = $employee->getEmail();
            $legacyCookie->profile = $employee->getProfile()->getId();
            $legacyCookie->passwd = $employee->getPassword();
            $legacyCookie->id_lang = $employee->getDefaultLanguage()->getId();
        }

        // Mimic Cookie::registerSession behaviour
        $employeeSession = $this->getEmployeeSessionFromToken();
        if ($employeeSession instanceof EmployeeSession) {
            $legacyCookie->session_id = $employeeSession->getId();
            $legacyCookie->session_token = $employeeSession->getToken();
        }

        if ($write) {
            $legacyCookie->write();
        }
    }
}
