<?php

declare(strict_types=1);

use App\Jobs\TagMedia;
use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Services\Media\MediaFilterQuery;
use App\Services\Tagging\Taxonomy;
use Database\Seeders\TagTaxonomySeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('redirects guests from the gallery to login', function () {
    $this->get(route('gallery'))->assertRedirect(route('login'));
});

it('shows media in the gallery for authenticated staff', function () {
    $user = User::factory()->create();
    $media = Media::factory()->create(['name' => 'chanukah-party.jpg', 'caption' => 'Kids lighting candles']);

    $this->actingAs($user)
        ->get(route('gallery'))
        ->assertOk()
        ->assertSee('chanukah-party.jpg');

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('search', 'candles')
        ->assertSee('chanukah-party.jpg');
});

it('lets staff confirm and reject tags from the gallery', function () {
    $user = User::factory()->create();
    $media = Media::factory()->create();
    $tag = Tag::query()->where('value', 'fellows')->firstOrFail();

    $mediaTag = MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => $tag->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.55,
        'status' => MediaTag::STATUS_SUGGESTED,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->call('confirmTag', $mediaTag->id)
        ->assertSet('showDetail', true);

    expect($mediaTag->fresh()->status)->toBe(MediaTag::STATUS_CONFIRMED)
        ->and($mediaTag->fresh()->source)->toBe(MediaTag::SOURCE_MANUAL)
        ->and($mediaTag->fresh()->by_user)->toBe($user->id);
});

it('serves thumbnails only to authenticated users', function () {
    $media = Media::factory()->create(['thumb_path' => 'example.jpg']);
    $disk = Storage::fake('thumbnails');
    config(['media.thumbnails.disk' => 'thumbnails']);
    $disk->put('example.jpg', 'fake-image-bytes');

    $this->get(route('media.thumbnail', $media))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('media.thumbnail', $media))
        ->assertOk();
});

it('queues a re-tag job from the gallery detail', function () {
    Queue::fake();
    $user = User::factory()->create();
    $media = Media::factory()->create(['mime_type' => 'image/jpeg']);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->call('retagSelected')
        ->assertSet('retagQueued', true);

    Queue::assertPushed(TagMedia::class, fn (TagMedia $job): bool => $job->mediaId === $media->id);
});

it('filters outdated and untagged AI photos', function () {
    config(['media.ai.prompt_version' => 'v2']);

    $stale = Media::factory()->create([
        'name' => 'stale.jpg',
        'prompt_version' => 'v1',
        'mime_type' => 'image/jpeg',
    ]);
    $current = Media::factory()->create([
        'name' => 'current.jpg',
        'prompt_version' => 'v2',
        'mime_type' => 'image/jpeg',
    ]);
    $untagged = Media::factory()->create([
        'name' => 'untagged.jpg',
        'prompt_version' => null,
        'mime_type' => 'image/jpeg',
    ]);

    $ids = app(MediaFilterQuery::class)
        ->build(['tag_status' => 'stale'])
        ->pluck('id')
        ->all();

    expect($ids)->toContain($stale->id, $untagged->id)
        ->and($ids)->not->toContain($current->id);

    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('tagStatus', 'stale')
        ->assertSee('stale.jpg')
        ->assertSee('untagged.jpg')
        ->assertDontSee('current.jpg');
});

