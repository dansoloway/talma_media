<?php

declare(strict_types=1);

use App\Jobs\GenerateThumbnail;
use App\Models\Folder;
use App\Models\Media;
use App\Services\GoogleDrive\DriveSyncService;
use App\Services\GoogleDrive\FolderNameHints;
use App\Services\GoogleDrive\MediaMetadataExtractor;
use App\Services\Media\FolderIntakeAlerter;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\FileList;
use Google\Service\Drive\Resource\Files;
use Illuminate\Support\Facades\Queue;

it('upserts folders and media then dispatches thumbnail jobs', function () {
    Queue::fake();

    $root = new DriveFile;
    $root->setId('root-drive-id');
    $root->setName('Test Archive');
    $root->setMimeType('application/vnd.google-apps.folder');

    $childFolder = new DriveFile;
    $childFolder->setId('folder-2026');
    $childFolder->setName('2026 Summer Program Jerusalem');
    $childFolder->setMimeType('application/vnd.google-apps.folder');

    $photo = new DriveFile;
    $photo->setId('photo-1');
    $photo->setName('IMG-20230514-WA0001.jpg');
    $photo->setMimeType('image/jpeg');
    $photo->setWebViewLink('https://drive.google.com/file/d/photo-1/view');
    $photo->setMd5Checksum('abc123def456abc123def456abc123de');
    $photo->setCreatedTime('2023-05-14T12:00:00.000Z');

    $video = new DriveFile;
    $video->setId('video-1');
    $video->setName('clip.mp4');
    $video->setMimeType('video/mp4');
    $video->setWebViewLink('https://drive.google.com/file/d/video-1/view');
    $video->setCreatedTime('2023-05-15T12:00:00.000Z');

    $rootListing = new FileList;
    $rootListing->setFiles([$childFolder]);

    $childListing = new FileList;
    $childListing->setFiles([$photo, $video]);

    $files = Mockery::mock(Files::class);
    $files->shouldReceive('get')
        ->once()
        ->with('root-drive-id', Mockery::type('array'))
        ->andReturn($root);

    $files->shouldReceive('listFiles')
        ->twice()
        ->andReturn($rootListing, $childListing);

    $drive = Mockery::mock(Drive::class);
    $drive->files = $files;

    $this->app->instance(Drive::class, $drive);
    $this->app->instance(DriveSyncService::class, new DriveSyncService(
        drive: $drive,
        folderNameHints: new FolderNameHints,
        metadataExtractor: new MediaMetadataExtractor,
        folderIntakeAlerter: app(FolderIntakeAlerter::class),
    ));

    $this->artisan('media:sync-full', ['--folder' => 'root-drive-id'])
        ->assertSuccessful();

    expect(Folder::query()->count())->toBe(2)
        ->and(Media::query()->count())->toBe(2);

    $media = Media::query()->where('drive_file_id', 'photo-1')->first();

    expect($media)->not->toBeNull()
        ->and($media->taken_at_source)->toBe(Media::TAKEN_AT_FILENAME)
        ->and($media->folder?->year)->toBe(2026)
        ->and($media->folder?->place)->toBe('Jerusalem')
        ->and($media->folder?->program)->toBe('Summer Program');

    Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job) => $job->mediaId === $media->id);

    $videoMedia = Media::query()->where('drive_file_id', 'video-1')->first();

    expect($videoMedia)->not->toBeNull();
    Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job) => $job->mediaId === $videoMedia->id);
});

it('inherits year and program from parent folders when subfolder omits them', function () {
    Queue::fake();

    $root = new DriveFile;
    $root->setId('root-drive-id');
    $root->setName('Drive');
    $root->setMimeType('application/vnd.google-apps.folder');

    $parentFolder = new DriveFile;
    $parentFolder->setId('folder-2024-sf');
    $parentFolder->setName('2024 Summer SF');
    $parentFolder->setMimeType('application/vnd.google-apps.folder');

    $childFolder = new DriveFile;
    $childFolder->setId('folder-ashkelon');
    $childFolder->setName('Ashkelon - Oshrat Korkos');
    $childFolder->setMimeType('application/vnd.google-apps.folder');

    $rootListing = new FileList;
    $rootListing->setFiles([$parentFolder]);

    $parentListing = new FileList;
    $parentListing->setFiles([$childFolder]);

    $childListing = new FileList;
    $childListing->setFiles([]);

    $files = Mockery::mock(Files::class);
    $files->shouldReceive('get')
        ->once()
        ->with('root-drive-id', Mockery::type('array'))
        ->andReturn($root);

    $files->shouldReceive('listFiles')
        ->times(3)
        ->andReturn($rootListing, $parentListing, $childListing);

    $drive = Mockery::mock(Drive::class);
    $drive->files = $files;

    $this->app->instance(Drive::class, $drive);
    $this->app->instance(DriveSyncService::class, new DriveSyncService(
        drive: $drive,
        folderNameHints: new FolderNameHints,
        metadataExtractor: new MediaMetadataExtractor,
        folderIntakeAlerter: app(FolderIntakeAlerter::class),
    ));

    $this->artisan('media:sync-full', ['--folder' => 'root-drive-id', '--no-thumbnails' => true])
        ->assertSuccessful();

    $child = Folder::query()->where('drive_folder_id', 'folder-ashkelon')->firstOrFail();

    expect($child->year)->toBe(2024)
        ->and($child->program)->toBe('Summer Program')
        ->and($child->place)->toBe('Ashkelon');
});

it('reads the agreed folder structure, including for a folder that was moved into it', function () {
    Queue::fake();

    $folder = function (string $id, string $name): DriveFile {
        $file = new DriveFile;
        $file->setId($id);
        $file->setName($name);
        $file->setMimeType('application/vnd.google-apps.folder');

        return $file;
    };
    $listing = function (DriveFile ...$files): FileList {
        $list = new FileList;
        $list->setFiles($files);

        return $list;
    };

    // Approved by a PM before categories existed.
    $approved = Folder::factory()->create([
        'drive_folder_id' => 'party', 'name' => '2024 TALMA Chanukah Party', 'program' => null, 'place' => 'Jerusalem', 'year' => 2024,
    ]);

    $files = Mockery::mock(Files::class);
    $files->shouldReceive('get')->once()->andReturn($folder('root-drive-id', 'Drive'));
    $files->shouldReceive('listFiles')->times(5)->andReturn(
        $listing($folder('v2', 'v2')),
        $listing($folder('staff', 'Staff')),
        $listing($folder('staff-2024', '2024')),
        $listing($folder('party', 'TALMA Chanukah Party')),
        $listing(),
    );
    $drive = Mockery::mock(Drive::class);
    $drive->files = $files;

    $this->app->instance(DriveSyncService::class, new DriveSyncService(
        drive: $drive,
        folderNameHints: new FolderNameHints,
        metadataExtractor: new MediaMetadataExtractor,
        folderIntakeAlerter: app(FolderIntakeAlerter::class),
    ));

    $this->artisan('media:sync-full', ['--folder' => 'root-drive-id', '--no-thumbnails' => true])->assertSuccessful();

    expect(Folder::query()->where('drive_folder_id', 'staff-2024')->firstOrFail())
        ->year->toBe(2024)
        ->category->toBe('Staff')
        ->program->toBeNull();

    expect($approved->fresh())
        ->path->toBe('Drive/v2/Staff/2024/TALMA Chanukah Party')
        ->category->toBe('Staff')
        ->event->toBe('TALMA Chanukah Party')
        ->place->toBe('Jerusalem')
        ->intake_status->toBe(Folder::INTAKE_APPROVED);
});
