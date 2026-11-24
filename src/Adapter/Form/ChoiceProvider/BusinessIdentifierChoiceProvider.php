<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Groups the business identifier types by the geographic zone they belong to, so the merchant can
 * find one by region. A type with no zone applies everywhere and is grouped as international.
 */
class BusinessIdentifierChoiceProvider implements FormChoiceProviderInterface
{
    public function __construct(
        private readonly BusinessIdentifierRepository $businessIdentifierRepository,
        private readonly ZoneByIdChoiceProvider $zoneByIdChoiceProvider,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function getChoices(): array
    {
        $zoneNames = array_flip($this->zoneByIdChoiceProvider->getChoices([]));
        $internationalGroup = $this->translator->trans('International', [], 'Admin.Global');

        $choices = [];

        foreach ($this->businessIdentifierRepository->findAllNotDeleted() as $businessIdentifier) {
            $group = $this->resolveGroup($businessIdentifier, $zoneNames, $internationalGroup);
            $choices[$group][$businessIdentifier->getLabel()] = $businessIdentifier->getId();
        }

        return $this->sortGroups($choices, $internationalGroup);
    }

    /**
     * @param array<int, string> $zoneNames
     */
    private function resolveGroup(BusinessIdentifier $businessIdentifier, array $zoneNames, string $internationalGroup): string
    {
        $zoneId = $businessIdentifier->getIdZone();

        if (null === $zoneId) {
            return $internationalGroup;
        }

        return $zoneNames[$zoneId] ?? $internationalGroup;
    }

    /**
     * @param array<string, array<string, int>> $choices
     *
     * @return array<string, array<string, int>>
     */
    private function sortGroups(array $choices, string $internationalGroup): array
    {
        ksort($choices);

        if (!isset($choices[$internationalGroup])) {
            return $choices;
        }

        // International types apply to every country, so they lead the list rather than sit
        // between two region names.
        return [$internationalGroup => $choices[$internationalGroup]]
            + $choices;
    }
}
