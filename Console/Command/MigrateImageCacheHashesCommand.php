<?php

declare(strict_types=1);

namespace RunAsRoot\ImageCacheMigration\Console\Command;

use RunAsRoot\ImageCacheMigration\Model\CacheDirectoryMigrator;
use RunAsRoot\ImageCacheMigration\Model\HashMapBuilder;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Magento\Framework\App\Area;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Renames the catalog image cache directories generated before the Magento 2.4.9 upgrade to the new hashes
 * and leaves symlinks with the old names, so both the old and the new URLs of the images keep working
 */
class MigrateImageCacheHashesCommand extends Command
{
    private const OPTION_DRY_RUN = 'dry-run';

    public function __construct(
        private readonly HashMapBuilder $hashMapBuilder,
        private readonly CacheDirectoryMigrator $migrator,
        private readonly MediaConfig $mediaConfig,
        private readonly Filesystem $filesystem,
        private readonly State $appState
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('run-as-root:image-cache:migrate-hashes');
        $this->setDescription(
            'Renames the catalog image cache directories to the new (md5) hashes, leaves symlinks with the old names'
        );
        $this->addOption(
            self::OPTION_DRY_RUN,
            null,
            InputOption::VALUE_NONE,
            'Only show what would be changed'
        );
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool) $input->getOption(self::OPTION_DRY_RUN);
        $cacheDirectory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)
            ->getAbsolutePath($this->mediaConfig->getBaseMediaPath() . '/cache');

        // The view configuration and the design themes are resolved for the frontend area
        $hashMap = $this->appState->emulateAreaCode(Area::AREA_FRONTEND, fn () => $this->hashMapBuilder->build());
        $output->writeln(sprintf('Known image parameter sets: %d', count($hashMap)));

        $result = $this->migrator->migrate(rtrim($cacheDirectory, '/'), $hashMap, $dryRun);

        $output->writeln(sprintf('Directories %s: %d', $dryRun ? 'to rename' : 'renamed', $result['renamed']));
        $output->writeln(sprintf(
            'Directories %s (the directory with the new hash already existed and %s deleted): %d',
            $dryRun ? 'to rename' : 'renamed',
            $dryRun ? 'would be' : 'was',
            $result['replaced']
        ));
        $output->writeln(sprintf('Old names already symlinked: %d', $result['alreadyLinked']));
        if ($result['unmapped']) {
            $output->writeln(sprintf(
                'Directories not matching any image of view.xml (left untouched): %d',
                count($result['unmapped'])
            ));
        }
        if ($result['failed']) {
            $output->writeln(sprintf('<error>Directories that could not be migrated: %d</error>', $result['failed']));
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
