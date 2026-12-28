<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Command;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToListContents;
use League\Flysystem\Visibility;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Command\StorageCopyCommand;
use PrestaShopBundle\Storage\FlysystemPublicStorage;
use PrestaShopBundle\Storage\FlysystemStorage;
use PrestaShopBundle\Storage\StorageRegistry;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;

class StorageCopyCommandTest extends TestCase
{
    private Filesystem $imagesFilesystem;

    private FlysystemPublicStorage $images;

    private FlysystemStorage $downloads;

    private Filesystem $target;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $imagesAdapter = new InMemoryFilesystemAdapter();
        $this->imagesFilesystem = new Filesystem($imagesAdapter);
        $this->images = new FlysystemPublicStorage($this->imagesFilesystem, ['jpg']);
        $this->downloads = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $this->target = new Filesystem(new InMemoryFilesystemAdapter(), ['visibility' => Visibility::PUBLIC]);

        $container = new Container();
        $container->set('target', $this->target);
        $container->set('images_filesystem', $this->imagesFilesystem);
        $container->set('same_location', new Filesystem($imagesAdapter));
        $container->set('not_a_filesystem', new stdClass());

        $registry = new StorageRegistry(
            new ServiceLocator(['images' => fn () => $this->images, 'downloads' => fn () => $this->downloads]),
            ['downloads', 'images']
        );
        $this->tester = new CommandTester(new StorageCopyCommand($registry, $container));
    }

    public function testItCopiesEveryFileWithTheRulesOfTheStorage(): void
    {
        $this->images->write('p/1/1.jpg', 'image');
        $this->images->write('p/2/2.jpg', 'image');
        // Shipped with the release, never served from the storage
        $this->imagesFilesystem->write('p/index.php', '<?php');

        $this->assertSame(Command::SUCCESS, $this->tester->execute(['storage' => 'images', 'target' => 'target']));

        $this->assertSame('image', $this->target->read('p/1/1.jpg'));
        $this->assertSame(Visibility::PUBLIC, $this->target->visibility('p/2/2.jpg'));
        $this->assertFalse($this->target->fileExists('p/index.php'));
        $this->assertStringContainsString('p/index.php', $this->tester->getDisplay());
        $this->assertStringContainsString('2 file(s) copied, 0 already up to date, 1 skipped', $this->tester->getDisplay());
        $this->assertTrue($this->images->fileExists('p/1/1.jpg'), 'The source is never deleted.');
    }

    public function testOnlyMissingCopiesTheFilesMissingOrChanged(): void
    {
        $this->downloads->write('kept.zip', 'kept');
        $this->downloads->write('changed.zip', 'new content');
        $this->downloads->write('missing.zip', 'missing');
        $this->target->write('kept.zip', 'kept');
        $this->target->write('changed.zip', 'old');

        $this->assertSame(Command::SUCCESS, $this->tester->execute(['storage' => 'downloads', 'target' => 'target', '--only-missing' => true]));

        $this->assertSame('new content', $this->target->read('changed.zip'));
        $this->assertSame('missing', $this->target->read('missing.zip'));
        $this->assertStringContainsString('2 file(s) copied, 1 already up to date', $this->tester->getDisplay());
    }

    public function testCopyingAStorageOntoTheFilesystemItAlreadyUsesFails(): void
    {
        $this->images->write('p/1/1.jpg', 'image');

        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'images', 'target' => 'images_filesystem', '--only-missing' => true]));
        $this->assertStringContainsString('already stores its files', $this->tester->getDisplay());
    }

    public function testCopyingAStorageOntoAnotherFilesystemOfItsLocationFails(): void
    {
        $this->images->write('p/1/1.jpg', 'image');

        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'images', 'target' => 'same_location']));
        $this->assertStringContainsString('already stores its files', $this->tester->getDisplay());
        $this->assertSame('image', $this->images->read('p/1/1.jpg'));
        $this->assertSame(['p/1/1.jpg'], iterator_to_array($this->images->listFiles('', true), false), 'The probe file is deleted.');
    }

    public function testAListingFailureIsReported(): void
    {
        $this->imagesFilesystem = $this->createMock(Filesystem::class);
        $this->imagesFilesystem->method('listContents')->willThrowException(new UnableToListContents('Symbolic link encountered'));
        $this->images = $this->images->withFilesystem($this->imagesFilesystem);

        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'images', 'target' => 'target']));
        $this->assertStringContainsString('could not be listed', $this->tester->getDisplay());
    }

    public function testAnUnknownStorageFails(): void
    {
        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'missing', 'target' => 'target']));
        $this->assertStringContainsString('downloads, images', $this->tester->getDisplay());
    }

    public function testATargetThatIsNotAFilesystemFails(): void
    {
        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'images', 'target' => 'not_a_filesystem']));
        $this->assertSame(Command::FAILURE, $this->tester->execute(['storage' => 'images', 'target' => 'unknown']));
    }
}
