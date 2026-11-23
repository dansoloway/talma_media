<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Folder;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class MediaIntakeResetPendingCommand extends Command
{
    protected $signature = 'media:intake-reset-pending
                            {--dry-run : List folders that would be reset without writing}
                            {--all-approved : Reset every approved folder (even if all images are already tagged)}';

    protected $description = 'Mark approved folders as intake-pending so they reappear on /intake (initial archive backfill)';

    public function handle(): int
    {
        $query = Folder::query()
            ->where('intake_status', Folder::INTAKE_APPROVED)
            ->whereHas('media', fn (Builder $q) => $q->where('status', Media::STATUS_ACTIVE));

        if (! $this->option('all-approved')) {
            $query->whereHas('media', function (Builder $q): void {
                $q->where('status', Media::STATUS_ACTIVE)
                    ->where('mime_type', 'like', 'image/%')
                    ->where(function (Builder $inner): void {
                        $inner->whereNull('prompt_version')->orWhereNull('caption');
                    });
            });
        }

        $folders = $query->orderBy('path')->get(['id', 'name', 'path', 'intake_status']);

        if ($folders->isEmpty()) {
            $this->info('No approved folders matched. Nothing to reset.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Path'],
            $folders->map(fn (Folder $folder): array => [
                $folder->id,
                $folder->path ?: $folder->name,
            ])->all(),
        );

        if ($this->option('dry-run')) {
            $this->comment('Dry run: '.$folders->count().' folder(s) would be set to intake pending.');

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($folders as $folder) {
            $folder->markIntakePending();
            $count++;
        }

        $this->info("Reset {$count} folder(s) to intake pending. Open /intake to work them bit by bit.");

        return self::SUCCESS;
    }
}
