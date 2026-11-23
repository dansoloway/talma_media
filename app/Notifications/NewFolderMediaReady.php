<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Folder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewFolderMediaReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Folder $folder,
        public int $newMediaCount,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $intakeUrl = url('/intake?folder='.$this->folder->id);
        $galleryUrl = url('/gallery?folderId='.$this->folder->id);

        $program = $this->folder->program ?: '(not detected — set in intake)';
        $place = $this->folder->place ?: '(not detected — set in intake)';
        $year = $this->folder->year !== null ? (string) $this->folder->year : '(not detected)';

        return (new MailMessage)
            ->subject('Action needed: start media intake — '.$this->folder->name)
            ->greeting('New photos are ready for intake')
            ->line('Staff uploaded media to Google Drive. The app indexed the files and is waiting for you before AI tagging runs.')
            ->line('**Folder:** '.($this->folder->path ?: $this->folder->name))
            ->line('**New files this sync:** '.$this->newMediaCount)
            ->line('**Draft from folder name** — year: '.$year.' · program: '.$program.' · location: '.$place)
            ->line('---')
            ->line('**Your steps (intake-first):**')
            ->line('1. Open Intake and confirm or fix year, program, and location (required).')
            ->line('2. Click **Confirm intake & start AI tagging**.')
            ->line('3. After tagging finishes, check Gallery / Review for AI suggestions.')
            ->line('4. Optional: rename the Drive folder to `YYYY Program City` so the next upload drafts better hints.')
            ->action('Complete intake for this folder', $intakeUrl)
            ->line('Browse files (no AI yet): '.$galleryUrl);
    }
}
