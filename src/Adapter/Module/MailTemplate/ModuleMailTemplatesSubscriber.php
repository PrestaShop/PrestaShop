<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Module\MailTemplate;

use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\MailTemplate\Command\GenerateThemeMailTemplatesCommand;
use PrestaShopBundle\Entity\Repository\LangRepository;
use PrestaShopBundle\Event\ModuleManagementEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Throwable;

/**
 * Generates the mail templates of an installed or upgraded module, in every language of the shop.
 *
 * @see https://github.com/PrestaShop/PrestaShop/issues/36734
 */
class ModuleMailTemplatesSubscriber implements EventSubscriberInterface
{
    private const DEFAULT_MAIL_THEME = 'modern';

    /**
     * @var CommandBusInterface
     */
    private $commandBus;

    /**
     * @var LangRepository
     */
    private $langRepository;

    /**
     * @var ConfigurationInterface
     */
    private $configuration;

    /**
     * @var LoggerInterface
     */
    private $logger;

    public function __construct(
        CommandBusInterface $commandBus,
        LangRepository $langRepository,
        ConfigurationInterface $configuration,
        LoggerInterface $logger
    ) {
        $this->commandBus = $commandBus;
        $this->langRepository = $langRepository;
        $this->configuration = $configuration;
        $this->logger = $logger;
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            ModuleManagementEvent::INSTALL => 'generateMailTemplates',
            ModuleManagementEvent::UPGRADE => 'generateMailTemplates',
        ];
    }

    public function generateMailTemplates(ModuleManagementEvent $event): void
    {
        $mailTheme = (string) $this->configuration->get('PS_MAIL_THEME');
        if ('' === $mailTheme) {
            $mailTheme = self::DEFAULT_MAIL_THEME;
        }

        foreach ($this->langRepository->findAll() as $language) {
            try {
                $this->commandBus->handle(new GenerateThemeMailTemplatesCommand(
                    $mailTheme,
                    $language->getLocale(),
                    // WHY: never overwrite a template the merchant has customized.
                    false
                ));
            } catch (Throwable $e) {
                // WHY: the module is already installed when this event is dispatched, so a failure is only logged.
                $this->logger->error(sprintf(
                    'Could not generate the mail templates of module %s for locale %s: %s',
                    $event->getModule()->get('name'),
                    $language->getLocale(),
                    $e->getMessage()
                ));
            }
        }
    }
}
