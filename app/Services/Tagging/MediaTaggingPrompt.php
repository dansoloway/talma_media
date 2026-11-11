<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use RuntimeException;

final class MediaTaggingPrompt
{
    public function version(): string
    {
        return (string) config('media.ai.prompt_version');
    }

    public function directory(): string
    {
        return (string) config('media.ai.prompt_directory');
    }

    /**
     * Load the system prompt for the configured (or given) prompt version.
     *
     * Tweak loop: edit/copy a file under resources/ai-prompts/media-tagging/,
     * set MEDIA_AI_PROMPT_VERSION to match the filename stem, then evaluate.
     */
    public function systemPrompt(?string $version = null): string
    {
        $version = $this->normalizeVersion($version ?? $this->version());
        $path = $this->pathFor($version);

        if (! is_file($path)) {
            throw new RuntimeException(
                "Missing AI tagging prompt for version [{$version}]. Expected file: {$path}"
            );
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read AI tagging prompt: {$path}");
        }

        $prompt = trim($contents);
        if ($prompt === '') {
            throw new RuntimeException("AI tagging prompt is empty: {$path}");
        }

        return $prompt;
    }

    public function pathFor(?string $version = null): string
    {
        $version = $this->normalizeVersion($version ?? $this->version());

        return rtrim($this->directory(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$version.'.txt';
    }

    /**
     * @return list<string>
     */
    public function availableVersions(): array
    {
        $directory = $this->directory();
        if (! is_dir($directory)) {
            return [];
        }

        $versions = [];
        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.txt') ?: [] as $path) {
            $versions[] = basename($path, '.txt');
        }

        sort($versions);

        return $versions;
    }

    private function normalizeVersion(string $version): string
    {
        $version = trim($version);
        if ($version === '' || preg_match('/[^A-Za-z0-9._-]/', $version) === 1) {
            throw new RuntimeException('Invalid media AI prompt version: '.$version);
        }

        return $version;
    }
}
