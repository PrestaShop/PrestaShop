<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\CustomerService\CommandHandler;

use Context;
use CustomerMessage;
use Db;
use Employee;
use Mail;
use PrestaShop\PrestaShop\Adapter\Employee\EmployeeRepository;
use PrestaShop\PrestaShop\Adapter\MailTemplate\MailPartialTemplateRenderer;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\ForwardCustomerThreadCommand;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Exception\CustomerServiceException;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Exception\CustomerThreadNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\ValueObject\CustomerThreadId;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShopBundle\Routing\AdminUrlGenerator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tools;

/**
 * @internal
 */
#[AsCommandHandler]
class ForwardCustomerThreadHandler implements ForwardCustomerThreadHandlerInterface
{
    /**
     * @var Context
     */
    private $context;

    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @param Context $context
     */
    public function __construct(
        Context $context,
        private readonly EmployeeRepository $employeeRepository,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
        $this->context = $context;
        $this->translator = $this->context->getTranslator();
    }

    /**
     * {@inheritdoc}
     *
     * @throws CustomerServiceException
     * @throws CustomerThreadNotFoundException
     * @throws EmployeeNotFoundException
     */
    public function handle(ForwardCustomerThreadCommand $command)
    {
        $forwardingEmployee = $this->getForwardingEmployee($command);

        if ($command->forwardToEmployee()) {
            $this->forwardToEmployee($command, $forwardingEmployee);
        } else {
            $this->forwardToSomeoneElse($command, $forwardingEmployee);
        }
    }

    /**
     * The employee given in the command, or the one of the context. There is none in the Admin API or the CLI,
     * while the email and the message added to the thread need one.
     *
     * @throws CustomerServiceException
     * @throws EmployeeNotFoundException
     */
    private function getForwardingEmployee(ForwardCustomerThreadCommand $command): Employee
    {
        if (null !== $command->getForwardingEmployeeId()) {
            return $this->employeeRepository->get($command->getForwardingEmployeeId());
        }

        if (!$this->context->employee?->id) {
            throw new CustomerServiceException('A forward needs an employee to be attributed to.', CustomerServiceException::FAILED_TO_ADD_CUSTOMER_MESSAGE);
        }

        return $this->context->employee;
    }

    /**
     * Forward customer thread to another employee
     *
     * @param ForwardCustomerThreadCommand $command
     */
    private function forwardToEmployee(ForwardCustomerThreadCommand $command, Employee $forwardingEmployee)
    {
        $customerThreadMessage = $this->getCustomerThreadMessage($command->getCustomerThreadId());
        $employee = $this->employeeRepository->get($command->getEmployeeId()->getValue());

        $content = $this->renderMessage($customerThreadMessage, (int) $employee->id);

        $customerMessage = $this->createCustomerMessage($command, $forwardingEmployee);

        $params = [
            '{messages}' => stripslashes($content),
            '{employee}' => $forwardingEmployee->firstname . ' ' . $forwardingEmployee->lastname,
            '{comment}' => stripslashes(Tools::nl2br($command->getComment())),
            '{firstname}' => $employee->firstname,
            '{lastname}' => $employee->lastname,
        ];

        $forwardEmailSent = Mail::Send(
            $this->context->language->id,
            'forward_msg',
            $this->context->getTranslator()->trans(
                'Fwd: Customer message',
                [],
                'Emails.Subject',
                $this->context->language->locale
            ),
            $params,
            $employee->email,
            $employee->firstname . ' ' . $employee->lastname,
            $forwardingEmployee->email,
            $forwardingEmployee->firstname . ' ' . $forwardingEmployee->lastname,
            null,
            null,
            _PS_MAIL_DIR_,
            true
        );

        if ($forwardEmailSent) {
            $customerMessage->private = true;
            $customerMessage->message = sprintf(
                '%s %s %s %s %s %s',
                $this->translator->trans('Message forwarded to', [], 'Admin.Catalog.Feature'),
                $employee->firstname,
                $employee->lastname,
                PHP_EOL,
                $this->translator->trans('Comment:', [], 'Admin.Catalog.Feature'),
                $command->getComment()
            );

            $customerMessage->add();
        }
    }

