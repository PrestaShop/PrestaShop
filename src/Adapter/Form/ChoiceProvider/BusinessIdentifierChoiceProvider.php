<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Core\Form\FormChoiceFormatter;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

final class BusinessIdentifierChoiceProvider implements FormChoiceProviderInterface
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
        $internationalGroup = $this->translator->trans('International', [], 'Admin.Orderscustomers.Feature');

        $rowsByGroup = [];

        foreach ($this->businessIdentifierRepository->findAllNotDeleted() as $businessIdentifier) {
            $group = $zoneNames[$businessIdentifier->getIdZone()] ?? $internationalGroup;
            $rowsByGroup[$group][] = ['id' => $businessIdentifier->getId(), 'label' => $businessIdentifier->getLabel()];
        }

        $choices = array_map(
            static fn (array $rows): array => FormChoiceFormatter::formatFormChoices($rows, 'id', 'label', false),
            $rowsByGroup
        );

        return $this->sortGroups($choices, $internationalGroup);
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

        return [$internationalGroup => $choices[$internationalGroup]]
            + $choices;
    }
}
