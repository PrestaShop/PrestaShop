<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Checkout;

use Cart;
use CheckoutAddressesStep;
use CheckoutPersonalInformationStep;
use CheckoutProcess;
use CheckoutSession;
use Context;
use Customer;
use CustomerAddressForm;
use CustomerForm;
use CustomerLoginForm;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CheckoutPersonalInformationStepTest extends TestCase
{
    public function testFailedLoginKeepsCompletedGuestInformationStepCurrent(): void
    {
        $context = new Context();
        $context->cart = $this->createStub(Cart::class);
        $context->customer = $this->createStub(Customer::class);
        $context->customer->is_guest = true;
        $session = $this->createStub(CheckoutSession::class);
        $session->method('getCustomer')->willReturn($context->customer);
        $session->method('customerHasLoggedIn')->willReturn(false);
        $translator = $this->createStub(TranslatorInterface::class);
        $loginForm = $this->createStub(CustomerLoginForm::class);
        $loginForm->method('submit')->willReturn(false);

        $personalInformation = new CheckoutPersonalInformationStep(
            $context,
            $translator,
            $loginForm,
            $this->createStub(CustomerForm::class)
        );
        $addresses = new CheckoutAddressesStep($context, $translator, $this->createStub(CustomerAddressForm::class));
        $process = new CheckoutProcess($context, $session);
        $process->addStep($personalInformation)->addStep($addresses);

        // The guest already reached the address form before returning to sign in.
        $personalInformation->setReachable(true)->setComplete(true);
        $addresses->setReachable(true);

        $process->handleRequest(['submitLogin' => 1])
            ->setNextStepReachable()
            ->markCurrentStep()
            ->invalidateAllStepsAfterCurrent();

        self::assertTrue($process->hasErrors());
        self::assertTrue($personalInformation->isCurrent());
        self::assertFalse($addresses->isCurrent());
        self::assertTrue($personalInformation->isComplete());
    }
}
