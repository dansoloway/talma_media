<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Services\Tagging\AiTagResponseValidator;
use App\Services\Tagging\MediaTagWriter;
use Database\Seeders\TagTaxonomySeeder;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('accepts taxonomy tags and rejects unknown values', function () {
    $validated = app(AiTagResponseValidator::class)->validate([
        'caption' => 'Fellows in a classroom.',
        'visible_text' => 'Welcome',
        'tags' => [
            ['category' => 'people', 'value' => 'fellows', 'confidence' => 0.9],
            ['category' => 'environment', 'value' => 'classroom', 'confidence' => 0.8],
            ['category' => 'activity', 'value' => 'not-a-real-tag', 'confidence' => 0.9],
            ['category' => 'location', 'value' => 'jerusalem', 'confidence' => 0.9],
        ],
        'new_tag_suggestions' => [
            ['category' => 'program', 'value' => 'Chanukah Party', 'reason' => 'banner text'],
        ],
    ]);

    expect($validated['caption'])->toBe('Fellows in a classroom.')
        ->and($validated['tags'])->toHaveCount(2)
        ->and(collect($validated['tags'])->pluck('value')->all())->toEqualCanonicalizing(['fellows', 'classroom'])
        ->and($validated['rejected'])->toHaveCount(2)
        ->and($validated['new_tag_suggestions'])->toHaveCount(1);
});

it('resolves synonyms to canonical tag values', function () {
    $validated = app(AiTagResponseValidator::class)->validate([
        'caption' => 'Teacher leading a lesson.',
        'tags' => [
            ['category' => 'people', 'value' => 'Teachers', 'confidence' => 0.75],
        ],
    ]);

    expect($validated['tags'])->toHaveCount(1)
        ->and($validated['tags'][0]['value'])->toBe('israeli_teachers');
});

it('never overwrites manual or rejected tags when writing AI results', function () {
    $media = Media::query()->create([
        'drive_file_id' => 'test-file',
        'name' => 'test.jpg',
        'mime_type' => 'image/jpeg',
        'status' => Media::STATUS_ACTIVE,
    ]);

    $peopleId = TagCategory::query()->where('key', 'people')->value('id');
    $environmentId = TagCategory::query()->where('key', 'environment')->value('id');

    $fellows = Tag::query()
        ->where('category_id', $peopleId)
        ->where('value', 'fellows')
        ->firstOrFail();

    $classroom = Tag::query()
        ->where('category_id', $environmentId)
        ->where('value', 'classroom')
        ->firstOrFail();

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $fellows->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $classroom->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.4,
        'status' => MediaTag::STATUS_REJECTED,
    ]);

    $validated = app(AiTagResponseValidator::class)->validate([
        'caption' => 'Updated caption',
        'tags' => [
            ['category' => 'people', 'value' => 'fellows', 'confidence' => 0.95],
            ['category' => 'environment', 'value' => 'classroom', 'confidence' => 0.95],
            ['category' => 'activity', 'value' => 'workshop', 'confidence' => 0.95],
        ],
    ]);

    app(MediaTagWriter::class)->writeAiResult(
        media: $media,
        validated: $validated,
        raw: ['tags' => []],
        promptVersion: 'v2',
        confidenceThreshold: 0.7,
    );

    $media->refresh();

    expect($media->caption)->toBe('Updated caption')
        ->and($media->mediaTags()->count())->toBe(3);

    $manual = $media->mediaTags()->where('tag_id', $fellows->id)->first();
    $rejected = $media->mediaTags()->where('tag_id', $classroom->id)->first();
    $workshop = $media->mediaTags()->whereHas('tag', fn ($q) => $q->where('value', 'workshop'))->first();

    expect($manual?->source)->toBe(MediaTag::SOURCE_MANUAL)
        ->and($rejected?->status)->toBe(MediaTag::STATUS_REJECTED)
        ->and($workshop?->source)->toBe(MediaTag::SOURCE_AI)
        ->and($workshop?->status)->toBe(MediaTag::STATUS_CONFIRMED);
});

it('prunes unprotected AI tags absent from the latest response', function () {
    $media = Media::query()->create([
        'drive_file_id' => 'prune-file',
        'name' => 'prune.jpg',
        'mime_type' => 'image/jpeg',
        'status' => Media::STATUS_ACTIVE,
    ]);

    $fellows = Tag::query()->where('value', 'fellows')->firstOrFail();
    $classroom = Tag::query()->where('value', 'classroom')->firstOrFail();
    $workshop = Tag::query()->where('value', 'workshop')->firstOrFail();
    $outdoors = Tag::query()->where('value', 'outdoors')->firstOrFail();

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $fellows->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $classroom->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.9,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $outdoors->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.6,
        'status' => MediaTag::STATUS_SUGGESTED,
    ]);

    $validated = app(AiTagResponseValidator::class)->validate([
        'caption' => 'Workshop indoors',
        'tags' => [
            ['category' => 'people', 'value' => 'fellows', 'confidence' => 0.5],
            ['category' => 'activity', 'value' => 'workshop', 'confidence' => 0.9],
        ],
    ]);

    app(MediaTagWriter::class)->writeAiResult(
        media: $media,
        validated: $validated,
        raw: ['tags' => []],
        promptVersion: 'v2',
        confidenceThreshold: 0.7,
    );

    $media->refresh();
    $values = $media->mediaTags()->with('tag')->get()->pluck('tag.value')->all();

    expect($values)->toEqualCanonicalizing(['fellows', 'workshop'])
        ->and($media->mediaTags()->where('tag_id', $fellows->id)->first()?->source)->toBe(MediaTag::SOURCE_MANUAL)
        ->and($media->mediaTags()->where('tag_id', $classroom->id)->exists())->toBeFalse()
        ->and($media->mediaTags()->where('tag_id', $outdoors->id)->exists())->toBeFalse()
        ->and($media->prompt_version)->toBe('v2');
});
