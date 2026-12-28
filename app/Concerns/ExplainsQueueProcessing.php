<?php

declare(strict_types=1);

namespace App\Concerns;

/**
 * Tells whoever ran a command how its queued jobs will be processed.
 */
trait ExplainsQueueProcessing
{
    protected function commentOnQueueProcessing(string $purpose): void
    {
        $connection = (string) config('queue.default');

        // Laravel Cloud managed queues have their own workers, and queue:work
        // cannot run outside them (it stops with "Lost connection").
        if (config("queue.connections.{$connection}.driver") === 'cloud') {
            $this->comment("Laravel Cloud will {$purpose} automatically. No need to run queue:work.");

            return;
        }

        $this->comment("Run `php artisan queue:work` to {$purpose}.");
    }
}
