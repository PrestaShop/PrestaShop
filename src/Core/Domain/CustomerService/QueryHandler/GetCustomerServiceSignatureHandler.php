<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\CustomerService\QueryHandler;

use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Query\GetCustomerServiceSignature;
use PrestaShop\PrestaShop\Core\Domain\Language\Exception\LanguageNotFoundException;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;

/**
 * @internal
 */
#[AsQueryHandler]
final class GetCustomerServiceSignatureHandler implements GetCustomerServiceSignatureHandlerInterface
{
    public function __construct(
        private readonly ConfigurationInterface $configuration,
        private readonly LanguageRepositoryInterface $languageRepository
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function handle(GetCustomerServiceSignature $query): string
    {
        $languageId = $query->getLanguageId();
        if (null === $this->languageRepository->find($languageId->getValue())) {
            throw new LanguageNotFoundException(
                $languageId,
                sprintf('Language with id "%s" was not found', $languageId->getValue())
            );
        }

        $signature = $this->configuration->get('PS_CUSTOMER_SERVICE_SIGNATURE');
        if (!is_array($signature)) {
            return '';
        }

        $localizedSignature = $signature[$languageId->getValue()] ?? '';

        return is_string($localizedSignature) ? $localizedSignature : '';
    }
}
