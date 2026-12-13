<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Contracts\Translation\TranslatorInterface;

class ThumbnailRegenerationStorageTest extends TestCase
{
    private string $directory;
    private FilesystemAdapter $cache;
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/thumbnail-storage-' . bin2hex(random_bytes(6));
        $this->cache = new FilesystemAdapter('thumbnails', 0, $this->directory . '/state');
        $this->lockFactory = new LockFactory(new FlockStore($this->directory . '/locks'));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testGlobalLockExcludesAnotherStorage(): void
    {
        $first = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $second = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $first->acquire();
        try {
            try {
                $second->acquire();
                self::fail('A held lock must exclude another request.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING, $e->getCode());
                self::assertNull($e->getCancellableRunId());
            }
        } finally {
            $lock->release();
        }
    }

    public function testReservedRunIsDisclosedOnlyToItsOwnerStartingAnotherRun(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('first', 1, [], []);
            foreach ([1 => $state['runId'], 2 => null] as $employeeId => $expectedRunId) {
                try {
                    $storage->start('second', $employeeId, [], []);
                    self::fail('An active reservation must prevent a new start.');
                } catch (RegenerateThumbnailsException $e) {
                    self::assertSame(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING, $e->getCode());
                    self::assertSame($expectedRunId, $e->getCancellableRunId());
                }
            }
            try {
                $storage->assertAvailable();
                self::fail('Synchronous regeneration must respect the reservation.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING, $e->getCode());
                self::assertNull($e->getCancellableRunId());
            }
            self::assertSame($state, $storage->start('first', 1, [], []));
        } finally {
            $lock->release();
        }
    }

    public function testCancellationChecksOwnerAndCannotCancelAReplacementRun(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $first = $storage->start('first', 1, [], []);
            try {
                $storage->cancel($first['runId'], 2);
                self::fail('Another employee must not cancel the run.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::PROCESS_FORBIDDEN, $e->getCode());
            }
            self::assertSame($first, $storage->start('first', 1, [], []));
            $cancelled = $storage->cancel($first['runId'], 1);
            self::assertSame('cancelled', $cancelled['status']);
            self::assertSame($cancelled, $storage->cancel($first['runId'], 1));
            self::assertSame($cancelled, $storage->beginBatch($first['runId'], 1, [], 1));

            $second = $storage->start('second', 1, [], []);
            try {
                $storage->cancel($first['runId'], 1);
                self::fail('A stale confirmation must not cancel the replacement run.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::PROCESS_NOT_FOUND, $e->getCode());
            }
            self::assertSame($second, $storage->start('second', 1, [], []));
        } finally {
            $lock->release();
        }
    }

    public function testFailedCancellationSavePreservesCheckpointAndLists(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('first', 1, [], []);
            $storage->storeLists(['1.jpg'], ['1-home_default.jpg']);
            $storage->beginBatch($state['runId'], 1, [], 1);
            $checkpoint = $storage->completeBatch($state['runId'], 1, 1, ['offset' => 1], ['doneCount' => 1]);
        } finally {
            $lock->release();
        }

        $failingCache = $this->createMock(CacheItemPoolInterface::class);
        $failingCache->method('getItem')->willReturnCallback(fn (string $key): CacheItemInterface => $this->cache->getItem($key));
        $failingCache->expects(self::once())->method('save')->willReturn(false);
        $failingCache->expects(self::never())->method('deleteItems');
        $storage = new ThumbnailRegenerationStorage($failingCache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            try {
                $storage->cancel($state['runId'], 1);
                self::fail('A failed state save must not report successful cancellation.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e->getCode());
            }

            self::assertSame($checkpoint, $this->cache->getItem('state')->get());
            self::assertSame([
                'originals' => ['1.jpg'],
                'thumbnails' => ['1-home_default.jpg'],
            ], $storage->loadLists());
        } finally {
            $lock->release();
        }
    }

    public function testFailedCancellationCleanupKeepsTerminalStateUntilNextStart(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('first', 1, [], []);
            $storage->storeLists(['1.jpg'], ['1-home_default.jpg']);
        } finally {
            $lock->release();
        }

        $failingCache = $this->createMock(CacheItemPoolInterface::class);
        $failingCache->method('getItem')->willReturnCallback(fn (string $key): CacheItemInterface => $this->cache->getItem($key));
        $failingCache->method('save')->willReturnCallback(fn (CacheItemInterface $item): bool => $this->cache->save($item));
        $failingCache->expects(self::once())->method('deleteItems')->willReturnCallback(function (array $keys): bool {
            $this->cache->deleteItem($keys[0]);

            return false;
        });
        $storage = new ThumbnailRegenerationStorage($failingCache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            try {
                $storage->cancel($state['runId'], 1);
                self::fail('A failed cleanup must report a storage error.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e->getCode());
            }

            $cancelled = $this->cache->getItem('state')->get();
            self::assertSame('cancelled', $cancelled['status']);
            self::assertFalse($cancelled['inProgress']);
            self::assertSame($cancelled, $storage->beginBatch($state['runId'], 1, [], 1));
            self::assertSame($cancelled, $storage->cancel($state['runId'], 1));
            self::assertTrue($this->cache->hasItem('thumbnails'));
        } finally {
            $lock->release();
        }

        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $replacement = $storage->start('second', 1, [], []);
            self::assertSame('running', $replacement['status']);
            self::assertNotSame($state['runId'], $replacement['runId']);
            self::assertFalse($this->cache->hasItem('originals'));
            self::assertFalse($this->cache->hasItem('thumbnails'));
        } finally {
            $lock->release();
        }
    }

    public function testCompletedBatchIsReplayedAndRunRemainsReservedBetweenRequests(): void
    {
        $first = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $first->acquire();
        try {
            $state = $first->start('request', 1, ['shopId' => 1], ['image' => 'products']);
            self::assertSame($state, $first->start('request', 1, ['shopId' => 1], ['image' => 'products']));
            self::assertTrue($first->beginBatch($state['runId'], 1, ['shopId' => 1], 1)['inProgress']);
            $first->completeBatch($state['runId'], 1, 1, ['offset' => 1], ['doneCount' => 1]);
        } finally {
            $lock->release();
        }

        $second = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $second->acquire();
        try {
            $replayed = $second->beginBatch($state['runId'], 1, ['shopId' => 1], 1);
            self::assertFalse($replayed['inProgress']);
            self::assertSame(['doneCount' => 1], $replayed['result']);

            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);
            $second->assertAvailable();
        } finally {
            $lock->release();
        }
    }

