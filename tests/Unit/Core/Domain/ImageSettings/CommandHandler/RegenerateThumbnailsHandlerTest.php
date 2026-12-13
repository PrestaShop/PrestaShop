<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Core\Domain\ImageSettings\CommandHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\RegenerateThumbnailsHandler;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageNotDeletedException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsTimeoutException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ImageDomain;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Translation\TranslatorInterface;

class RegenerateThumbnailsHandlerTest extends TestCase
{
    private TranslatorInterface&MockObject $translator;
    private ImageTypeRepository&MockObject $imageTypeRepository;
    private LanguageRepositoryInterface&MockObject $languageRepository;
    private ImageThumbnailsRegenerator&MockObject $imageThumbnailsRegenerator;
    private RegenerateThumbnailsHandler $handler;

    protected function setUp(): void
    {
        $this->translator = $this->createMock(TranslatorInterface::class);
        $this->imageTypeRepository = $this->createMock(ImageTypeRepository::class);
        $this->languageRepository = $this->createMock(LanguageRepositoryInterface::class);
        $this->imageThumbnailsRegenerator = $this->createMock(ImageThumbnailsRegenerator::class);

        $this->handler = new RegenerateThumbnailsHandler(
            $this->translator,
            $this->imageTypeRepository,
            $this->languageRepository,
            $this->imageThumbnailsRegenerator
        );
    }

    public function testHandleThrowsRegenerateThumbnailsTimeoutException(): void
    {
        $this->languageRepository->expects($this->once())
            ->method('findAll')
            ->willReturn([]);

        $this->imageTypeRepository->expects($this->once())
            ->method('findBy')
            ->willReturn(['dummy_format']);

        $this->imageThumbnailsRegenerator->expects($this->once())
            ->method('regenerateNewImages')
            ->willReturn(['timeout']);

        $command = new RegenerateThumbnailsCommand(ImageDomain::CATEGORIES->value, 0, false);

        $this->expectException(RegenerateThumbnailsTimeoutException::class);

        $this->handler->handle($command);
    }

    public function testHandleThrowsRegenerateThumbnailsWriteException(): void
    {
        $this->languageRepository->expects($this->once())
            ->method('findAll')
            ->willReturn([]);

        $this->imageTypeRepository->expects($this->once())
            ->method('findBy')
            ->willReturn(['dummy_format']);

        $this->imageThumbnailsRegenerator->expects($this->once())
            ->method('regenerateNewImages')
            ->willReturn(['write_error']);

        $command = new RegenerateThumbnailsCommand(ImageDomain::CATEGORIES->value, 0, false);

        $this->expectException(RegenerateThumbnailsWriteException::class);
        $this->expectExceptionMessage('write_error');

        $this->handler->handle($command);
    }

    public function testHandleSuccessfulRegeneration(): void
    {
        $languages = [['id_lang' => 1, 'name' => 'English']];

        $this->languageRepository->expects($this->once())
            ->method('findAll')
            ->willReturn($languages);

        $this->imageTypeRepository->expects($this->once())
            ->method('findBy')
            ->willReturn(['dummy_format']);

        $this->imageThumbnailsRegenerator->expects($this->once())
            ->method('regenerateNewImages')
            ->willReturn([]);

        $this->imageThumbnailsRegenerator->expects($this->once())
            ->method('regenerateNoPictureImages')
            ->with(_PS_CAT_IMG_DIR_, ['dummy_format'], $languages)
            ->willReturn(false);

        $command = new RegenerateThumbnailsCommand(ImageDomain::CATEGORIES->value, 0, false);

        $this->handler->handle($command);

        $this->addToAssertionCount(1); // Assert no exceptions were thrown
    }

    #[DataProvider('provideDeletionFailures')]
    public function testFailedDeletionStopsBeforeGeneration(?ImageNotDeletedException $deletionException): void
    {
        $this->languageRepository->method('findAll')->willReturn([]);
        $this->imageTypeRepository->method('findBy')->willReturn([]);
        $deletion = $this->imageThumbnailsRegenerator->expects($this->once())
            ->method('deletePreviousImages');

        if ($deletionException === null) {
            $deletion->willReturn(false);
        } else {
            $deletion->willThrowException($deletionException);
        }

        $this->imageThumbnailsRegenerator->expects($this->never())->method('regenerateNewImages');
        $this->translator->expects($this->once())->method('trans')
            ->with(
                'Cannot write images for this type: %1$s. Please check the %2$s folder\'s writing permissions.',
                [ImageDomain::CATEGORIES->value, _PS_CAT_IMG_DIR_],
                'Admin.Design.Notification'
            )
            ->willReturn('Translated write error');

        try {
            $this->handler->handle(new RegenerateThumbnailsCommand(ImageDomain::CATEGORIES->value, 0, true));
            self::fail('A failed deletion must stop regeneration.');
        } catch (RegenerateThumbnailsWriteException $e) {
            self::assertSame('Translated write error', $e->getMessage());
            self::assertSame($deletionException, $e->getPrevious());
        }
    }

    public static function provideDeletionFailures(): iterable
    {
        yield 'false result' => [null];
        yield 'deletion exception' => [new ImageNotDeletedException('Unable to delete thumbnail')];
    }

    public function testReservedBatchRunPreventsSynchronousRegeneration(): void
    {
        $storage = new ThumbnailRegenerationStorage(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
        $lock = $storage->acquire();
        try {
            $storage->start('request', 1, [], []);
        } finally {
            $lock->release();
        }
        $handler = new RegenerateThumbnailsHandler(
            $this->translator,
            $this->imageTypeRepository,
            $this->languageRepository,
            $this->imageThumbnailsRegenerator,
            $storage,
        );
        $this->languageRepository->expects(self::never())->method('findAll');
        $this->imageThumbnailsRegenerator->expects(self::never())->method('regenerateNewImages');
        $this->expectException(RegenerateThumbnailsException::class);
        $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);

        $handler->handle(new RegenerateThumbnailsCommand(ImageDomain::CATEGORIES->value, 0, false));
    }
}
