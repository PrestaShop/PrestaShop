<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer;

use Customer;
use InvalidArgumentException;
use Language;
use LogicException;
use Mail;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\CustomerAccountOrigin;
use PrestaShopException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Validate;

/**
 * Sends the welcome email to the customer.
 */
class CustomerWelcomeMailer
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LegacyContext $context,
    ) {
    }

    /**
     * @param int|null $langId Language of the email, the customer's one when not given or not found
     *
     * @throws PrestaShopException
     * @throws LogicException if the given origin needs a reset token that is not given
     * @throws InvalidArgumentException if the password link is needed and link is not set in the context
     */
    public function send(Customer $customer, CustomerAccountOrigin $origin, ?string $resetToken = null, ?int $langId = null): bool
    {
        $language = null === $langId ? null : new Language($langId);
        if (!Validate::isLoadedObject($language)) {
            $language = $customer->getAssociatedLanguage();
        }

        return (bool) Mail::send(
            (int) $language->id,
            $this->getTemplate($origin),
            $this->getSubject($origin, $language->locale),
            $this->getTemplateVariables($customer, $origin, $resetToken, (int) $language->id),
            $customer->email,
            $customer->firstname . ' ' . $customer->lastname,
            idShop: (int) $customer->id_shop,
        );
    }

    private function getTemplate(CustomerAccountOrigin $origin): string
    {
        return match ($origin) {
            CustomerAccountOrigin::BACK_OFFICE => 'backoffice_account',
            CustomerAccountOrigin::CUSTOMER_REGISTRATION => 'account',
            CustomerAccountOrigin::GUEST_TO_CUSTOMER => 'guest_to_customer',
        };
    }

    private function getSubject(CustomerAccountOrigin $origin, ?string $locale): string
    {
        return match ($origin) {
            CustomerAccountOrigin::BACK_OFFICE => $this->translator->trans('Set up your password', [], 'Emails.Subject', $locale),
            CustomerAccountOrigin::CUSTOMER_REGISTRATION => $this->translator->trans('Welcome!', [], 'Emails.Subject', $locale),
            CustomerAccountOrigin::GUEST_TO_CUSTOMER => $this->translator->trans('Your guest account has been transformed into a customer account', [], 'Emails.Subject', $locale),
        };
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws PrestaShopException
     */
    private function getTemplateVariables(Customer $customer, CustomerAccountOrigin $origin, ?string $resetToken, int $langId): array
    {
        $variables = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{email}' => $customer->email,
        ];

        if ($origin->wasPasswordSetByCustomer()) {
            return $variables;
        }

        if (null === $resetToken) {
            throw new LogicException('A reset token is required to build the password setup link.');
        }

        if (null === $link = $this->context->getContext()->link) {
            throw new InvalidArgumentException('Expected link to be set in the context.');
        }

        $variables['{url}'] = $link->getPageLink('password', true, $langId, [
            'token' => $customer->secure_key,
            'id_customer' => (int) $customer->id,
            'reset_token' => $resetToken,
        ], idShop: (int) $customer->id_shop);

        return $variables;
    }
}
