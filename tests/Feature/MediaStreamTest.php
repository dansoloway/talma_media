<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\User;
use App\Services\GoogleDrive\DriveSyncService;
use App\Services\GoogleDrive\FolderNameHints;
use App\Services\GoogleDrive\MediaMetadataExtractor;
use App\Services\Media\FolderIntakeAlerter;
use Google\Client as GoogleClient;
use Google\Service\Drive;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;

function bindDriveStream(string $driveFileId, ?string $range, Response $response): void
{
    $http = Mockery::mock(ClientInterface::class);
    $http->shouldReceive('request')
        ->once()
        ->with(
            'GET',
            'https://www.googleapis.com/drive/v3/files/'.$driveFileId.'?alt=media&supportsAllDrives=true',
            Mockery::on(function (array $options) use ($range): bool {
                $headers = $options['headers'] ?? [];

                return ($options['stream'] ?? false) === true
                    && ($range === null ? $headers === [] : ($headers['Range'] ?? null) === $range);
            }),
        )
        ->andReturn($response);

    $client = Mockery::mock(GoogleClient::class);
    $client->shouldReceive('authorize')->andReturn($http);

    $drive = Mockery::mock(Drive::class);
    $drive->shouldReceive('getClient')->andReturn($client);

    app()->instance(Drive::class, $drive);
    app()->instance(DriveSyncService::class, new DriveSyncService(
        drive: $drive,
        folderNameHints: new FolderNameHints,
        metadataExtractor: new MediaMetadataExtractor,
        folderIntakeAlerter: app(FolderIntakeAlerter::class),
    ));
}

it('redirects guests from the video stream to login', function () {
    $media = Media::factory()->create(['mime_type' => 'video/mp4']);

    $this->get(route('media.stream', $media))->assertRedirect(route('login'));
});

it('streams a video to authenticated staff and forwards range requests', function () {
    $media = Media::factory()->create([
        'drive_file_id' => 'drive-video-1',
        'mime_type' => 'video/mp4',
        'name' => 'clip.mp4',
    ]);

    bindDriveStream('drive-video-1', 'bytes=0-3', new Response(206, [
        'Content-Type' => 'video/mp4',
        'Content-Length' => '4',
        'Content-Range' => 'bytes 0-3/100',
        'Accept-Ranges' => 'bytes',
    ], 'data'));

    $this->actingAs(User::factory()->create())
        ->withHeader('Range', 'bytes=0-3')
        ->get(route('media.stream', $media))
        ->assertStatus(206)
        ->assertHeader('Content-Type', 'video/mp4')
        ->assertHeader('Content-Range', 'bytes 0-3/100')
        ->assertHeader('Accept-Ranges', 'bytes')
        ->assertStreamedContent('data');
});

it('does not stream photos or trashed videos', function () {
    $user = User::factory()->create();
    $photo = Media::factory()->create(['mime_type' => 'image/jpeg']);
    $trashed = Media::factory()->create([
        'mime_type' => 'video/mp4',
        'status' => Media::STATUS_TRASHED,
    ]);

    $this->actingAs($user)->get(route('media.stream', $photo))->assertNotFound();
    $this->actingAs($user)->get(route('media.stream', $trashed))->assertNotFound();
});
