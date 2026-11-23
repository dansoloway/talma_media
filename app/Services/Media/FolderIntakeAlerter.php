<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Folder;
use App\Notifications\NewFolderMediaReady;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Emails project managers when change-sync indexes new media in a folder.
 *
 * Off by default: set MEDIA_PM_ALERTS_ENABLED=true and MEDIA_PM_ALERT_EMAILS.
 */
final class FolderIntakeAlerter
{
    /**
     * @param  array<int, int>  $newMediaCountByFolderId  folder id => count of new/restored media this sync
     * @return int Number of folders for which alerts were queued
     */
    public function notifyFoldersWithNewMedia(array $newMediaCountByFolderId): int
    {
        if (! (bool) config('media.alerts.enabled', false)) {
            return 0;
        }

        $emails = $this->pmEmails();
        if ($emails === []) {
            Log::warning('MEDIA_PM_ALERTS_ENABLED is true but MEDIA_PM_ALERT_EMAILS is empty.');

            return 0;
        }

        $alerted = 0;

        foreach ($newMediaCountByFolderId as $folderId => $count) {
            $count = (int) $count;
            if ($count < 1) {
                continue;
            }

            $folder = Folder::query()->find((int) $folderId);
            if ($folder === null) {
                continue;
            }

            foreach ($emails as $email) {
                Notification::route('mail', $email)
                    ->notify(new NewFolderMediaReady($folder, $count));
            }

            $alerted++;
        }

        return $alerted;
    }

    /**
     * @return list<string>
     */
    private function pmEmails(): array
    {
        $raw = config('media.alerts.pm_emails', []);

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $email): string => strtolower(trim((string) $email)),
            $raw,
        ), static fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false));
    }
}
