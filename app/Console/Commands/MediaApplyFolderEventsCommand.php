<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Services\Tagging\Taxonomy;
use Illuminate\Console\Command;

class MediaApplyFolderEventsCommand extends Command
{
    protected $signature = 'media:apply-folder-events
                            {--file= : CSV with folder_id,folder_path,event columns (defaults to docs/folder-events.csv)}
                            {--dry-run : Show what would be tagged without writing}';

    protected $description = 'Apply event tags to every file in the folders listed in a folder-to-event CSV';

    public function handle(Taxonomy $taxonomy): int
    {
        $path = (string) ($this->option('file') ?: base_path('docs/folder-events.csv'));

        if (! is_readable($path)) {
            $this->error('Cannot read '.$path);

            return self::FAILURE;
        }

        $rows = $this->readRows($path);
        $dryRun = (bool) $this->option('dry-run');
        $report = [];
        $totalTagged = 0;
        $hadErrors = false;

        foreach ($rows as $row) {
            $folder = Folder::query()->find($row['folder_id']);
            if ($folder === null) {
                $report[] = [$row['folder_id'], $row['folder_path'], $row['event'], 'folder not found'];
                $hadErrors = true;

                continue;
            }

            $tag = $taxonomy->resolveTag('event', $row['event']);
            if ($tag === null) {
                $report[] = [$folder->id, $folder->path, $row['event'], 'unknown event (run TagTaxonomySeeder?)'];
                $hadErrors = true;

                continue;
            }

            $status = ($folder->path ?? $folder->name) !== $row['folder_path'] && $row['folder_path'] !== ''
                ? 'path differs from CSV'
                : 'ok';

            $tagged = 0;
            $skipped = 0;

            $mediaItems = Media::query()
                ->where('folder_id', $folder->id)
                ->where('status', Media::STATUS_ACTIVE)
                ->get(['id']);

            foreach ($mediaItems as $media) {
                $existing = MediaTag::query()
                    ->where('media_id', $media->id)
                    ->where('tag_id', $tag->id)
                    ->first();

                if ($existing !== null && $existing->isProtectedFromAiOverwrite()) {
                    $skipped++;

                    continue;
                }

                if (! $dryRun) {
                    MediaTag::query()->updateOrCreate(
                        ['media_id' => $media->id, 'tag_id' => $tag->id],
                        [
                            'source' => MediaTag::SOURCE_FOLDER,
                            'confidence' => 1.0,
                            'status' => MediaTag::STATUS_CONFIRMED,
                            'by_user' => null,
                        ],
                    );
                }

                $tagged++;
            }

            $totalTagged += $tagged;
            $report[] = [
                $folder->id,
                $folder->path ?? $folder->name,
                $tag->label_en,
                $status.' · '.$tagged.' tagged'.($skipped > 0 ? ', '.$skipped.' skipped (manual/rejected)' : ''),
            ];
        }

        $this->table(['Folder', 'Path', 'Event', 'Result'], $report);

        $this->info(($dryRun ? 'Dry run: would tag ' : 'Tagged ').$totalTagged.' file(s).');

        if ($hadErrors) {
            $this->warn('Some rows were skipped. Fix them in the CSV and re-run; the command is safe to repeat.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{folder_id: int, folder_path: string, event: string}>
     */
    private function readRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        $rows = [];
        $header = fgetcsv($handle, escape: '');

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($header === false || count($line) < 3 || trim((string) $line[0]) === '') {
                continue;
            }

            $rows[] = [
                'folder_id' => (int) $line[0],
                'folder_path' => trim((string) $line[1]),
                'event' => trim((string) $line[2]),
            ];
        }

        fclose($handle);

        return $rows;
    }
}
