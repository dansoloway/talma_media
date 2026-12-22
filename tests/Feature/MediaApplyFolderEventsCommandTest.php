<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Models\TagCategory;
use Database\Seeders\TagTaxonomySeeder;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

function writeEventsCsv(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'events').'.csv';
    file_put_contents($path, "folder_id,folder_path,event\n".$contents);

    return $path;
}

it('applies event tags to every file in listed folders', function () {
    $folder = Folder::factory()->create(['path' => 'Drive/2024 TALMA Chanukah Party']);
    $photo = Media::factory()->create(['folder_id' => $folder->id]);
    $video = Media::factory()->create(['folder_id' => $folder->id, 'mime_type' => 'video/mp4']);
    $elsewhere = Media::factory()->create();

    $csv = writeEventsCsv("{$folder->id},Drive/2024 TALMA Chanukah Party,2024 TALMA Chanukah Party\n");

    $this->artisan('media:apply-folder-events', ['--file' => $csv])->assertSuccessful();

    $tagId = Tag::query()->where('value', 'chanukah_party_2024')->value('id');

    expect(MediaTag::query()->where('tag_id', $tagId)->pluck('media_id')->all())
        ->toEqualCanonicalizing([$photo->id, $video->id])
        ->and(MediaTag::query()->where('media_id', $elsewhere->id)->exists())->toBeFalse()
        ->and(MediaTag::query()->where('media_id', $photo->id)->first()?->source)->toBe(MediaTag::SOURCE_FOLDER);
});

it('does not write on dry run', function () {
    $folder = Folder::factory()->create();
    Media::factory()->create(['folder_id' => $folder->id]);

    $csv = writeEventsCsv("{$folder->id},{$folder->path},Purim\n");

    $this->artisan('media:apply-folder-events', ['--file' => $csv, '--dry-run' => true])->assertSuccessful();

    expect(MediaTag::query()->count())->toBe(0);
});

it('leaves rejected event tags alone', function () {
    $folder = Folder::factory()->create();
    $photo = Media::factory()->create(['folder_id' => $folder->id]);
    $tagId = Tag::query()->where('value', 'purim')->value('id');

    MediaTag::query()->create([
        'media_id' => $photo->id,
        'tag_id' => $tagId,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_REJECTED,
    ]);

    $csv = writeEventsCsv("{$folder->id},{$folder->path},Purim\n");

    $this->artisan('media:apply-folder-events', ['--file' => $csv])->assertSuccessful();

    expect(MediaTag::query()->where('media_id', $photo->id)->first()?->status)->toBe(MediaTag::STATUS_REJECTED);
});

it('replaces old Teacher of the Year tags with Teacher of the State', function () {
    $category = TagCategory::query()->where('key', 'event')->firstOrFail();
    $oldTag = Tag::query()->create([
        'category_id' => $category->id,
        'value' => 'teacher_of_the_year',
        'label_en' => 'Teacher of the Year',
        'label_he' => 'מורה השנה',
    ]);
    $folder = Folder::factory()->create();
    $photo = Media::factory()->create(['folder_id' => $folder->id]);
    MediaTag::query()->create([
        'media_id' => $photo->id,
        'tag_id' => $oldTag->id,
        'source' => MediaTag::SOURCE_FOLDER,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    $this->seed(TagTaxonomySeeder::class);
    $csv = writeEventsCsv("{$folder->id},{$folder->path},Teacher of the Year\n");
    $this->artisan('media:apply-folder-events', ['--file' => $csv])->assertSuccessful();

    $values = MediaTag::query()->with('tag')->where('media_id', $photo->id)->get()->pluck('tag.value');

    expect($values->all())->toBe(['teacher_of_the_state']);
});
