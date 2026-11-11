<?php

declare(strict_types=1);

use App\Services\Tagging\MediaTaggingPrompt;
use RuntimeException;

it('loads the configured prompt version from disk', function () {
    config([
        'media.ai.prompt_version' => 'v2',
        'media.ai.prompt_directory' => resource_path('ai-prompts/media-tagging'),
    ]);

    $prompt = app(MediaTaggingPrompt::class);

    expect($prompt->systemPrompt())->toContain('TALMA')
        ->and($prompt->availableVersions())->toContain('v2');
});

it('rejects missing prompt versions', function () {
    config([
        'media.ai.prompt_version' => 'does-not-exist',
        'media.ai.prompt_directory' => resource_path('ai-prompts/media-tagging'),
    ]);

    app(MediaTaggingPrompt::class)->systemPrompt();
})->throws(RuntimeException::class);
