<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use Database\Seeders\TagTaxonomySeeder;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('copies folder program and location onto its files as folder tags', function () {
    $folder = Folder::factory()->create([
        'path' => 'Drive/2024 Summer SF/2024 SF Ben Shemen - Scott Rick',
        'program' => 'Summer Program',
        'place' => 'Ben Shemen',
    ]);
    $photo = Media::factory()->create(['folder_id' => $folder->id, 'mime_type' => 'image/jpeg']);
    $elsewhere = Media::factory()->create([
        'folder_id' => Folder::factory()->create(['program' => null, 'place' => null])->id,
    ]);

    $this->artisan('media:apply-folder-tags')->assertSuccessful();

    $program = Tag::query()->where('value', 'summer_program')->value('id');
    $location = Tag::query()->where('value', 'ben_shemen')->value('id');

    expect(MediaTag::query()->where('media_id', $photo->id)->where('tag_id', $program)->where('source', MediaTag::SOURCE_FOLDER)->exists())->toBeTrue()
        ->and(MediaTag::query()->where('media_id', $photo->id)->where('tag_id', $location)->where('source', MediaTag::SOURCE_FOLDER)->exists())->toBeTrue()
        ->and(MediaTag::query()->where('media_id', $elsewhere->id)->exists())->toBeFalse()
        ->and($folder->fresh()->intake_status)->toBe($folder->intake_status);
});

it('does not write on dry run', function () {
    $folder = Folder::factory()->create(['program' => 'Summer Program', 'place' => 'Ben Shemen']);
    Media::factory()->create(['folder_id' => $folder->id]);

    $this->artisan('media:apply-folder-tags', ['--dry-run' => true])->assertSuccessful();

    expect(MediaTag::query()->count())->toBe(0);
});

it('does not overwrite manual or rejected tags', function () {
    $folder = Folder::factory()->create(['program' => 'Summer Program', 'place' => null]);
    $photo = Media::factory()->create(['folder_id' => $folder->id]);
    $program = Tag::query()->where('value', 'summer_program')->value('id');

    MediaTag::query()->create([
        'media_id' => $photo->id,
        'tag_id' => $program,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_REJECTED,
    ]);

    $this->artisan('media:apply-folder-tags')->assertSuccessful();

    expect(MediaTag::query()->where('media_id', $photo->id)->where('tag_id', $program)->value('status'))
        ->toBe(MediaTag::STATUS_REJECTED);
});

it('tags Bnai Ayish files with both the program and the location', function () {
    $folder = Folder::factory()->create(['program' => 'Bnai Ayish', 'place' => 'Bnai Ayish']);
    $photo = Media::factory()->create(['folder_id' => $folder->id]);

    $this->artisan('media:apply-folder-tags')->assertSuccessful();

    $categories = MediaTag::query()->with('tag.category')->where('media_id', $photo->id)->get()
        ->map(fn (MediaTag $mediaTag): string => $mediaTag->tag->category->key.':'.$mediaTag->tag->value);

    expect($categories->all())->toEqualCanonicalizing(['program:bnai_ayish', 'location:bnai_ayish']);
});

it('tags files with the folder category and the event named in the folder', function (string $event, int $year, array $expected) {
    $folder = Folder::factory()->create([
        'program' => null, 'place' => null, 'category' => 'Staff', 'event' => $event, 'year' => $year,
    ]);
    $photo = Media::factory()->create(['folder_id' => $folder->id]);

    $this->artisan('media:apply-folder-tags')->assertSuccessful();

    $tags = MediaTag::query()->with('tag')->where('media_id', $photo->id)->get()->map(fn (MediaTag $mediaTag): string => $mediaTag->tag->value);

    expect($tags->all())->toEqualCanonicalizing(['staff', ...$expected]);
})->with([
    'known event' => ['February Purim Event', 2026, ['purim']],
    'unknown event' => ['Picnic', 2026, []],
    'event tag for that year' => ['TALMA Chanukah Party', 2024, ['chanukah_party_2024']],
    'event tag for another year' => ['TALMA Chanukah Party', 2025, []],
]);
