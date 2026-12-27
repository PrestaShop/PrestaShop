<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Improve\International;

use Db;
use PrestaShop\PrestaShop\Core\Domain\State\Command\DeleteStateCommand;
use PrestaShop\PrestaShop\Core\Domain\State\CommandHandler\DeleteStateHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\State\Exception\DeleteStateException;
use State;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Tests\Integration\Utility\LoginTrait;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

class StateControllerTest extends SymfonyIntegrationTestCase
{
    use LoginTrait;

    private const STATE_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginUser($this->client);
        $this->client->disableReboot();
    }

    public static function tearDownAfterClass(): void
    {
        DatabaseDump::restoreTables(['state']);
        parent::tearDownAfterClass();
    }

    public function testDeleteActionAddsErrorFlashWhenDeleteStateExceptionIsThrown(): void
    {
        $deleteStateHandler = $this->createMock(DeleteStateHandlerInterface::class);
        $deleteStateHandler
            ->method('handle')
            ->willReturnCallback(function (DeleteStateCommand $command): never {
                throw new DeleteStateException(
                    'Delete failed',
                    DeleteStateException::FAILED_DELETE
                );
            });

        self::$kernel->getContainer()->set(DeleteStateHandlerInterface::class, $deleteStateHandler);

        $stateId = State::getIdByIso('FL');

        $this->client->request(
            'DELETE',
            $this->client->getContainer()->get('router')->generate('admin_states_delete', ['stateId' => $stateId])
        );

        $response = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_FOUND, $response->getStatusCode());

        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $messages = $session->getFlashBag()->all();

        $this->assertArrayHasKey('error', $messages);
        $this->assertContains(
            'An error occurred while deleting the object.',
            $messages['error'],
            print_r($messages['error'], true)
        );
    }

    public function testEditStateWithZone(): void
    {
        $this->setStateZone(1);

        $zoneField = $this->getEditForm()['state[id_zone]'];

        $this->assertInstanceOf(ChoiceFormField::class, $zoneField);
        $this->assertSame('1', $zoneField->getValue());
        $this->assertNotContains('', $zoneField->availableOptionValues());
    }

    public function testEditStateWithoutZoneRequiresToChooseOne(): void
    {
        $this->setStateZone(0);

        $form = $this->getEditForm();
        $this->assertSame('', $form['state[id_zone]']->getValue());

        $this->client->submit($form);
        $this->assertFalse($this->client->getResponse()->isRedirect());
        $this->assertSame(0, $this->getStateZone());

        $form = $this->getEditForm();
        $form['state[id_zone]'] = '2';
        $this->client->submit($form);
        $this->assertResponseRedirects();
        $this->assertSame(2, $this->getStateZone());
    }

    private function getEditForm(): Form
    {
        $url = $this->client->getContainer()->get('router')->generate('admin_states_edit', ['stateId' => self::STATE_ID]);
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $crawler->selectButton('save-button')->form();
    }

    private function setStateZone(int $zoneId): void
    {
        Db::getInstance()->update('state', ['id_zone' => $zoneId], 'id_state = ' . self::STATE_ID);
    }

    private function getStateZone(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT id_zone FROM ' . _DB_PREFIX_ . 'state WHERE id_state = ' . self::STATE_ID,
            false
        );
    }
}
