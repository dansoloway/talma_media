<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\GoogleDrive\DriveSyncService;
use Illuminate\Console\Command;
use Throwable;

class MediaSyncChangesCommand extends Command
{
    protected $signature = 'media:sync-changes
                            {--folder= : Override GOOGLE_DRIVE_FOLDER_ID}
                            {--no-thumbnails : Skip thumbnail jobs}
                            {--tagging : Emergency: queue TagMedia immediately (skips PM intake gate)}';

    protected $description = 'Apply Drive changes since the saved page token (index + thumbs; AI waits for PM intake)';

    public function handle(DriveSyncService $driveSync): int
    {
        $folderId = $this->option('folder') ?: null;

        $this->info('Starting Drive changes sync…');
        $this->line('Root folder: '.($folderId ?: (string) config('media.drive_folder_id')));

        try {
            $counts = $driveSync->syncChanges(
                rootFolderId: is_string($folderId) && $folderId !== '' ? $folderId : null,
                dispatchThumbnails: ! (bool) $this->option('no-thumbnails'),
                dispatchTagging: (bool) $this->option('tagging'),
            );
        } catch (Throwable $e) {
            $this->error('Changes sync failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Changes processed', $counts['processed']],
                ['Media upserted', $counts['media_upserted']],
                ['Media trashed', $counts['media_trashed']],
                ['Folders upserted', $counts['folders_upserted']],
                ['Thumbnail jobs', $counts['thumbnails_dispatched']],
                ['TagMedia jobs', $counts['tags_dispatched']],
                ['PM folder alerts', $counts['alerts_dispatched']],
            ],
        );

        $this->info('Changes sync complete.');
        $this->comment('AI tagging waits for PM intake at /intake. Enable schedule + MEDIA_PM_ALERTS_ENABLED when ready.');

        return self::SUCCESS;
    }
}
