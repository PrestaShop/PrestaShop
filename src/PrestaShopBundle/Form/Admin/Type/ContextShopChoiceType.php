<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Type;

use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShopBundle\Entity\Repository\ShopRepository;
use PrestaShopBundle\Entity\Shop;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Lists the shops of the current shop context.
 */
final class ContextShopChoiceType extends AbstractType
{
    public function __construct(
        private readonly ShopContext $shopContext,
    ) {
    }

    public function getParent(): string
    {
        return EntityChoiceType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Shop::class,
            'choice_label' => 'name',
            'query_builder' => function (ShopRepository $repository) {
                $qb = $repository
                    ->createQueryBuilder('s')
                    ->addSelect('sg')
                    ->innerJoin('s.shopGroup', 'sg')
                    ->andWhere('s.deleted = false')
                    ->addOrderBy('sg.id', 'ASC')
                    ->addOrderBy('s.id', 'ASC');

                if ($this->shopContext->isSingleShopContext()) {
                    $qb
                        ->andWhere('s.id = :shopId')
                        ->setParameter('shopId', $this->shopContext->getId());
                } elseif ($this->shopContext->isShopGroupContext()) {
                    $qb
                        ->andWhere('s.shopGroup = :shopGroupId')
                        ->setParameter('shopGroupId', $this->shopContext->getShopGroupId());
                }

                return $qb;
            },
            'group_by' => fn (Shop $shop): ?string => $this->shopContext->isAllShopContext()
                ? $shop->getShopGroup()->getName()
                : null,
        ]);
    }
}
