<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Folder;
use App\Models\Media;
use App\Services\Tagging\FolderContextTagger;
use App\Services\Tagging\Taxonomy;
use Illuminate\Console\Command;

class MediaApplyFolderTagsCommand extends Command
{
    protected $signature = 'media:apply-folder-tags
                            {--dry-run : Report what would be tagged without writing}';

    protected $description = 'Copy each folder\'s program, category, event and location onto its files as folder tags (no AI, no intake change)';

    public function handle(Taxonomy $taxonomy, FolderContextTagger $folderContextTagger): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $folders = Folder::query()
            ->where(function ($query): void {
                $query->whereNotNull('program')
                    ->orWhereNotNull('category')
                    ->orWhereNotNull('event')
                    ->orWhereNotNull('place');
            })
            ->orderBy('path')
            ->get(['id', 'name', 'path', 'year', 'program', 'category', 'event', 'place']);

        $rows = [];
        $unresolved = [];
        $folderTotal = 0;
        $fileTotal = 0;

        foreach ($folders as $folder) {
            $mediaQuery = Media::query()
                ->where('folder_id', $folder->id)
                ->where('status', Media::STATUS_ACTIVE);

            $fileCount = (clone $mediaQuery)->count();
            if ($fileCount === 0) {
                continue;
            }

            $folderTotal++;
            $fileTotal += $fileCount;

            if (filled($folder->program) && $taxonomy->resolveTag('program', (string) $folder->program) === null) {
                $unresolved['program: '.$folder->program] = true;
            }

            if (filled($folder->category) && $taxonomy->resolveTag('category', (string) $folder->category) === null) {
                $unresolved['category: '.$folder->category] = true;
            }

            if (filled($folder->place) && $taxonomy->resolveTag('location', (string) $folder->place) === null) {
                $unresolved['location: '.$folder->place] = true;
            }

            $rows[] = [
                $folder->path ?? $folder->name,
                $folder->program ?? '-',
                $folder->category ?? '-',
                filled($folder->event) ? ($taxonomy->eventTagForFolder($folder->event, $folder->year)->label_en ?? '-') : '-',
                $folder->place ?? '-',
                $fileCount,
            ];

            if ($dryRun) {
                continue;
            }

            $mediaQuery->orderBy('id')->chunkById(200, function ($chunk) use ($folder, $folderContextTagger): void {
                foreach ($chunk as $media) {
                    $media->setRelation('folder', $folder);
                    $folderContextTagger->apply($media);
                }
            });
        }

        $this->table(['Folder', 'Program', 'Category', 'Event', 'Location', 'Files'], $rows);

        if ($unresolved !== []) {
            $this->warn('Not in the taxonomy, so skipped (add them in /admin or fix the folder name):');
            foreach (array_keys($unresolved) as $value) {
                $this->line('  - '.$value);
            }
        }

        $verb = $dryRun ? 'Dry run: would apply folder tags to' : 'Applied folder tags to';
        $this->info("{$verb} {$fileTotal} file(s) across {$folderTotal} folder(s).");

        return self::SUCCESS;
    }
}
