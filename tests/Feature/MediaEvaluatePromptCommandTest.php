<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Services\Tagging\TaggingPreview;
use Database\Seeders\TagTaxonomySeeder;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('evaluates the current prompt against reviewed photos without writing', function () {
    $media = Media::factory()->create([
        'prompt_version' => 'v1',
        'caption' => 'Before caption',
    ]);

    $fellows = Tag::query()->where('value', 'fellows')->firstOrFail();
    $workshop = Tag::query()->where('value', 'workshop')->firstOrFail();

    MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $fellows->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => null,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    $this->mock(TaggingPreview::class, function ($mock) use ($media, $workshop): void {
        $mock->shouldReceive('preview')
            ->once()
            ->andReturn([
                'media' => $media,
                'structured' => [],
                'validated' => [
                    'caption' => 'Proposed caption',
                    'visible_text' => null,
                    'tags' => [
                        [
                            'category' => 'people',
                            'value' => 'fellows',
                            'confidence' => 0.9,
                            'tag_id' => Tag::query()->where('value', 'fellows')->value('id'),
                        ],
                        [
                            'category' => 'activity',
                            'value' => 'workshop',
                            'confidence' => 0.8,
                            'tag_id' => $workshop->id,
                        ],
                    ],
                    'new_tag_suggestions' => [],
                    'rejected' => [],
                ],
                'model' => 'test-model',
                'prompt_version' => 'v2',
                'input_tokens' => 10,
                'output_tokens' => 5,
            ]);
    });

    $this->artisan('media:evaluate-prompt', [
        '--limit' => 10,
        '--verbose-diff' => true,
    ])->assertSuccessful();

    $media->refresh();

    expect($media->caption)->toBe('Before caption')
        ->and($media->prompt_version)->toBe('v1')
        ->and($media->mediaTags()->count())->toBe(1);
});

it('evaluates a specific media id even without gold tags', function () {
    $media = Media::factory()->create([
        'caption' => 'Untouched',
    ]);

    $this->mock(TaggingPreview::class, function ($mock) use ($media): void {
        $mock->shouldReceive('preview')
            ->once()
            ->andReturn([
                'media' => $media,
                'structured' => [],
                'validated' => [
                    'caption' => 'Proposed',
                    'visible_text' => null,
                    'tags' => [],
                    'new_tag_suggestions' => [],
                    'rejected' => [],
                ],
                'model' => 'test-model',
                'prompt_version' => 'v2',
                'input_tokens' => 1,
                'output_tokens' => 1,
            ]);
    });

    $this->artisan('media:evaluate-prompt', [
        '--id' => $media->id,
    ])->assertSuccessful();

    expect($media->fresh()->caption)->toBe('Untouched');
});
