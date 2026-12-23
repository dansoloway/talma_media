<?php

declare(strict_types=1);

use App\Models\Media;
use App\Services\Tagging\AiMediaTagger;
use Database\Seeders\TagTaxonomySeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(TagTaxonomySeeder::class);
    Http::preventStrayRequests();
    config([
        'media.ai.provider' => 'openai',
        'media.ai.model' => 'gpt-6.1-terra',
        'prism.providers.openai.api_key' => 'test-key',
        'prism.providers.anthropic.api_key' => 'test-key',
    ]);
});

function fakeOpenAiAnswer(array $content): void
{
    Http::fake(['api.openai.com/*' => Http::response([
        'id' => 'resp_1',
        'model' => 'gpt-6.1-terra',
        'status' => 'completed',
        'output' => [[
            'type' => 'message',
            'role' => 'assistant',
            'status' => 'completed',
            'content' => [$content],
        ]],
        'usage' => [
            'input_tokens' => 1200,
            'input_tokens_details' => ['cached_tokens' => 400, 'cache_write_tokens' => 700],
            'output_tokens' => 80,
        ],
    ])]);
}

/** @return list<array<string, mixed>> Every object schema, however deeply nested */
function objectSchemas(array $schema): array
{
    $found = ($schema['type'] ?? null) === 'object' ? [$schema] : [];

    foreach ($schema as $child) {
        if (is_array($child)) {
            $found = [...$found, ...objectSchemas($child)];
        }
    }

    return $found;
}

it('tags a photo with OpenAI', function () {
    $answer = ['caption' => 'A class.', 'visible_text' => '', 'tags' => [['category' => 'people', 'value' => 'children', 'confidence' => 0.9]], 'new_tag_suggestions' => []];
    fakeOpenAiAnswer(['type' => 'output_text', 'text' => json_encode($answer)]);

    $result = app(AiMediaTagger::class)->tag(Media::factory()->create(), 'jpeg-bytes');

    expect($result)
        ->structured->toBe($answer)
        ->model->toBe('gpt-6.1-terra')
        ->input_tokens->toBe(1200)
        ->output_tokens->toBe(80);

    Http::assertSent(function (Request $request): bool {
        $format = $request['text']['format'];

        foreach (objectSchemas($format['schema']) as $object) {
            expect($object['required'])->toEqualCanonicalizing(array_keys($object['properties']))
                ->and($object['additionalProperties'])->toBeFalse();
        }

        return $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['store'] === false
            && $request['reasoning'] === ['effort' => 'low']
            && $format['strict'] === true
            && str_contains($request->body(), base64_encode('jpeg-bytes'));
    });
});

it('fails instead of saving empty tags when OpenAI refuses', function () {
    fakeOpenAiAnswer(['type' => 'refusal', 'refusal' => 'I cannot help with that.']);

    app(AiMediaTagger::class)->tag(Media::factory()->create(), 'jpeg-bytes');
})->throws(RuntimeException::class);

it('sends nothing without an API key', function () {
    Http::fake();
    config(['prism.providers.openai.api_key' => '']);

    expect(fn () => app(AiMediaTagger::class)->tag(Media::factory()->create(), 'jpeg-bytes'))
        ->toThrow(RuntimeException::class, 'No API key is set');

    Http::assertNothingSent();
});

it('still supports Claude', function () {
    config(['media.ai.provider' => 'anthropic', 'media.ai.model' => 'claude-haiku-4-5-20251001']);
    $answer = json_encode(['caption' => 'A class.', 'tags' => []]);
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-4-5-20251001',
        'content' => [['type' => 'text', 'text' => $answer]],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ])]);

    expect(app(AiMediaTagger::class)->tag(Media::factory()->create(), 'jpeg-bytes')['structured']['caption'])->toBe('A class.');
    Http::assertSent(fn (Request $request): bool => ! isset($request['store']));
});