    public function testInterruptedBatchIsRejectedInsteadOfReplayed(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('request', 1, [], []);
            $storage->beginBatch($state['runId'], 1, [], 1);
            $storage->completeBatch($state['runId'], 1, 1, ['processed' => 2], ['processed' => 2]);
            $storage->beginBatch($state['runId'], 1, [], 2);
        } finally {
            // Simulate a request ending without a completed batch checkpoint.
            $lock->release();
        }

        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            try {
                $storage->beginBatch($state['runId'], 1, [], 2);
                self::fail('An uncertain batch must not be replayed.');
            } catch (RegenerateThumbnailsException $e) {
                self::assertSame(RegenerateThumbnailsException::PROCESS_INTERRUPTED, $e->getCode());
            }
            $failed = $storage->beginBatch($state['runId'], 1, [], 2);
            self::assertSame('failed', $failed['status']);
            self::assertSame(RegenerateThumbnailsException::PROCESS_INTERRUPTED, $failed['result']['errorCode']);
            self::assertSame(['processed' => 2], $failed['progress']);
            self::assertSame($failed, $storage->beginBatch($state['runId'], 1, [], 3));
        } finally {
            $lock->release();
        }
    }

    public function testUnreadablePayloadCannotContinueThePreviousRun(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('request', 1, [], []);
            foreach ((new Finder())->files()->in($this->directory . '/state') as $file) {
                // Keep the cache header; make decoding fail on an unavailable class.
                $parts = explode("\n", $file->getContents(), 3);
                file_put_contents($file->getPathname(), $parts[0] . "\n" . $parts[1] . "\n" . 'O:23:"MissingThumbnailPayload":0:{}');
            }

            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_NOT_FOUND);
            $storage->beginBatch($state['runId'], 1, [], 1);
        } finally {
            $lock->release();
        }
    }

    public function testMarkerSaveFailureIsReportedBeforeBatchCanStart(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('request', 1, [], []);
        } finally {
            $lock->release();
        }

        $failingCache = $this->createMock(CacheItemPoolInterface::class);
        $failingCache->method('getItem')->with('state')->willReturn($this->cache->getItem('state'));
        $failingCache->method('save')->willReturn(false);
        $storage = new ThumbnailRegenerationStorage($failingCache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::STATE_STORAGE_ERROR);
            $storage->beginBatch($state['runId'], 1, [], 1);
        } finally {
            $lock->release();
        }
    }

    #[DataProvider('provideCheckpointCompletions')]
    public function testFailedCompletionKeepsMarkerAndDoesNotReplayImageEffects(bool $terminal): void
    {
        $regenerator = $this->createMock(ImageThumbnailsRegenerator::class);
        $images = $this->createMock(ProductImageRepository::class);
        $types = $this->createMock(ImageTypeRepository::class);
        $types->method('findBy')->willReturn([]);
        $languages = $this->createMock(LanguageRepositoryInterface::class);
        $languages->method('findAll')->willReturn([]);
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->method('get')->willReturn(null);
        $translator = $this->createMock(TranslatorInterface::class);
        $effects = [];
        $regenerator->expects(self::once())->method('getOriginalImageNames')
            ->willReturn($terminal ? ['1.jpg'] : ['1.jpg', '2.jpg']);
        $regenerator->expects(self::once())->method('regenerateImage')
            ->willReturnCallback(static function (string $directory, string $name) use (&$effects): array {
                $effects[] = $name;

                return [];
            });

        $failedCompletion = false;
        $failingCache = $this->createMock(CacheItemPoolInterface::class);
        $failingCache->method('getItem')->willReturnCallback(fn (string $key): CacheItemInterface => $this->cache->getItem($key));
        $failingCache->method('clear')->willReturnCallback(fn (): bool => $this->cache->clear());
        $failingCache->method('deleteItems')->willReturnCallback(fn (array $keys): bool => $this->cache->deleteItems($keys));
        $failingCache->method('save')->willReturnCallback(function (CacheItemInterface $item) use (&$failedCompletion, $terminal): bool {
            $value = $item->get();
            if ($item->getKey() === 'state' && $value['sequence'] === 2 && !$value['inProgress']) {
                self::assertSame($terminal ? 'finished' : 'running', $value['status']);
                $failedCompletion = true;

                return false;
            }

            return $this->cache->save($item);
        });
        $newProcessor = static fn (ThumbnailRegenerationStorage $storage): ThumbnailRegenerationProcessor => new ThumbnailRegenerationProcessor(
            $storage,
            $regenerator,
            $images,
            $types,
            $languages,
            $configuration,
            $translator,
        );
        $processor = $newProcessor(new ThumbnailRegenerationStorage($failingCache, $this->lockFactory));
        $constraint = ShopConstraint::allShops();
        $run = $processor->start('checkpoint', 1, 'categories', 0, false, $constraint, 1);
        $confirmed = $processor->runBatch($run['runId'], 1, 1, 1, $constraint, 1);
        self::assertSame('running', $confirmed['status']);

        try {
            $processor->runBatch($run['runId'], 1, 2, 1, $constraint, 1);
            self::fail('A failed completion must not return a successful checkpoint.');
        } catch (RegenerateThumbnailsException $e) {
            self::assertSame(RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e->getCode());
        }

        self::assertTrue($failedCompletion);
        self::assertSame(['1.jpg'], $effects);
        $persisted = $this->cache->getItem('state')->get();
        self::assertTrue($persisted['inProgress']);
        self::assertSame(2, $persisted['sequence']);
        self::assertSame('running', $persisted['status']);
        self::assertSame(0, $persisted['progress']['processed']);
        self::assertSame($confirmed, $persisted['result']);
        self::assertSame(!$terminal, $this->cache->hasItem('originals'));
        self::assertSame(!$terminal, $this->cache->hasItem('thumbnails'));

        $processor = $newProcessor(new ThumbnailRegenerationStorage($this->cache, new LockFactory(new FlockStore($this->directory . '/locks'))));
        try {
            $processor->runBatch($run['runId'], 1, 2, 1, $constraint, 1);
            self::fail('A fresh request must reject the uncertain batch instead of replaying images.');
        } catch (RegenerateThumbnailsException $e) {
            self::assertSame(RegenerateThumbnailsException::PROCESS_INTERRUPTED, $e->getCode());
        }
        $failed = $processor->runBatch($run['runId'], 1, 2, 1, $constraint, 1);
        self::assertSame('failed', $failed['status']);
        self::assertSame(RegenerateThumbnailsException::PROCESS_INTERRUPTED, $failed['errorCode']);
        self::assertSame(0, $failed['batchCount']);
        self::assertSame(0, $failed['processed']);
        self::assertSame(['1.jpg'], $effects);
    }

    public static function provideCheckpointCompletions(): iterable
    {
        yield 'intermediate checkpoint' => [false];
        yield 'terminal checkpoint after list cleanup' => [true];
    }
}
