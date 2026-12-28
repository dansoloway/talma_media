<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Media;
use App\Services\GoogleDrive\DriveSyncService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaStreamController extends Controller
{
    public function __invoke(Request $request, Media $media, DriveSyncService $driveSync): StreamedResponse
    {
        abort_unless($request->user() !== null, 403);
        abort_unless($media->isVideo() && $media->status === Media::STATUS_ACTIVE, 404);

        set_time_limit(0);

        $stream = $driveSync->openOriginalStream(
            $media->drive_file_id,
            $request->header('Range'),
        );

        abort_if($stream['status'] === 404, 404);
        abort_if($stream['status'] >= 400 && $stream['status'] !== 416, 502);

        $headers = [
            'Content-Type' => $stream['headers']['Content-Type'] ?? $media->mime_type,
            'Accept-Ranges' => $stream['headers']['Accept-Ranges'] ?? 'bytes',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        foreach (['Content-Length', 'Content-Range'] as $header) {
            if (isset($stream['headers'][$header])) {
                $headers[$header] = $stream['headers'][$header];
            }
        }

        return response()->stream(function () use ($stream): void {
            $body = $stream['body'];

            while (! $body->eof()) {
                echo $body->read(8192);
            }
        }, $stream['status'], $headers);
    }
}
