<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Models\Media;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Prism\ValueObjects\Media\Image;
use RuntimeException;

final class AiMediaTagger
{
    public function __construct(
        private readonly Taxonomy $taxonomy,
        private readonly MediaTaggingPrompt $prompt,
    ) {}

    /**
     * @return array{
     *     structured: array<string, mixed>,
     *     model: string,
     *     prompt_version: string,
     *     input_tokens: int|null,
     *     output_tokens: int|null
     * }
     */
    public function tag(Media $media, string $imageBytes): array
    {
        $model = (string) config('media.ai.model');
        $promptVersion = $this->prompt->version();
        $provider = $this->providerEnum((string) config('media.ai.provider', 'anthropic'));
        $timeout = (int) config('media.ai.timeout', 90);

        if (blank(config("prism.providers.{$provider->value}.api_key"))) {
            throw new RuntimeException('No API key is set for the media AI provider: '.$provider->value);
        }

        $response = Prism::structured()
            ->using($provider, $model)
            ->withSchema($this->schema(requireAll: $provider === Provider::OpenAI))
            ->withProviderOptions($this->providerOptions($provider))
            ->withSystemPrompt($this->prompt->systemPrompt($promptVersion))
            ->withPrompt(
                $this->userPrompt($media),
                [Image::fromRawContent($imageBytes, 'image/jpeg')->as('photo.jpg')],
            )
            ->withClientOptions(['timeout' => $timeout])
            ->asStructured();

        $structured = $response->structured;
        // A refusal comes back as an empty array.
        if (! is_array($structured) || $structured === []) {
            throw new RuntimeException('The AI returned empty structured output for media #'.$media->id);
        }

        return [
            'structured' => $structured,
            'model' => $model,
            'prompt_version' => $promptVersion,
            // Prism leaves cached tokens out of promptTokens, so add them back.
            'input_tokens' => $response->usage->promptTokens
                + (int) $response->usage->cacheWriteInputTokens
                + (int) $response->usage->cacheReadInputTokens,
            'output_tokens' => $response->usage->completionTokens,
        ];
    }

    private function providerEnum(string $provider): Provider
    {
        return match ($provider) {
            'anthropic' => Provider::Anthropic,
            'openai' => Provider::OpenAI,
            default => throw new RuntimeException('Unsupported media AI provider: '.$provider),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function providerOptions(Provider $provider): array
    {
        if ($provider !== Provider::OpenAI) {
            return [];
        }

        $effort = config('media.ai.openai_reasoning_effort');

        return [
            'schema' => ['strict' => true],
            // These are photos of students: do not keep them for later retrieval.
            'store' => false,
            ...(filled($effort) ? ['reasoning' => ['effort' => $effort]] : []),
        ];
    }

    /**
     * @param  bool  $requireAll  OpenAI's strict mode needs every property listed as required
     */
    private function schema(bool $requireAll): ObjectSchema
    {
        $tagSchema = new ObjectSchema(
            name: 'tag',
            description: 'A taxonomy tag with confidence',
            properties: [
                new StringSchema('category', 'Taxonomy category key'),
                new StringSchema('value', 'Allowed tag value for that category'),
                new NumberSchema('confidence', 'Confidence from 0 to 1'),
            ],
            requiredFields: ['category', 'value', 'confidence'],
        );

        $suggestionSchema = new ObjectSchema(
            name: 'new_tag_suggestion',
            description: 'A value outside the taxonomy that should be reviewed',
            properties: [
                new StringSchema('category', 'Suggested category key'),
                new StringSchema('value', 'Suggested new tag value'),
                new StringSchema('reason', 'Why this tag may be useful'),
            ],
            requiredFields: $requireAll ? ['category', 'value', 'reason'] : ['category', 'value'],
        );

        return new ObjectSchema(
            name: 'media_tags',
            description: 'Caption and taxonomy tags for a TALMA photo',
            properties: [
                new StringSchema('caption', 'One or two sentences describing the photo'),
                new StringSchema('visible_text', 'Readable text on banners or signs, or empty string'),
                new ArraySchema(
                    name: 'tags',
                    description: 'Tags chosen only from the allowed taxonomy',
                    items: $tagSchema,
                ),
                new ArraySchema(
                    name: 'new_tag_suggestions',
                    description: 'Suggested tags outside the taxonomy',
                    items: $suggestionSchema,
                ),
            ],
            requiredFields: $requireAll
                ? ['caption', 'visible_text', 'tags', 'new_tag_suggestions']
                : ['caption', 'tags'],
        );
    }

    private function userPrompt(Media $media): string
    {
        $allowed = json_encode($this->taxonomy->aiAllowedValues(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $folder = $media->folder;

        $context = [
            'filename' => $media->name,
            'mime_type' => $media->mime_type,
            'taken_at' => $media->taken_at?->toIso8601String(),
            'taken_at_source' => $media->taken_at_source,
            'folder_year' => $folder?->year,
            'folder_program' => $folder?->program,
            'folder_place' => $folder?->place,
            'lat' => $media->lat,
            'lng' => $media->lng,
        ];

        $contextJson = json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return <<<PROMPT
Analyze this photo and return tags from the taxonomy.

Known context (already extracted; fill gaps, do not contradict strong signals):
{$contextJson}

Allowed taxonomy values by category:
{$allowed}
PROMPT;
    }
}
