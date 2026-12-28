<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Carrier\ShippingCost\Calculator;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Adapter\Configuration as AdapterConfiguration;
use PrestaShop\PrestaShop\Adapter\Currency\Repository\CurrencyRepository;
use PrestaShop\PrestaShop\Adapter\Tax\TaxationResolver;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ShippingCost\Calculator\ShippingCostCalculatorInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ShippingCost\Provider\ShippingTaxRateProviderInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ShippingCost\ShippingCostPriceInterface;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\CurrencyId;
use PrestaShop\PrestaShop\Core\Pricing\Rounding\RoundingServiceInterface;

class TaxCalculator implements ShippingCostCalculatorInterface
{
    public function __construct(
        private readonly AdapterConfiguration $configuration,
        private readonly ShippingTaxRateProviderInterface $taxRateProvider,
        private readonly CurrencyRepository $currencyRepository,
        private readonly RoundingServiceInterface $roundingService,
        private readonly TaxationResolver $taxationResolver,
    ) {
    }

    public function compute(ShippingCostPriceInterface $context): void
    {
        if (!$context->isAvailable()) {
            return;
        }

        $currency = $this->currencyRepository->get(new CurrencyId($context->getCurrencyId()));
        $precision = (int) $currency->precision;

        if ($context->isFreeShipping()) {
            $zero = new DecimalNumber('0');
            $context->setTaxExcluded($zero);
            $context->setTaxIncluded($zero);

            return;
        }

        $cost = $context->getCost();

        $addressId = $context->getAddressId();
        $carrierId = $context->getCarrierId();
        $taxIncluded = $cost;

        if (
            $this->taxationResolver->isTaxEnabled()
            && $addressId !== null
            && !$this->configuration->get('PS_ATCP_SHIPWRAP')
        ) {
            $taxRate = $this->taxRateProvider->getTaxRate($carrierId, $addressId);
            $taxIncluded = $cost->times($taxRate->getMultiplier());
        }

        $context->setTaxExcluded($this->roundingService->round($cost, $precision));
        $context->setTaxIncluded($this->roundingService->round($taxIncluded, $precision));
    }
}
