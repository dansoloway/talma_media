<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Services\Tagging\TaggingEvaluator;
use Database\Seeders\TagTaxonomySeeder;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('scores proposed tags against confirmed gold and rejected negatives', function () {
    $media = Media::factory()->create();

    $fellows = Tag::query()->where('value', 'fellows')->firstOrFail();
    $workshop = Tag::query()->where('value', 'workshop')->firstOrFail();
    $outdoors = Tag::query()->where('value', 'outdoors')->firstOrFail();
    $teachers = Tag::query()->where('value', 'israeli_teachers')->firstOrFail();

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $fellows->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => null,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);
    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $workshop->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.9,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);
    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $teachers->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.4,
        'status' => MediaTag::STATUS_REJECTED,
    ]);

    $comparison = app(TaggingEvaluator::class)->compare($media->fresh(['mediaTags.tag.category']), [
        [
            'category' => 'people',
            'value' => 'fellows',
            'confidence' => 0.8,
            'tag_id' => $fellows->id,
        ],
        [
            'category' => 'environment',
            'value' => 'outdoors',
            'confidence' => 0.7,
            'tag_id' => $outdoors->id,
        ],
        [
            'category' => 'people',
            'value' => 'israeli_teachers',
            'confidence' => 0.6,
            'tag_id' => $teachers->id,
        ],
    ]);

    expect($comparison['gold_count'])->toBe(2)
        ->and($comparison['proposed_count'])->toBe(3)
        ->and($comparison['matched'])->toHaveCount(1)
        ->and($comparison['matched'][0]['value'])->toBe('fellows')
        ->and($comparison['missed'])->toHaveCount(1)
        ->and($comparison['missed'][0]['value'])->toBe('workshop')
        ->and($comparison['extra'])->toHaveCount(1)
        ->and($comparison['extra'][0]['value'])->toBe('outdoors')
        ->and($comparison['rejected_hits'])->toHaveCount(1)
        ->and($comparison['rejected_hits'][0]['value'])->toBe('israeli_teachers')
        ->and($comparison['precision'])->toBe(1 / 3)
        ->and($comparison['recall'])->toBe(0.5);
});

it('aggregates comparison rows', function () {
    $summary = app(TaggingEvaluator::class)->aggregate([
        [
            'media_id' => 1,
            'gold_count' => 2,
            'proposed_count' => 2,
            'matched' => [['tag_id' => 1, 'category' => 'people', 'value' => 'fellows']],
            'missed' => [['tag_id' => 2, 'category' => 'activity', 'value' => 'workshop', 'source' => 'ai', 'status' => 'confirmed']],
            'extra' => [['tag_id' => 3, 'category' => 'environment', 'value' => 'outdoors', 'confidence' => 0.8]],
            'rejected_hits' => [],
            'precision' => 0.5,
            'recall' => 0.5,
        ],
        [
            'media_id' => 2,
            'gold_count' => 0,
            'proposed_count' => 1,
            'matched' => [],
            'missed' => [],
            'extra' => [['tag_id' => 4, 'category' => 'activity', 'value' => 'teaching', 'confidence' => 0.9]],
            'rejected_hits' => [['tag_id' => 5, 'category' => 'people', 'value' => 'israeli_teachers', 'confidence' => 0.4]],
            'precision' => 0.0,
            'recall' => null,
        ],
    ]);

    expect($summary['photos'])->toBe(2)
        ->and($summary['photos_with_gold'])->toBe(1)
        ->and($summary['matched'])->toBe(1)
        ->and($summary['missed'])->toBe(1)
        ->and($summary['extra'])->toBe(2)
        ->and($summary['rejected_hits'])->toBe(1)
        ->and($summary['precision'])->toBe(1 / 3)
        ->and($summary['recall'])->toBe(0.5);
});
