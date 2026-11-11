<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Models\Media;
use App\Models\MediaTag;
use Illuminate\Support\Collection;

final class TaggingEvaluator
{
    /**
     * Compare proposed AI tags to staff ground truth on a photo.
     *
     * Positives: confirmed tags, or any manual tag.
     * Negatives: rejected tags (AI should not re-propose them).
     *
     * @param  list<array{category: string, value: string, confidence: float, tag_id: int}>  $proposedTags
     * @return array{
     *     media_id: int,
     *     gold_count: int,
     *     proposed_count: int,
     *     matched: list<array{tag_id: int, category: string, value: string}>,
     *     missed: list<array{tag_id: int, category: string, value: string, source: string, status: string}>,
     *     extra: list<array{tag_id: int, category: string, value: string, confidence: float}>,
     *     rejected_hits: list<array{tag_id: int, category: string, value: string, confidence: float}>,
     *     precision: float|null,
     *     recall: float|null
     * }
     */
    public function compare(Media $media, array $proposedTags): array
    {
        $media->loadMissing('mediaTags.tag.category');

        $gold = $this->goldPositives($media->mediaTags);
        $rejected = $this->goldNegatives($media->mediaTags);

        $proposedById = collect($proposedTags)
            ->keyBy(fn (array $tag): int => (int) $tag['tag_id']);

        $matched = [];
        $missed = [];

        foreach ($gold as $tagId => $mediaTag) {
            $row = $this->labelFromMediaTag($mediaTag);

            if ($proposedById->has($tagId)) {
                $matched[] = $row;
            } else {
                $missed[] = [
                    ...$row,
                    'source' => $mediaTag->source,
                    'status' => $mediaTag->status,
                ];
            }
        }

        $extra = [];
        $rejectedHits = [];

        foreach ($proposedById as $tagId => $proposed) {
            if ($gold->has($tagId)) {
                continue;
            }

            $row = [
                'tag_id' => (int) $tagId,
                'category' => (string) $proposed['category'],
                'value' => (string) $proposed['value'],
                'confidence' => (float) $proposed['confidence'],
            ];

            if ($rejected->has($tagId)) {
                $rejectedHits[] = $row;
            } else {
                $extra[] = $row;
            }
        }

        $matchedCount = count($matched);
        $proposedCount = $proposedById->count();
        $goldCount = $gold->count();

        return [
            'media_id' => $media->id,
            'gold_count' => $goldCount,
            'proposed_count' => $proposedCount,
            'matched' => $matched,
            'missed' => $missed,
            'extra' => $extra,
            'rejected_hits' => $rejectedHits,
            'precision' => $proposedCount > 0 ? $matchedCount / $proposedCount : null,
            'recall' => $goldCount > 0 ? $matchedCount / $goldCount : null,
        ];
    }

    /**
     * @param  list<array{
     *     media_id: int,
     *     gold_count: int,
     *     proposed_count: int,
     *     matched: list<array{tag_id: int, category: string, value: string}>,
     *     missed: list<array{tag_id: int, category: string, value: string, source: string, status: string}>,
     *     extra: list<array{tag_id: int, category: string, value: string, confidence: float}>,
     *     rejected_hits: list<array{tag_id: int, category: string, value: string, confidence: float}>,
     *     precision: float|null,
     *     recall: float|null
     * }>  $comparisons
     * @return array{
     *     photos: int,
     *     photos_with_gold: int,
     *     gold_tags: int,
     *     proposed_tags: int,
     *     matched: int,
     *     missed: int,
     *     extra: int,
     *     rejected_hits: int,
     *     precision: float|null,
     *     recall: float|null
     * }
     */
    public function aggregate(array $comparisons): array
    {
        $photosWithGold = 0;
        $goldTags = 0;
        $proposedTags = 0;
        $matched = 0;
        $missed = 0;
        $extra = 0;
        $rejectedHits = 0;

        foreach ($comparisons as $comparison) {
            if ($comparison['gold_count'] > 0) {
                $photosWithGold++;
            }

            $goldTags += $comparison['gold_count'];
            $proposedTags += $comparison['proposed_count'];
            $matched += count($comparison['matched']);
            $missed += count($comparison['missed']);
            $extra += count($comparison['extra']);
            $rejectedHits += count($comparison['rejected_hits']);
        }

        return [
            'photos' => count($comparisons),
            'photos_with_gold' => $photosWithGold,
            'gold_tags' => $goldTags,
            'proposed_tags' => $proposedTags,
            'matched' => $matched,
            'missed' => $missed,
            'extra' => $extra,
            'rejected_hits' => $rejectedHits,
            'precision' => $proposedTags > 0 ? $matched / $proposedTags : null,
            'recall' => $goldTags > 0 ? $matched / $goldTags : null,
        ];
    }

    /**
     * @param  Collection<int, MediaTag>  $mediaTags
     * @return Collection<int, MediaTag>
     */
    private function goldPositives(Collection $mediaTags): Collection
    {
        return $mediaTags
            ->filter(fn (MediaTag $mediaTag): bool => $mediaTag->status === MediaTag::STATUS_CONFIRMED
                || $mediaTag->source === MediaTag::SOURCE_MANUAL)
            ->keyBy(fn (MediaTag $mediaTag): int => $mediaTag->tag_id);
    }

    /**
     * @param  Collection<int, MediaTag>  $mediaTags
     * @return Collection<int, MediaTag>
     */
    private function goldNegatives(Collection $mediaTags): Collection
    {
        return $mediaTags
            ->filter(fn (MediaTag $mediaTag): bool => $mediaTag->status === MediaTag::STATUS_REJECTED)
            ->keyBy(fn (MediaTag $mediaTag): int => $mediaTag->tag_id);
    }

    /**
     * @return array{tag_id: int, category: string, value: string}
     */
    private function labelFromMediaTag(MediaTag $mediaTag): array
    {
        return [
            'tag_id' => $mediaTag->tag_id,
            'category' => $mediaTag->tag->category->key,
            'value' => $mediaTag->tag->value,
        ];
    }
}
