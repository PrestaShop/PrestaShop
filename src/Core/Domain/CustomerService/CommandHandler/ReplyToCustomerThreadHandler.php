<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\CustomerService\CommandHandler;

use Contact;
use Context;
use Customer;
use CustomerMessage;
use CustomerThread;
use Language;
use Mail;
use PrestaShop\PrestaShop\Adapter\Employee\EmployeeRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\ReplyToCustomerThreadCommand;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Exception\CustomerServiceException;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Exception\CustomerThreadNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\ValueObject\CustomerThreadStatus;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\ValueObject\ReplyAttachment;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use ShopUrl;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tools;
use Validate;

/**
 * @internal
 */
#[AsCommandHandler]
class ReplyToCustomerThreadHandler implements ReplyToCustomerThreadHandlerInterface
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
        private readonly EmployeeRepository $employeeRepository
    ) {
        $this->context = $context;
        $this->translator = $context->getTranslator();
    }

    /**
     * @param ReplyToCustomerThreadCommand $command
     *
     * @throws CustomerServiceException
     * @throws CustomerThreadNotFoundException
     * @throws EmployeeNotFoundException
     */
    public function handle(ReplyToCustomerThreadCommand $command)
    {
        $customerThread = new CustomerThread(
            $command->getCustomerThreadId()->getValue()
        );

        if ((int) $customerThread->id !== $command->getCustomerThreadId()->getValue()) {
            throw new CustomerThreadNotFoundException(sprintf('Customer thread with id "%d" was not found.', $command->getCustomerThreadId()->getValue()));
        }

        $employeeId = $this->getReplyingEmployeeId($command);
        $fileAttachment = $this->readAttachment($command->getAttachment());

        ShopUrl::cacheMainDomainForShop((int) $customerThread->id_shop);

        $customerMessage = $this->createCustomerMessage(
            $customerThread,
            $command->getReplyMessage(),
            $employeeId
        );

        $replyWasSent = $this->sendReplyEmail($customerThread, $customerMessage, $fileAttachment);

        if ($replyWasSent) {
            $customerThread->status = CustomerThreadStatus::CLOSED;
            $customerThread->update();
        }
    }

    /**
     * The employee given in the command, or the one of the context. There is none in the Admin API or the CLI,
     * and a message without employee would read as a message from the customer.
     *
     * @throws CustomerServiceException
     * @throws EmployeeNotFoundException
     */
    private function getReplyingEmployeeId(ReplyToCustomerThreadCommand $command): int
    {
        $employeeId = $command->getEmployeeId() ?? (int) $this->context->employee?->id;

        if ($employeeId <= 0) {
            throw new CustomerServiceException('A reply needs an employee to be attributed to.', CustomerServiceException::FAILED_TO_ADD_CUSTOMER_MESSAGE);
        }

        // An unknown employee would show the reply as an employee message without name
        if (null !== $command->getEmployeeId()) {
            $this->employeeRepository->get($employeeId);
        }

        return $employeeId;
    }

    /**
     * Read before the message is saved, so an unreadable file does not leave a reply that was never emailed
     *
     * @return array{content: string, name: string, mime: string}|null
     *
     * @throws CustomerServiceException
     */
    private function readAttachment(?ReplyAttachment $attachment): ?array
    {
        if (null === $attachment) {
            return null;
        }

        $content = is_file($attachment->getPathName()) ? file_get_contents($attachment->getPathName()) : false;
        if (false === $content) {
            throw new CustomerServiceException(sprintf('Reply attachment "%s" cannot be read.', $attachment->getOriginalName()), CustomerServiceException::INVALID_REPLY_ATTACHMENT);
        }

        return [
            'content' => $content,
            'name' => $attachment->getOriginalName(),
            'mime' => $attachment->getMimeType(),
        ];
    }

    /**
     * @param CustomerThread $customerThread
     * @param string $replyMessage
     *
     * @return CustomerMessage
     */
    private function createCustomerMessage(CustomerThread $customerThread, $replyMessage, int $employeeId)
    {
        $customerMessage = new CustomerMessage();
        $customerMessage->id_employee = $employeeId;
        $customerMessage->id_customer_thread = $customerThread->id;
        $customerMessage->ip_address = (string) (int) ip2long(Tools::getRemoteAddr());
        $customerMessage->message = $replyMessage;

        if (false === $customerMessage->validateField('message', $customerMessage->message)) {
            throw new CustomerServiceException('Invalid reply message', CustomerServiceException::FAILED_TO_ADD_CUSTOMER_MESSAGE);
        }

        if (false === $customerMessage->add()) {
            throw new CustomerServiceException('Failed to add customer message.', CustomerServiceException::FAILED_TO_ADD_CUSTOMER_MESSAGE);
        }

        return $customerMessage;
    }

    /**
     * @param CustomerThread $customerThread
     * @param CustomerMessage $customerMessage
     * @param array{content: string, name: string, mime: string}|null $fileAttachment
     *
     * @return bool
     */
    private function sendReplyEmail(CustomerThread $customerThread, CustomerMessage $customerMessage, ?array $fileAttachment)
    {
        $customer = new Customer($customerThread->id_customer);

        $params = [
            '{reply}' => Tools::nl2br($customerMessage->message),
            '{link}' => Tools::url(
                $this->context->link->getPageLink('contact', null, null, null, false, $customerThread->id_shop),
                'id_customer_thread=' . (int) $customerThread->id . '&token=' . $customerThread->token
            ),
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
        ];

        $contact = new Contact((int) $customerThread->id_contact, (int) $customerThread->id_lang);

        if (Validate::isLoadedObject($contact)) {
            $fromName = is_array($contact->name) ? $contact->name[array_key_first($contact->name)] : $contact->name;
            $fromEmail = $contact->email;
        } else {
            $fromName = null;
            $fromEmail = null;
        }

        $language = new Language((int) $customerThread->id_lang);

        return Mail::Send(
            (int) $customerThread->id_lang,
            'reply_msg',
            $this->translator->trans(
                'An answer to your message is available #ct%thread_id% #tc%thread_token%',
                [
                    '%thread_id%' => $customerThread->id,
                    '%thread_token%' => $customerThread->token,
                ],
                'Emails.Subject',
                $language->locale
            ),
            $params,
            $customerThread->email,
            null,
            $fromEmail,
            $fromName,
            $fileAttachment,
            null,
            _PS_MAIL_DIR_,
            true,
            $customerThread->id_shop
        );
    }
}
