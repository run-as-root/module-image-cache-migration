<?php

declare(strict_types=1);

namespace RunAsRoot\ImageCacheMigration\Model;

// phpcs:disable Magento2.Functions.DiscouragedFunction

/**
 * Renames the catalog image cache directories to the new hashes and leaves symlinks under the old names
 *
 * If the directory with the new hash already exists (the images were generated after the deployment), it is deleted
 * and replaced with the old one, so the images are not generated again.
 *
 * The symlinks are relative, so they stay valid when the media directory is moved or mounted somewhere else.
 */
class CacheDirectoryMigrator
{
    /**
     * @param string $cacheDirectory absolute path to the catalog/product/cache directory
     * @param array<string, string> $hashMap old hash => new hash
     * @return array{renamed: int, replaced: int, alreadyLinked: int, failed: int, unmapped: string[]}
     */
    public function migrate(string $cacheDirectory, array $hashMap, bool $dryRun): array
    {
        $result = ['renamed' => 0, 'replaced' => 0, 'alreadyLinked' => 0, 'failed' => 0, 'unmapped' => []];

        $known = array_merge(array_keys($hashMap), array_values($hashMap));
        $names = is_dir($cacheDirectory) ? (scandir($cacheDirectory) ?: []) : [];

        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            if (!isset($hashMap[$name])) {
                if (!in_array($name, $known, true)) {
                    $result['unmapped'][] = $name;
                }
                continue;
            }

            $oldPath = $cacheDirectory . '/' . $name;
            $newName = $hashMap[$name];
            $newPath = $cacheDirectory . '/' . $newName;

            if (is_link($oldPath)) {
                $result['alreadyLinked']++;
            } elseif (is_dir($oldPath)) {
                $this->migrateDirectory($oldPath, $newPath, $newName, $dryRun, $result);
            }
        }

        return $result;
    }

    private function migrateDirectory(
        string $oldPath,
        string $newPath,
        string $newName,
        bool $dryRun,
        array &$result
    ): void {
        $newExists = file_exists($newPath) || is_link($newPath);

        if ($newExists && (is_link($newPath) || !is_dir($newPath))) {
            // Something unexpected is in the way, leave it for a manual check
            $result['failed']++;

            return;
        }

        if ($dryRun) {
            $result[$newExists ? 'replaced' : 'renamed']++;

            return;
        }

        if ($newExists && !$this->deleteDirectory($newPath)) {
            $result['failed']++;

            return;
        }

        // The old name becomes a relative symlink to the new directory
        if (rename($oldPath, $newPath) && symlink($newName, $oldPath)) {
            $result[$newExists ? 'replaced' : 'renamed']++;
        } else {
            $result['failed']++;
        }
    }

    /**
     * Deletes the directory with all its content, symlinks inside are removed without following them
     */
    private function deleteDirectory(string $directory): bool
    {
        exec('rm -rf -- ' . escapeshellarg($directory), $output, $exitCode);

        return $exitCode === 0 && !file_exists($directory);
    }
}
