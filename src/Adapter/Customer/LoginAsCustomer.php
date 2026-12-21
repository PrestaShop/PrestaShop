<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer;

use Customer;
use PhpEncryption;
use Validate;

class LoginAsCustomer
{
    /** Token lifetime in seconds. */
    private const TOKEN_LIFETIME = 30;

    /**
     * Finds an active registered customer who can log in to the frontoffice.
     */
    public function getEligibleCustomer(int $customerId): ?Customer
    {
        $customer = new Customer($customerId);
        if (!Validate::isLoadedObject($customer)) {
            return null;
        }

        // Validate all necessary customer data to see if the customer is eligible for login
        if ($customer->deleted || !$customer->active || $customer->isGuest() || empty($customer->secure_key)) {
            return null;
        }

        return $customer;
    }

    /**
     * Creates a short-lived frontoffice login token for the selected customer.
     */
    public function createToken(Customer $customer, int $employeeId): string
    {
        return (new PhpEncryption(_NEW_COOKIE_KEY_))->encrypt(json_encode([
            'purpose' => 'login_as_customer',
            'id_customer' => (int) $customer->id,
            'id_employee' => $employeeId,
            'id_shop' => (int) $customer->id_shop,
            'secure_key' => $customer->secure_key,
            'timestamp' => time(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Validates the login token against the current shop and customer account.
     *
     * @return array{customer: Customer, id_employee: int}|null
     */
    public function validateToken(string $token, int $shopId): ?array
    {
        $plaintext = (new PhpEncryption(_NEW_COOKIE_KEY_))->decrypt($token);
        if (false === $plaintext) {
            return null;
        }

        // Validate the data inside the decrypted payload
        $data = json_decode($plaintext, true);
        if (($data['purpose'] ?? null) !== 'login_as_customer' || ($data['id_shop'] ?? null) !== $shopId
            || !is_int($data['id_customer'] ?? null) || $data['id_customer'] <= 0
            || !is_int($data['id_employee'] ?? null) || $data['id_employee'] <= 0
            || !is_string($data['secure_key'] ?? null) || !is_int($data['timestamp'] ?? null)) {
            return null;
        }

        // Check the timestamp of the payload against configured time limit
        $age = time() - $data['timestamp'];
        if ($age < 0 || $age >= self::TOKEN_LIFETIME) {
            return null;
        }

        // Verify that the customer still belongs to this shop and has the same secure key
        $customer = $this->getEligibleCustomer($data['id_customer']);
        if (!$customer || (int) $customer->id_shop !== $shopId || !hash_equals($customer->secure_key, $data['secure_key'])) {
            return null;
        }

        return ['customer' => $customer, 'id_employee' => $data['id_employee']];
    }
}
