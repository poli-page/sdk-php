<?php

declare(strict_types=1);

namespace PoliPage\Tests\Support;

/**
 * A directory of a test's own under the system temp directory.
 */
final class TemporaryDirectory
{
    public static function create(string $prefix): string
    {
        $directory = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException('Cannot create ' . $directory);
        }

        return $directory;
    }

    /** Copies the tree under `$source` to `$target`, which must not exist. */
    public static function copy(string $source, string $target): void
    {
        mkdir($target);
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($entries as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $copy = $target . substr($entry->getPathname(), strlen($source));
            $entry->isDir() ? mkdir($copy) : copy($entry->getPathname(), $copy);
        }
    }

    /** Removes the directory and all it holds; a link is removed, not followed. */
    public static function remove(string $directory): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            \assert($entry instanceof \SplFileInfo);
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
                continue;
            }
            // Git writes its objects read-only, which Windows refuses to unlink.
            if (PHP_OS_FAMILY === 'Windows') {
                chmod($entry->getPathname(), 0600);
            }
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
