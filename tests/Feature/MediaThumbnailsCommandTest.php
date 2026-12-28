<?php

declare(strict_types=1);

use App\Jobs\GenerateThumbnail;
use App\Models\Media;
use Illuminate\Support\Facades\Queue;

it('queues thumbnail jobs for photos and videos that have none yet', function () {
    Queue::fake();

    $photo = Media::factory()->create(['mime_type' => 'image/jpeg', 'thumb_path' => null]);
    $video = Media::factory()->create(['mime_type' => 'video/mp4', 'thumb_path' => null]);
    Media::factory()->create(['mime_type' => 'video/mp4', 'thumb_path' => 'already.jpg']);
    Media::factory()->create([
        'mime_type' => 'video/mp4',
        'thumb_path' => null,
        'status' => Media::STATUS_TRASHED,
    ]);

    $this->artisan('media:thumbnails')->assertSuccessful();

    Queue::assertPushed(GenerateThumbnail::class, 2);
    Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job): bool => $job->mediaId === $photo->id);
    Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job): bool => $job->mediaId === $video->id);
});

it('can queue thumbnails for videos only', function () {
    Queue::fake();

    Media::factory()->create(['mime_type' => 'image/jpeg', 'thumb_path' => null]);
    $video = Media::factory()->create(['mime_type' => 'video/mp4', 'thumb_path' => null]);

    $this->artisan('media:thumbnails', ['--videos' => true])->assertSuccessful();

    Queue::assertPushed(GenerateThumbnail::class, 1);
    Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job): bool => $job->mediaId === $video->id);
});
