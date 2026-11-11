<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use App\Models\MediaTag;
use App\Services\Tagging\MediaTaggingPrompt;
use App\Services\Tagging\TaggingEvaluator;
use App\Services\Tagging\TaggingPreview;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class MediaEvaluatePromptCommand extends Command
{
    /**
     * Score the current prompt against staff-confirmed / manual tags (no DB writes).
     *
     * Workflow:
     *   1. Edit resources/ai-prompts/media-tagging/{version}.txt
     *   2. Bump MEDIA_AI_PROMPT_VERSION
     *   3. php artisan media:evaluate-prompt --limit=20
     *   4. If metrics look good: media:tag --stale --limit=N , then review in the UI
     */
    protected $signature = 'media:evaluate-prompt
                            {--limit=20 : Max photos with ground-truth tags to score}
                            {--id= : Evaluate a single media id}
                            {--ids= : Comma-separated media ids}
                            {--verbose-diff : Print per-photo matched/missed/extra/rejected rows}';

    protected $description = 'Dry-run the current AI prompt on reviewed photos and score against confirmed/manual tags.';

    public function handle(
        TaggingPreview $taggingPreview,
        TaggingEvaluator $evaluator,
        MediaTaggingPrompt $prompt,
    ): int {
        $this->info('Prompt version: '.$prompt->version());
        $this->line('Prompt file: '.$prompt->pathFor());
        $versions = $prompt->availableVersions();
        $this->line('Available versions: '.($versions === [] ? '(none)' : implode(', ', $versions)));
        $this->newLine();

        try {
            $prompt->systemPrompt();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $mediaItems = $this->resolveMedia();
        if ($mediaItems->isEmpty()) {
            $this->warn('No matching photos with confirmed/manual tags. Confirm some tags in the review queue first.');

            return self::SUCCESS;
        }

        $comparisons = [];
        $failures = 0;

        foreach ($mediaItems as $media) {
            $this->comment('Evaluating media #'.$media->id.' ('.$media->name.')…');

            try {
                $preview = $taggingPreview->preview($media);
                $comparison = $evaluator->compare($media, $preview['validated']['tags']);
                $comparisons[] = $comparison;

                $this->line(sprintf(
                    '  gold=%d proposed=%d matched=%d missed=%d extra=%d rejected_hits=%d  P=%s R=%s',
                    $comparison['gold_count'],
                    $comparison['proposed_count'],
                    count($comparison['matched']),
                    count($comparison['missed']),
                    count($comparison['extra']),
                    count($comparison['rejected_hits']),
                    $this->formatRatio($comparison['precision']),
                    $this->formatRatio($comparison['recall']),
                ));

                if ($this->option('verbose-diff')) {
                    $this->printDiff($comparison);
                }
            } catch (Throwable $e) {
                $failures++;
                $this->error('  failed: '.$e->getMessage());
            }
        }

        $summary = $evaluator->aggregate($comparisons);

        $this->newLine();
        $this->info('Summary (no DB writes)');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Photos scored', (string) $summary['photos']],
                ['Photos with gold tags', (string) $summary['photos_with_gold']],
                ['Gold tags', (string) $summary['gold_tags']],
                ['Proposed tags', (string) $summary['proposed_tags']],
                ['Matched', (string) $summary['matched']],
                ['Missed', (string) $summary['missed']],
                ['Extra', (string) $summary['extra']],
                ['Rejected re-proposed', (string) $summary['rejected_hits']],
                ['Precision', $this->formatRatio($summary['precision'])],
                ['Recall', $this->formatRatio($summary['recall'])],
                ['API failures', (string) $failures],
            ],
        );

        $this->newLine();
        $this->comment('Next: if better, `php artisan media:tag --stale --limit=50` then review at /review.');
        $this->comment('Rejected re-proposed should stay near 0 — manual rejects must not come back.');

        return $failures > 0 && $comparisons === [] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Media>
     */
    private function resolveMedia()
    {
        if ($this->option('id')) {
            $media = Media::query()->with(['mediaTags.tag.category', 'folder'])->findOrFail((int) $this->option('id'));

            return collect([$media]);
        }

        if ($this->option('ids')) {
            $ids = collect(explode(',', (string) $this->option('ids')))
                ->map(fn (string $id): int => (int) trim($id))
                ->filter(fn (int $id): bool => $id > 0)
                ->values()
                ->all();

            return Media::query()
                ->with(['mediaTags.tag.category', 'folder'])
                ->whereIn('id', $ids)
                ->where('status', Media::STATUS_ACTIVE)
                ->where('mime_type', 'like', 'image/%')
                ->orderBy('id')
                ->get();
        }

        $limit = max(1, (int) $this->option('limit'));

        return $this->reviewedImageQuery()
            ->with(['mediaTags.tag.category', 'folder'])
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<Media>
     */
    private function reviewedImageQuery(): Builder
    {
        return Media::query()
            ->where('status', Media::STATUS_ACTIVE)
            ->where('mime_type', 'like', 'image/%')
            ->whereHas('mediaTags', function (Builder $q): void {
                $q->where(function (Builder $inner): void {
                    $inner->where('status', MediaTag::STATUS_CONFIRMED)
                        ->orWhere('source', MediaTag::SOURCE_MANUAL);
                });
            })
            ->orderBy('id');
    }

    /**
     * @param  array{
     *     matched: list<array{tag_id: int, category: string, value: string}>,
     *     missed: list<array{tag_id: int, category: string, value: string, source: string, status: string}>,
     *     extra: list<array{tag_id: int, category: string, value: string, confidence: float}>,
     *     rejected_hits: list<array{tag_id: int, category: string, value: string, confidence: float}>
     * }  $comparison
     */
    private function printDiff(array $comparison): void
    {
        $rows = [];

        foreach ($comparison['matched'] as $row) {
            $rows[] = ['matched', $row['category'], $row['value'], '—'];
        }
        foreach ($comparison['missed'] as $row) {
            $rows[] = ['missed', $row['category'], $row['value'], $row['source'].'/'.$row['status']];
        }
        foreach ($comparison['extra'] as $row) {
            $rows[] = ['extra', $row['category'], $row['value'], number_format($row['confidence'], 2)];
        }
        foreach ($comparison['rejected_hits'] as $row) {
            $rows[] = ['rejected_hit', $row['category'], $row['value'], number_format($row['confidence'], 2)];
        }

        if ($rows === []) {
            $this->line('  (no tag diffs)');

            return;
        }

        $this->table(['Diff', 'Category', 'Value', 'Note'], $rows);
    }

    private function formatRatio(?float $ratio): string
    {
        if ($ratio === null) {
            return '—';
        }

        return number_format($ratio * 100, 1).'%';
    }
}
