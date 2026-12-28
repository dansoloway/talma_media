<?php

declare(strict_types=1);

use App\Jobs\GenerateThumbnail;
use App\Models\Media;
use App\Services\GoogleDrive\DriveSyncService;
use App\Services\GoogleDrive\FolderNameHints;
use App\Services\GoogleDrive\MediaMetadataExtractor;
use App\Services\Media\FolderIntakeAlerter;
use Google\Client as GoogleClient;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Resource\Files;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Storage;

function tinyJpegBytes(int $width = 32, int $height = 24): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagejpeg($image);
    imagedestroy($image);

    return (string) ob_get_clean();
}

function bindDriveThumbnail(string $driveFileId, string $bytes): void
{
    $file = new DriveFile;
    $file->setId($driveFileId);
    $file->setThumbnailLink('https://lh3.googleusercontent.com/thumb=s220');

    $files = Mockery::mock(Files::class);
    $files->shouldReceive('get')
        ->once()
        ->with($driveFileId, Mockery::type('array'))
        ->andReturn($file);

    $http = Mockery::mock(ClientInterface::class);
    $http->shouldReceive('request')
        ->once()
        ->with('GET', 'https://lh3.googleusercontent.com/thumb=s1600')
        ->andReturn(new Response(200, [], $bytes));

    $client = Mockery::mock(GoogleClient::class);
    $client->shouldReceive('authorize')->andReturn($http);

    $drive = Mockery::mock(Drive::class);
    $drive->files = $files;
    $drive->shouldReceive('getClient')->andReturn($client);

    app()->instance(Drive::class, $drive);
    app()->instance(DriveSyncService::class, new DriveSyncService(
        drive: $drive,
        folderNameHints: new FolderNameHints,
        metadataExtractor: new MediaMetadataExtractor,
        folderIntakeAlerter: app(FolderIntakeAlerter::class),
    ));
}

it('stores a private jpeg thumbnail for a video from the Drive poster', function () {
    Storage::fake('thumbnails');
    config(['media.thumbnails.disk' => 'thumbnails']);

    $media = Media::factory()->create([
        'drive_file_id' => 'video-poster-1',
        'mime_type' => 'video/mp4',
        'name' => 'clip.mp4',
        'thumb_path' => null,
    ]);

    bindDriveThumbnail('video-poster-1', tinyJpegBytes(800, 450));

    (new GenerateThumbnail($media->id))->handle(app(DriveSyncService::class));

    $media->refresh();

    expect($media->thumb_path)->toBe('video-poster-1.jpg')
        ->and(Storage::disk('thumbnails')->exists('video-poster-1.jpg'))->toBeTrue();
});

it('still stores photo thumbnails from Drive image bytes', function () {
    Storage::fake('thumbnails');
    config(['media.thumbnails.disk' => 'thumbnails']);

    $media = Media::factory()->create([
        'drive_file_id' => 'photo-thumb-1',
        'mime_type' => 'image/jpeg',
        'thumb_path' => null,
    ]);

    bindDriveThumbnail('photo-thumb-1', tinyJpegBytes());

    (new GenerateThumbnail($media->id))->handle(app(DriveSyncService::class));

    expect($media->fresh()->thumb_path)->toBe('photo-thumb-1.jpg');
});
