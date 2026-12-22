<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Type;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Core\Context\ShopContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Entity\Shop;
use PrestaShopBundle\Entity\ShopGroup;
use PrestaShopBundle\Form\Admin\Type\ContextShopChoiceType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class ContextShopChoiceTypeTest extends KernelTestCase
{
    private const DEFAULT_SHOP_ID = 1;
    private const DEFAULT_SHOP_NAME = 'test_shop';
    private const DEFAULT_SHOP_GROUP_ID = 1;
    private const DEFAULT_SHOP_GROUP_NAME = 'Default';

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        /* @see AlertsTrackingExtension::buildView() reads the flash bag for any root form. */
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($request);

        $this->entityManager = self::getContainer()->get('doctrine')->getManagerForClass(Shop::class);
        $this->entityManager->beginTransaction();
        $this->addShops();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();

        parent::tearDown();
    }

    public static function getContextChoices(): iterable
    {
        yield 'all shops' => [
            ShopConstraint::allShops(),
            [
                self::DEFAULT_SHOP_GROUP_NAME => [self::DEFAULT_SHOP_NAME, 'Inactive shop'],
                'Other group' => ['Other shop'],
            ],
        ];
        yield 'shop group' => [
            ShopConstraint::shopGroup(self::DEFAULT_SHOP_GROUP_ID),
            [self::DEFAULT_SHOP_NAME, 'Inactive shop'],
        ];
        yield 'single shop' => [
            ShopConstraint::shop(self::DEFAULT_SHOP_ID),
            [self::DEFAULT_SHOP_NAME],
        ];
    }

    /**
     * @param array<int|string, string|string[]> $expectedChoices
     */
    #[DataProvider('getContextChoices')]
    public function testChoicesAreLimitedToTheShopContext(ShopConstraint $shopConstraint, array $expectedChoices): void
    {
        $view = $this->createForm($shopConstraint)->createView();

        $this->assertSame($expectedChoices, $this->getLabels($view->vars['choices']));
    }

    private function createForm(ShopConstraint $shopConstraint): FormInterface
    {
        /** @var ShopContextBuilder $shopContextBuilder */
        $shopContextBuilder = self::getContainer()->get('test_shop_context_builder');
        $shopContextBuilder
            ->setShopConstraint($shopConstraint)
            ->setShopId(self::DEFAULT_SHOP_ID);

        return self::getContainer()->get('form.factory')->create(ContextShopChoiceType::class);
    }

    /**
     * @param ChoiceView[]|ChoiceGroupView[] $choices
     *
     * @return string[]|array<string, string[]>
     */
    private function getLabels(array $choices): array
    {
        $labels = [];
        foreach ($choices as $choice) {
            if ($choice instanceof ChoiceGroupView) {
                $labels[$choice->label] = $this->getLabels($choice->choices);
            } else {
                $labels[] = $choice->label;
            }
        }

        return $labels;
    }

    private function addShops(): void
    {
        $defaultGroup = $this->entityManager->find(ShopGroup::class, self::DEFAULT_SHOP_GROUP_ID);

        $otherGroup = (new ShopGroup())
            ->setName('Other group')
            ->setColor('')
            ->setShareCustomer(false)
            ->setShareOrder(false)
            ->setShareStock(false)
            ->setActive(true)
            ->setDeleted(false);

        $this->entityManager->persist($otherGroup);

        $this->addShop($otherGroup, 'Other shop');
        $this->addShop($defaultGroup, 'Inactive shop', active: false);
        $this->addShop($defaultGroup, 'Deleted shop', deleted: true);

        $this->entityManager->flush();
    }

    private function addShop(ShopGroup $shopGroup, string $name, bool $active = true, bool $deleted = false): void
    {
        $shop = (new Shop())
            ->setShopGroup($shopGroup)
            ->setName($name)
            ->setColor('')
            ->setIdCategory(2)
            ->setThemeName('classic')
            ->setActive($active)
            ->setDeleted($deleted);

        $this->entityManager->persist($shop);
    }
}
