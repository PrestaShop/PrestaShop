<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Util;

/**
 * This class handles a lock file that is used between processes to warn them that the Symfony cache is being cleared and other
 * processes should wait until it is done to continue their action. It allows being sure the container is up-to-date after some actions
 * that modify it are done (feature flag switching, module actions, ...). We use the flock function inner blocking system to temporarily
 * stop the processes. While the file is locked all other process wait until the lock is freed.
 *
 * When the initial process is done and releases the lock file all the locked processes will resume their job.
 */
class CacheClearLocker
{
    /**
     * Lock stream is saved as static field, this way if multiple services try to lock the same file (this can happen in
     * test environment), they will be able to detect that a lock has already been made by the current process.
     *
     * @var array<string, resource>
     */
    protected static array $lockStream = [];

    /**
     * Perform a lock on a file, this lock will be unlocked once the unlockFile method is called.
     * Until then any other process will have to wait until the file is unlocked.
     *
     * @param string $environment Kernel environment (prod, dev, test)
     * @param string $appId Kernel application ID (admin, admin-api, front)
     *
     * @return bool returns boolean indicating if the lock file was successfully locked
     */
    public static function lock(string $environment, string $appId): bool
    {
        $lockPath = self::getClearCacheLockPath($environment, $appId);
        $lockStream = @fopen($lockPath, 'c');
        if (false === $lockStream) {
            // Could not open writable lock for some reason
            return false;
        }

        // Non-blocking flock, if false is returned it means the file is already locked (meaning the cache is being cleared by another process)
        $fileLocked = flock($lockStream, LOCK_EX | LOCK_NB);
        if (false === $fileLocked) {
            // Clear cache is already locked by another process, so we simply return
            fclose($lockStream);

            return false;
        }

        // The empty lock file survives unlock(), so CLI and web workers must both be able to reopen it.
        // On Unix, the creating account's umask may restrict access until the owner adjusts the mode.
        // CLI and PHP-FPM may run under different users, so the persistent lock must be writable by both.
        if (DIRECTORY_SEPARATOR === '/') {
            $stat = fstat($lockStream);
            if ($stat === false || (($stat['mode'] & 0666) !== 0666 && (is_link($lockPath) || !@chmod($lockPath, 0666)))) {
                self::unlockCacheStream($lockStream, $lockPath);

                return false;
            }
        }

        // Save the locked stream so that we can close it later and most importantly, the process doesn't block it self
        // during the cache clear operation which reboots the app
        self::$lockStream[$lockPath] = $lockStream;

        return true;
    }

    /**
     * Release the lock on the file, this will unblock processes that were waiting for it.
     *
     * @param string $environment Kernel environment (prod, dev, test)
     * @param string $appId Kernel application ID (admin, admin-api, front)
     *
     * @return void
     */
    public static function unlock(string $environment, string $appId): void
    {
        $lockPath = self::getClearCacheLockPath($environment, $appId);
        if (!isset(self::$lockStream[$lockPath])) {
            return;
        }

        self::unlockCacheStream(self::$lockStream[$lockPath], $lockPath);
        unset(self::$lockStream[$lockPath]);
    }

    public static function isLockedByCurrentProcess(string $environment, string $appId): bool
    {
        return isset(self::$lockStream[self::getClearCacheLockPath($environment, $appId)]);
    }

    /**
     * This method is blocking, it means no further code will be executed after this method is called
     * until the locked file has been released by another process. If no process locked the file it
     * executes instantaneously.
     *
     * @param string $environment Kernel environment (prod, dev, test)
     * @param string $appId Kernel application ID (admin, admin-api, front)
     *
     * @return bool Whether the process can safely continue after waiting
     */
    public static function waitUntilUnlocked(string $environment, string $appId): bool
    {
        $lockPath = self::getClearCacheLockPath($environment, $appId);

        if (!file_exists($lockPath)) {
            // No lock file means that no cache clear is currently in progress.
            return true;
        }

        // CLI environment shouldn't be blocked, this allows for example clearing the cache even when the kernel is blocked for HTTP requests
        // which is exactly what the SymfonyCacheClearer does.
        if (PHPCli::isPHPCli()) {
            return true;
        }

        if (isset(self::$lockStream[$lockPath])) {
            // If lockStream is not null it means we are actually in the process that locked it, we don't wait for anything
            // or the cache clear will never happen
            return true;
        }

        $lockStream = @fopen($lockPath, 'r');
        if (false === $lockStream) {
            // No readable lock file to wait on.
            return false;
        }

        // Check if the lock file is currently locked (see locksCacheClear responsible for locking this file), this
        // function call is blocking until the lock has been released.
        if (!flock($lockStream, LOCK_SH)) {
            fclose($lockStream);

            return false;
        }

        // Now that the file is unlocked it means the cache has been cleared we can safely continue the process as the container
        // has been rebuilt and is good to go.
        self::unlockCacheStream($lockStream, $lockPath);

        return true;
    }

    /**
     * @param resource $lockStream
     */
    protected static function unlockCacheStream($lockStream, string $lockPath): void
    {
        // Keep the lock file so waiting processes and new arrivals always lock the same file.
        flock($lockStream, LOCK_UN);
        fclose($lockStream);
    }

    /**
     * The lock file path must reflect the kernel it is linked to, but it's important that it's not in the kernel
     * cache folder itself because the whole folder could be removed during cache clearing, and we don't want the lock
     * to be removed when that happens, or the lock file to prevent the removal either.
     *
     * @param string $environment Kernel environment (prod, dev, test)
     * @param string $appId Kernel application ID (admin, admin-api, front)
     *
     * @return string
     */
    protected static function getClearCacheLockPath(string $environment, string $appId): string
    {
        $cacheDir = self::getCacheDir();

        return sprintf('%s/%s_%s_cache_clear.lock', $cacheDir, $appId, $environment);
    }

    protected static function getCacheDir(): string
    {
        return static::getProjectDir() . '/var/cache';
    }

    protected static function getProjectDir(): string
    {
        return realpath(__DIR__ . '/../../..');
    }
}
