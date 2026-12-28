<?php

declare(strict_types=1);

use App\Models\Media;

it('treats common browser video types as playable', function (string $mime, bool $playable) {
    $media = new Media(['mime_type' => $mime]);

    expect($media->isVideo())->toBeTrue()
        ->and($media->canHaveThumbnail())->toBeTrue()
        ->and($media->isBrowserPlayable())->toBe($playable);
})->with([
    ['video/mp4', true],
    ['video/webm', true],
    ['video/quicktime', true],
    ['video/x-msvideo', false],
    ['video/x-matroska', false],
    ['video/mpeg', false],
]);