it('filters by program via media_tags regardless of folder program', function () {
    $user = User::factory()->create();
    $untaggedFolder = Folder::factory()->create(['program' => null]);
    $summerFolder = Folder::factory()->create(['program' => 'Summer Program']);

    $taggedPhoto = Media::factory()->create([
        'name' => 'tagged-summer.jpg',
        'folder_id' => $untaggedFolder->id,
    ]);
    $folderOnlyPhoto = Media::factory()->create([
        'name' => 'folder-only.jpg',
        'folder_id' => $summerFolder->id,
    ]);

    $summerTag = Tag::query()->where('value', 'summer_program')->firstOrFail();
    MediaTag::query()->create([
        'media_id' => $taggedPhoto->id,
        'tag_id' => $summerTag->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('program', 'summer_program')
        ->assertSee('tagged-summer.jpg')
        ->assertDontSee('folder-only.jpg');
});

it('filters by event tag', function () {
    $user = User::factory()->create();
    $eventPhoto = Media::factory()->create(['name' => 'chanukah-candles.jpg']);
    $otherPhoto = Media::factory()->create(['name' => 'regular-class.jpg']);

    $eventTag = Tag::query()->where('value', 'chanukah_party_2024')->firstOrFail();
    MediaTag::query()->create([
        'media_id' => $eventPhoto->id,
        'tag_id' => $eventTag->id,
        'source' => MediaTag::SOURCE_MANUAL,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('eventTag', 'chanukah_party_2024')
        ->assertSee('chanukah-candles.jpg')
        ->assertDontSee('regular-class.jpg');
});

it('supports folderId deep-link filtering and clearing', function () {
    $user = User::factory()->create();
    $folderA = Folder::factory()->create(['name' => 'Folder A', 'path' => 'Archive/Folder A']);
    $folderB = Folder::factory()->create(['name' => 'Folder B', 'path' => 'Archive/Folder B']);

    Media::factory()->create(['name' => 'in-a.jpg', 'folder_id' => $folderA->id]);
    Media::factory()->create(['name' => 'in-b.jpg', 'folder_id' => $folderB->id]);

    Livewire::actingAs($user)
        ->withQueryParams(['folderId' => (string) $folderA->id])
        ->test('pages::media.gallery')
        ->assertSee('in-a.jpg')
        ->assertSee('Archive/Folder A')
        ->assertDontSee('in-b.jpg')
        ->call('clearFolderFilter')
        ->assertSet('folderId', '')
        ->assertSee('in-b.jpg');
});

it('defaults to photos only and lets staff toggle videos or all media', function () {
    $user = User::factory()->create();
    Media::factory()->create(['name' => 'photo.jpg', 'mime_type' => 'image/jpeg']);
    Media::factory()->create(['name' => 'clip.mp4', 'mime_type' => 'video/mp4']);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->assertSet('mediaType', 'image')
        ->assertSee('photo.jpg')
        ->assertDontSee('clip.mp4')
        ->set('mediaType', 'video')
        ->assertSee('clip.mp4')
        ->assertDontSee('photo.jpg')
        ->set('mediaType', '')
        ->assertSee('photo.jpg')
        ->assertSee('clip.mp4');
});

it('plays browser-supported videos in the gallery detail panel', function () {
    $user = User::factory()->create();
    $media = Media::factory()->create([
        'name' => 'clip.mp4',
        'mime_type' => 'video/mp4',
        'thumb_path' => 'clip.jpg',
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('mediaType', 'video')
        ->call('openMedia', $media->id)
        ->assertSeeHtml('<video')
        ->assertSee(route('media.stream', $media), false)
        ->assertSee(route('media.thumbnail', $media), false);
});

it('does not embed a player for video formats the browser cannot play', function () {
    $user = User::factory()->create();
    $media = Media::factory()->create([
        'name' => 'clip.avi',
        'mime_type' => 'video/x-msvideo',
        'thumb_path' => 'clip.jpg',
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->set('mediaType', 'video')
        ->call('openMedia', $media->id)
        ->assertDontSeeHtml('<video')
        ->assertSee('This format cannot play in the browser. Download it or open it in Drive.');
});

it('hides filter tags that have no matching media', function () {
    $user = User::factory()->create();
    $photo = Media::factory()->create(['name' => 'alumni-photo.jpg', 'mime_type' => 'image/jpeg']);
    $alumniTag = Tag::query()->where('value', 'alumni')->firstOrFail();

    MediaTag::query()->create([
        'media_id' => $photo->id,
        'tag_id' => $alumniTag->id,
        'source' => MediaTag::SOURCE_FOLDER,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.gallery')
        ->assertSee('Alumni Program (1)')
        ->assertDontSee('Ambassadors');
});

/**
 * @param  list<array{string, string}>  $tags  Category key and tag value pairs
 * @param  array<string, mixed>  $attributes
 */
function galleryMedia(array $tags, array $attributes = []): Media
{
    $media = Media::factory()->create(['mime_type' => 'image/jpeg', ...$attributes]);

    foreach ($tags as [$category, $value]) {
        MediaTag::query()->create([
            'media_id' => $media->id,
            'tag_id' => Tag::query()->where('value', $value)
                ->whereHas('category', fn ($query) => $query->where('key', $category))
                ->firstOrFail()->id,
            'source' => MediaTag::SOURCE_FOLDER,
            'confidence' => 1.0,
            'status' => MediaTag::STATUS_CONFIRMED,
        ]);
    }

    return $media;
}

it('narrows each filter by the others but keeps its own alternatives', function () {
    galleryMedia([['program', 'summer_program'], ['location', 'eilat']]);
    galleryMedia([['program', 'summer_program'], ['location', 'haifa']]);
    galleryMedia([['program', 'fy_program'], ['location', 'eilat']]);
    galleryMedia([['program', 'bnai_ayish'], ['location', 'bnai_ayish']]);

    $options = app(MediaFilterQuery::class)
        ->tagOptions(['program' => 'summer_program'])
        ->map(fn ($tags) => $tags->pluck('media_count', 'value')->all());

    expect($options['location'])->toEqual(['eilat' => 1, 'haifa' => 1])
        ->and($options['program'])->toEqual(['fy_program' => 1, 'summer_program' => 2, 'bnai_ayish' => 1])
        ->and($options)->not->toHaveKey('event');
});

it('never offers a filter option that leads to zero results', function () {
    $folder = Folder::factory()->create();
    galleryMedia([['program', 'summer_program'], ['location', 'eilat'], ['people', 'fellows']], ['folder_id' => $folder->id]);
    galleryMedia([['program', 'fy_program'], ['location', 'eilat'], ['event', 'purim']]);
    galleryMedia([['program', 'fy_program'], ['location', 'haifa']], ['mime_type' => 'video/mp4']);
    galleryMedia([]);

    $query = app(MediaFilterQuery::class);
    $keys = ['program' => 'program', 'location' => 'location_tag', 'event' => 'event_tag', 'people' => 'people_tag'];

    foreach ([[], ['program' => 'fy_program'], ['location_tag' => 'eilat'], ['media_type' => 'video'], ['tag_status' => 'checked', 'location_tag' => 'eilat', 'program' => 'fy_program'], ['tag_status' => 'untagged']] as $filters) {
        foreach ($query->tagOptions($filters) as $category => $tags) {
            foreach ($tags as $tag) {
                expect($query->build([...$filters, $keys[$category] => $tag->value])->count())
                    ->toBe($tag->media_count)->toBeGreaterThan(0);
            }
        }
        foreach ($query->folderCounts($filters) as $folderId => $count) {
            expect($query->build([...$filters, 'folder_id' => $folderId])->count())->toBe($count)->toBeGreaterThan(0);
        }
    }
});

it('updates the gallery dropdowns and media type buttons as filters change', function () {
    $folder = Folder::factory()->create(['path' => 'Archive/Summer only']);
    galleryMedia([['program', 'summer_program'], ['location', 'haifa']], ['folder_id' => $folder->id]);
    galleryMedia([['program', 'fy_program'], ['location', 'eilat']]);
    galleryMedia([['program', 'summer_program'], ['location', 'sderot']], ['mime_type' => 'video/mp4']);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->assertSee(['Haifa (1)', 'Eilat (1)', 'Archive/Summer only (1)'])
        ->assertDontSee('Sderot (')
        ->set('program', 'fy_program')
        ->assertSee(['Eilat (1)', 'Summer Program (1)', 'Nothing here with the current filters'])
        ->assertDontSee(['Haifa (', 'Archive/Summer only'])
        ->call('clearFilters')
        ->assertSee('Haifa (1)');
});

it('keeps a selected filter visible when a search leaves it with no results', function () {
    galleryMedia([['location', 'eilat']], ['name' => 'beach.jpg']);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->set('locationTag', 'eilat')
        ->set('search', 'no such file')
        ->assertSee(['Eilat (0)', 'No media matched', 'Clear filters']);
});

it('groups AI-filled filters separately and shows how many photos AI has tagged', function () {
    galleryMedia([['program', 'summer_program'], ['people', 'fellows']], ['prompt_version' => 'v2']);
    galleryMedia([['program', 'fy_program']], ['prompt_version' => null]);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->assertSeeInOrder(['Summer Program (1)', 'AI tags', 'AI has tagged 1 of 2 photos', 'Fellows (1)'])
        ->set('program', 'fy_program')
        ->assertDontSee('AI tags')
        ->set('peopleTag', 'fellows')
        ->assertSeeInOrder(['AI tags', 'Fellows (0)']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function galleryAiTag(Media $media, string $category, string $value, array $attributes = []): MediaTag
{
    return MediaTag::query()->create([
        'media_id' => $media->id,
        'tag_id' => Tag::query()->where('value', $value)
            ->whereHas('category', fn ($query) => $query->where('key', $category))
            ->firstOrFail()->id,
        'source' => MediaTag::SOURCE_AI,
        'confidence' => 0.9,
        'status' => MediaTag::STATUS_CONFIRMED,
        ...$attributes,
    ]);
}

it('does not count an unchecked AI guess as checked by staff', function () {
    $staff = ['source' => MediaTag::SOURCE_MANUAL];
    $guess = galleryMedia([['program', 'summer_program']]);
    galleryAiTag($guess, 'people', 'fellows');
    $unsure = galleryMedia([['program', 'summer_program']]);
    galleryAiTag($unsure, 'people', 'fellows', ['confidence' => 0.4, 'status' => MediaTag::STATUS_SUGGESTED]);
    $checked = galleryMedia([['program', 'summer_program']]);
    galleryAiTag($checked, 'people', 'fellows', $staff);
    galleryAiTag($checked, 'environment', 'classroom');
    $staffCategory = galleryMedia([]);
    galleryAiTag($staffCategory, 'program', 'fy_program', $staff);

    $query = app(MediaFilterQuery::class);
    $ids = fn (array $filters): array => $query->build($filters)->pluck('id')->sort()->values()->all();

    expect($ids(['tag_status' => 'ai_guess']))->toBe([$guess->id, $checked->id])
        ->and($ids(['tag_status' => 'ai_unsure']))->toBe([$unsure->id])
        ->and($ids(['tag_status' => 'checked']))->toBe([$checked->id])
        ->and($ids(['tag_status' => 'ai_guess', 'people_tag' => 'fellows']))->toBe([$guess->id])
        ->and($ids(['tag_status' => 'checked', 'program' => 'summer_program']))->toBe([$checked->id]);

    $options = $query->tagOptions(['tag_status' => 'checked']);
    expect($options['people']->pluck('media_count', 'value')->all())->toBe(['fellows' => 1])
        ->and($options['program']->pluck('media_count', 'value')->all())->toBe(['summer_program' => 1])
        ->and($options)->not->toHaveKey('environment');
});

it('separates categories from AI tags in the photo details and lets staff check a guess', function () {
    $media = galleryMedia([['program', 'summer_program']]);
    $guess = galleryAiTag($media, 'people', 'fellows');

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->assertSeeHtmlInOrder(['People:', 'Fellows', 'AI guess', '90% sure', 'Add tag', 'Folder details', 'Program / Project:', 'Summer Program', 'From Drive folder'])
        ->call('confirmTag', $guess->id)
        ->assertSeeInOrder(['People:', 'Fellows', 'Checked by staff'])
        ->assertDontSee('90% sure');
});

it('groups the bulk tag list and ignores tag statuses from old links', function () {
    $media = galleryMedia([]);

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['tagStatus' => 'confirmed'])
        ->test('pages::media.gallery')
        ->assertSet('tagStatus', '')
        ->call('toggleSelect', $media->id)
        ->assertSeeHtmlInOrder(['<optgroup label="AI tags">', 'People: Alumni', '<optgroup label="Folder tags">', 'Program / Project: Alumni Program']);
});

it('shows both kinds of tag field on the admin page', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::admin.taxonomy')
        ->assertSeeInOrder(['AI tags (guessed from the image)', 'People', 'Folder tags (from Drive folders)', 'Alumni Program']);
});

it('creates a new tag value from the photo and keeps it after re-seeding', function () {
    $media = galleryMedia([]);
    $environment = TagCategory::query()->where('key', 'environment')->firstOrFail();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->call('startNewTag')
        ->call('createTagForSelectedMedia')
        ->assertHasErrors(['newTagCategoryId', 'newTagLabelEn', 'newTagLabelHe'])
        ->set('newTagCategoryId', (string) $environment->id)
        ->set('newTagLabelEn', 'Zoom')
        ->set('newTagLabelHe', 'זום')
        ->call('createTagForSelectedMedia')
        ->assertHasNoErrors()
        ->assertSet('showNewTag', false)
        ->assertSee('Environment: Zoom');

    $this->seed(TagTaxonomySeeder::class);

    $mediaTag = MediaTag::query()->with('tag')->where('media_id', $media->id)->sole();

    expect($mediaTag->tag->value)->toBe('zoom')
        ->and($mediaTag->tag->label_he)->toBe('זום')
        ->and($mediaTag->source)->toBe(MediaTag::SOURCE_MANUAL)
        ->and($mediaTag->status)->toBe(MediaTag::STATUS_CONFIRMED)
        ->and(app(Taxonomy::class)->aiAllowedValues()['environment'])->toContain('zoom');
});

it('reuses an existing tag value instead of creating a duplicate', function () {
    $media = galleryMedia([]);
    $environment = TagCategory::query()->where('key', 'environment')->firstOrFail();
    $before = Tag::query()->count();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->call('startNewTag')
        ->set('newTagCategoryId', (string) $environment->id)
        ->set('newTagLabelEn', 'classroom')
        ->set('newTagLabelHe', 'אחר')
        ->call('createTagForSelectedMedia')
        ->assertHasNoErrors();

    $mediaTag = MediaTag::query()->with('tag')->where('media_id', $media->id)->sole();

    expect(Tag::query()->count())->toBe($before)
        ->and($mediaTag->tag->value)->toBe('classroom')
        ->and($mediaTag->tag->label_he)->toBe('כיתה');
});

it('shows only as much of the date as is known and where it came from', function (string $source, string $label, string $origin) {
    $media = galleryMedia([], ['taken_at' => '2023-01-01', 'taken_at_source' => $source]);

    expect($media->takenAtLabel())->toBe($label);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->call('openMedia', $media->id)
        ->assertSeeInOrder([$label, $origin]);
})->with([
    'camera' => [Media::TAKEN_AT_CAMERA, 'Jan 1, 2023', '12:00 AM'],
    'filename' => [Media::TAKEN_AT_FILENAME, 'Jan 1, 2023', 'date from the filename'],
    'folder year' => [Media::TAKEN_AT_FOLDER, '2023', 'year from the Drive folder, exact date unknown'],
    'upload' => [Media::TAKEN_AT_UPLOAD, 'Added Jan 1, 2023', 'date added to Drive, date taken unknown'],
]);

it('includes year-only photos when the date range overlaps their year', function () {
    $yearOnly = galleryMedia([], ['taken_at' => '2023-01-01', 'taken_at_source' => Media::TAKEN_AT_FOLDER]);
    $january = galleryMedia([], ['taken_at' => '2023-01-01', 'taken_at_source' => Media::TAKEN_AT_CAMERA]);
    $july = galleryMedia([], ['taken_at' => '2023-07-10 15:00', 'taken_at_source' => Media::TAKEN_AT_CAMERA]);

    $ids = fn (?string $from, ?string $to): array => app(MediaFilterQuery::class)
        ->build(['date_from' => $from, 'date_to' => $to])->pluck('id')->sort()->values()->all();

    expect($ids('2023-07-01', '2023-07-31'))->toBe([$yearOnly->id, $july->id])
        ->and($ids('2023-01-01', '2023-01-31'))->toBe([$yearOnly->id, $january->id])
        ->and($ids('2024-01-01', null))->toBe([])
        ->and($ids(null, '2022-12-31'))->toBe([]);
});

it('filters by folder category', function () {
    $this->seed(TagTaxonomySeeder::class);
    $staff = Media::factory()->create(['name' => 'staff-day.jpg', 'mime_type' => 'image/jpeg']);
    Media::factory()->create(['name' => 'other.jpg', 'mime_type' => 'image/jpeg']);
    MediaTag::query()->create([
        'media_id' => $staff->id,
        'tag_id' => Tag::query()->where('value', 'staff')->whereRelation('category', 'key', 'category')->value('id'),
        'source' => MediaTag::SOURCE_FOLDER,
        'confidence' => 1.0,
        'status' => MediaTag::STATUS_CONFIRMED,
    ]);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::media.gallery')
        ->assertSee('Category')
        ->assertSee('Staff (1)')
        ->set('categoryTag', 'staff')
        ->assertSee('staff-day.jpg')
        ->assertDontSee('other.jpg');
});