    /**
     * Forward customer thread to someone else
     *
     * @param ForwardCustomerThreadCommand $command
     */
    private function forwardToSomeoneElse(ForwardCustomerThreadCommand $command, Employee $forwardingEmployee)
    {
        $customerThreadMessage = $this->getCustomerThreadMessage($command->getCustomerThreadId());

        $content = $this->renderMessage($customerThreadMessage);

        $params = [
            '{messages}' => Tools::nl2br(stripslashes($content)),
            '{employee}' => $forwardingEmployee->firstname . ' ' . $forwardingEmployee->lastname,
            '{comment}' => stripslashes($command->getComment()),
            '{firstname}' => '',
            '{lastname}' => '',
        ];

        $customerMessage = $this->createCustomerMessage($command, $forwardingEmployee);

        $forwardEmailSent = Mail::Send(
            $this->context->language->id,
            'forward_msg',
            $this->translator->trans(
                'Fwd: Customer message',
                [],
                'Emails.Subject',
                $this->context->language->locale
            ),
            $params,
            $command->getEmail()->getValue(),
            null,
            $forwardingEmployee->email,
            $forwardingEmployee->firstname . ' ' . $forwardingEmployee->lastname,
            null,
            null,
            _PS_MAIL_DIR_,
            true
        );

        if ($forwardEmailSent) {
            $customerMessage->message = sprintf(
                '%s %s %s %s %s',
                $this->translator->trans('Message forwarded to', [], 'Admin.Catalog.Feature'),
                $command->getEmail()->getValue(),
                PHP_EOL,
                $this->translator->trans('Comment:', [], 'Admin.Catalog.Feature'),
                $command->getComment()
            );

            $customerMessage->add();
        }
    }

    /**
     * @param array $message
     * @param int|null $id_employee
     *
     * @return string
     */
    protected function renderMessage(array $message, $id_employee = null)
    {
        $escape = static fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        // A mail partial and AdminUrlGenerator work in any kernel: the templates, the folder and the router of the
        // back office are not available in the Admin API
        return (new MailPartialTemplateRenderer($this->context->smarty))->render(
            'forwarded_customer_message.tpl',
            $this->context->language,
            [
                'thread_url' => null === $id_employee ? null : $this->adminUrlGenerator->generateAdminUrl(
                    sprintf('/sell/customer-service/customer-threads/%d/view', $message['id_customer_thread'])
                ),
                'customer_name' => $escape($message['customer_name']),
                'email' => $escape($message['email']),
                'message' => nl2br($escape($this->replaceUrlsWithTags($message['message']))),
            ],
            true
        );
    }

    /**
     * @param CustomerThreadId $customerThreadId
     *
     * @return array
     *
     * @throws CustomerThreadNotFoundException
     */
    private function getCustomerThreadMessage(CustomerThreadId $customerThreadId)
    {
        $message = Db::getInstance()->getRow('
            SELECT ct.*, cm.*, cl.name subject, CONCAT(e.firstname, \' \', e.lastname) employee_name,
                CONCAT(c.firstname, \' \', c.lastname) customer_name, c.firstname
            FROM ' . _DB_PREFIX_ . 'customer_thread ct
            LEFT JOIN ' . _DB_PREFIX_ . 'customer_message cm
                ON (ct.id_customer_thread = cm.id_customer_thread)
            LEFT JOIN ' . _DB_PREFIX_ . 'contact_lang cl
                ON (cl.id_contact = ct.id_contact AND cl.id_lang = ' . (int) $this->context->language->id . ')
            LEFT OUTER JOIN ' . _DB_PREFIX_ . 'employee e
                ON e.id_employee = cm.id_employee
            LEFT OUTER JOIN ' . _DB_PREFIX_ . 'customer c
                ON (c.email = ct.email)
            WHERE ct.id_customer_thread = ' . (int) $customerThreadId->getValue() . '
            ORDER BY cm.date_add DESC
		');

        if (!$message) {
            throw new CustomerThreadNotFoundException(sprintf('Customer thread with id "%d" was not found.', $customerThreadId->getValue()));
        }

        return $message;
    }

    /**
     * @param ForwardCustomerThreadCommand $command
     *
     * @return CustomerMessage
     */
    private function createCustomerMessage(ForwardCustomerThreadCommand $command, Employee $forwardingEmployee)
    {
        $customerMessage = new CustomerMessage();
        $customerMessage->id_employee = (int) $forwardingEmployee->id;
        $customerMessage->id_customer_thread = (int) $command->getCustomerThreadId()->getValue();
        $customerMessage->ip_address = (string) (int) ip2long(Tools::getRemoteAddr());

        if (false === $customerMessage->validateField('message', $command->getComment())) {
            throw new CustomerServiceException(
                sprintf('Comment "%s" is not valid.', $command->getComment()),
                CustomerServiceException::INVALID_COMMENT
            );
        }

        return $customerMessage;
    }

    /**
     * Replaces URLs with <a> tags in string.
     *
     * @param string $text
     *
     * @return string
     */
    private function replaceUrlsWithTags($text)
    {
        return preg_replace(
            '/(https?:\/\/[a-z0-9#%&_=\(\)\.\? \+\-@\/]{6,1000})([\s\n<])/Uui',
            '<a href="\1">\1</a>\2',
            html_entity_decode(
                $text,
                ENT_QUOTES,
                'UTF-8'
            )
        );
    }
}
