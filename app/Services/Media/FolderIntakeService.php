<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Jobs\TagMedia;
use App\Models\Folder;
use App\Models\Media;
use App\Models\User;
use App\Services\Tagging\FolderContextTagger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FolderIntakeService
{
    public function __construct(private readonly FolderContextTagger $folderContextTagger) {}

    /**
     * Confirm folder metadata and start AI tagging for untagged images in the folder.
     *
     * @param  array{year?: int|string|null, program?: string|null, category?: string|null, place?: string|null}  $hints
     * @return array{tagged_jobs: int, folder_tags_applied: int}
     */
    public function approveAndStartTagging(Folder $folder, User $user, array $hints): array
    {
        $year = isset($hints['year']) && $hints['year'] !== '' && $hints['year'] !== null
            ? (int) $hints['year']
            : null;
        $program = filled($hints['program'] ?? null) ? trim((string) $hints['program']) : null;
        $category = filled($hints['category'] ?? null) ? trim((string) $hints['category']) : null;
        $place = filled($hints['place'] ?? null) ? trim((string) $hints['place']) : null;

        if ($program === null && $category === null) {
            throw new InvalidArgumentException('A program or a category is required before starting ingestion.');
        }

        if ($year !== null && ($year < 1990 || $year > 2100)) {
            throw new InvalidArgumentException('Year must be between 1990 and 2100.');
        }

        return DB::transaction(function () use ($folder, $user, $year, $program, $category, $place): array {
            $folder->forceFill([
                'year' => $year,
                'program' => $program,
                'category' => $category,
                'place' => $place,
                'intake_status' => Folder::INTAKE_APPROVED,
                'intake_approved_at' => now(),
                'intake_approved_by' => $user->id,
            ])->save();

            $folderTagsApplied = 0;
            $taggedJobs = 0;

            $mediaItems = Media::query()
                ->where('folder_id', $folder->id)
                ->where('status', Media::STATUS_ACTIVE)
                ->orderBy('id')
                ->get();

            foreach ($mediaItems as $media) {
                $this->folderContextTagger->apply($media->fresh(['folder']));
                $folderTagsApplied++;

                if (! $media->isImage()) {
                    continue;
                }

                if (filled($media->prompt_version) && filled($media->caption)) {
                    continue;
                }

                TagMedia::dispatch($media->id);
                $taggedJobs++;
            }

            return [
                'tagged_jobs' => $taggedJobs,
                'folder_tags_applied' => $folderTagsApplied,
            ];
        });
    }
}
