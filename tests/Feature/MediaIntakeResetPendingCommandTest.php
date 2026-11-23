<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Media;

it('resets approved folders that still have untagged images', function () {
    $pendingAlready = Folder::factory()->pendingIntake()->create(['path' => 'Already pending']);
    $approvedTagged = Folder::factory()->create(['path' => 'Fully tagged']);
    $approvedUntagged = Folder::factory()->create(['path' => 'Needs intake']);

    Media::factory()->create([
        'folder_id' => $approvedTagged->id,
        'mime_type' => 'image/jpeg',
        'caption' => 'Done',
        'prompt_version' => 'v2',
    ]);

    Media::factory()->create([
        'folder_id' => $approvedUntagged->id,
        'mime_type' => 'image/jpeg',
        'caption' => null,
        'prompt_version' => null,
    ]);

    $this->artisan('media:intake-reset-pending')
        ->assertSuccessful();

    expect($pendingAlready->fresh()->intake_status)->toBe(Folder::INTAKE_PENDING)
        ->and($approvedTagged->fresh()->intake_status)->toBe(Folder::INTAKE_APPROVED)
        ->and($approvedUntagged->fresh()->intake_status)->toBe(Folder::INTAKE_PENDING)
        ->and($approvedUntagged->fresh()->intake_approved_at)->toBeNull();
});

it('dry-run does not write', function () {
    $folder = Folder::factory()->create(['path' => 'Dry run folder']);
    Media::factory()->create([
        'folder_id' => $folder->id,
        'mime_type' => 'image/jpeg',
        'caption' => null,
        'prompt_version' => null,
    ]);

    $this->artisan('media:intake-reset-pending', ['--dry-run' => true])
        ->assertSuccessful();

    expect($folder->fresh()->intake_status)->toBe(Folder::INTAKE_APPROVED);
});
