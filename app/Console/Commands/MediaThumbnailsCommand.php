<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Concerns\ExplainsQueueProcessing;
use App\Jobs\GenerateThumbnail;
use App\Models\Media;
use Illuminate\Console\Command;

class MediaThumbnailsCommand extends Command
{
    use ExplainsQueueProcessing;

    protected $signature = 'media:thumbnails
                            {--limit= : Max number of jobs to queue}
                            {--videos : Only videos}
                            {--images : Only photos}';

    protected $description = 'Queue thumbnail jobs for active photos and videos that have no thumbnail yet';

    public function handle(): int
    {
        $query = Media::query()
            ->where('status', Media::STATUS_ACTIVE)
            ->where(function ($inner): void {
                $inner->whereNull('thumb_path')->orWhere('thumb_path', '');
            })
            ->orderBy('id');

        if ((bool) $this->option('videos') && ! (bool) $this->option('images')) {
            $query->where('mime_type', 'like', 'video/%');
        } elseif ((bool) $this->option('images') && ! (bool) $this->option('videos')) {
            $query->where('mime_type', 'like', 'image/%');
        } else {
            $query->where(function ($inner): void {
                $inner->where('mime_type', 'like', 'image/%')
                    ->orWhere('mime_type', 'like', 'video/%');
            });
        }

        $limit = $this->option('limit');

        if (is_numeric($limit) && (int) $limit > 0) {
            $query->limit((int) $limit);
        }

        $ids = $query->pluck('id');

        foreach ($ids as $id) {
            GenerateThumbnail::dispatch((int) $id);
        }

        $this->info('Queued '.$ids->count().' thumbnail job(s).');

        if ($ids->isNotEmpty()) {
            $this->commentOnQueueProcessing('generate thumbnails');
        }

        return self::SUCCESS;
    }
}
