<?php

declare(strict_types=1);

use App\Jobs\TagMedia;
use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\User;
use Database\Seeders\TagTaxonomySeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
});

it('lets a PM confirm intake and queue AI tagging', function () {
    Queue::fake();

    $user = User::factory()->create();
    $folder = Folder::factory()->pendingIntake()->create([
        'name' => 'WhatsApp dump',
        'path' => 'Archive/WhatsApp dump',
        'year' => null,
        'program' => null,
        'place' => null,
    ]);

    $image = Media::factory()->create([
        'folder_id' => $folder->id,
        'mime_type' => 'image/jpeg',
        'caption' => null,
        'prompt_version' => null,
    ]);

    Media::factory()->create([
        'folder_id' => $folder->id,
        'mime_type' => 'video/mp4',
        'caption' => null,
        'prompt_version' => null,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.intake')
        ->call('selectFolder', $folder->id)
        ->set('year', '2026')
        ->set('program', 'Summer Program')
        ->set('place', 'Jerusalem')
        ->call('confirmIntake')
        ->assertHasNoErrors();

    $folder->refresh();

    expect($folder->intake_status)->toBe(Folder::INTAKE_APPROVED)
        ->and($folder->program)->toBe('Summer Program')
        ->and($folder->place)->toBe('Jerusalem')
        ->and($folder->year)->toBe(2026)
        ->and($folder->intake_approved_by)->toBe($user->id);

    Queue::assertPushed(TagMedia::class, fn (TagMedia $job): bool => $job->mediaId === $image->id);
    Queue::assertPushed(TagMedia::class, 1);

    expect(MediaTag::query()->where('media_id', $image->id)->where('source', MediaTag::SOURCE_FOLDER)->count())->toBeGreaterThan(0);
});

it('requires program and location before starting ingestion', function () {
    Queue::fake();

    $user = User::factory()->create();
    $folder = Folder::factory()->pendingIntake()->create([
        'program' => null,
        'place' => null,
    ]);

    Media::factory()->create([
        'folder_id' => $folder->id,
        'mime_type' => 'image/jpeg',
        'caption' => null,
        'prompt_version' => null,
    ]);

    Livewire::actingAs($user)
        ->test('pages::media.intake')
        ->call('selectFolder', $folder->id)
        ->set('program', '')
        ->set('place', '')
        ->call('confirmIntake')
        ->assertHasErrors(['program', 'place']);

    Queue::assertNothingPushed();
    expect($folder->fresh()->intake_status)->toBe(Folder::INTAKE_PENDING);
});
