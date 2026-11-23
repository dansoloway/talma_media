<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Notifications\NewFolderMediaReady;
use App\Services\Media\FolderIntakeAlerter;
use Illuminate\Support\Facades\Notification;

it('does nothing when alerts are disabled', function () {
    Notification::fake();
    config([
        'media.alerts.enabled' => false,
        'media.alerts.pm_emails' => ['pm@talmaisrael.com'],
    ]);

    $folder = Folder::factory()->create();

    $sent = app(FolderIntakeAlerter::class)->notifyFoldersWithNewMedia([
        $folder->id => 3,
    ]);

    expect($sent)->toBe(0);
    Notification::assertNothingSent();
});

it('queues a mail notification per PM when alerts are enabled', function () {
    Notification::fake();
    config([
        'media.alerts.enabled' => true,
        'media.alerts.pm_emails' => ['pm1@talmaisrael.com', 'pm2@talmaisrael.com'],
    ]);

    $folder = Folder::factory()->create([
        'name' => '2026 Summer Program Jerusalem',
        'path' => 'Drive/2026 Summer Program Jerusalem',
        'program' => 'Summer Program',
        'place' => 'Jerusalem',
    ]);

    $sent = app(FolderIntakeAlerter::class)->notifyFoldersWithNewMedia([
        $folder->id => 12,
    ]);

    expect($sent)->toBe(1);

    Notification::assertSentOnDemandTimes(NewFolderMediaReady::class, 2);
});

it('skips empty counts and invalid emails', function () {
    Notification::fake();
    config([
        'media.alerts.enabled' => true,
        'media.alerts.pm_emails' => ['not-an-email', 'ok@talmaisrael.com'],
    ]);

    $folder = Folder::factory()->create();

    $sent = app(FolderIntakeAlerter::class)->notifyFoldersWithNewMedia([
        $folder->id => 0,
    ]);

    expect($sent)->toBe(0);
    Notification::assertNothingSent();
});
