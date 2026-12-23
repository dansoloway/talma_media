<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\TagState;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class MediaFilterQuery
{
    public const TAG_STATUSES = ['ai_guess', 'ai_unsure', 'checked', 'untagged', 'stale'];

    /** Tag category key => filter key. */
    private const TAG_FILTERS = [
        'program' => 'program',
        'category' => 'category_tag',
        'event' => 'event_tag',
        'location' => 'location_tag',
        'people' => 'people_tag',
        'activity' => 'activity_tag',
        'environment' => 'environment_tag',
        'composition' => 'composition_tag',
        'marketing_themes' => 'marketing_themes_tag',
    ];

    /**
     * @param  array{
     *     search?: string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     folder_id?: int|string|null,
     *     program?: string|null,
     *     category_tag?: string|null,
     *     event_tag?: string|null,
     *     location_tag?: string|null,
     *     people_tag?: string|null,
     *     activity_tag?: string|null,
     *     environment_tag?: string|null,
     *     composition_tag?: string|null,
     *     marketing_themes_tag?: string|null,
     *     media_type?: string|null,
     *     tag_status?: string|null
     * }  $filters
     * @return Builder<Media>
     */
    public function build(array $filters): Builder
    {
        $query = Media::query()
            ->with(['folder', 'mediaTags.tag.category'])
            ->where('status', Media::STATUS_ACTIVE);

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->whereLike('name', $like)
                    ->orWhereLike('caption', $like)
                    ->orWhereHas('mediaTags.tag', function (Builder $tagQuery) use ($like): void {
                        $tagQuery->whereLike('label_en', $like)
                            ->orWhereLike('label_he', $like)
                            ->orWhereLike('value', $like);
                    });
            });
        }

        if (filled($filters['date_from'] ?? null)) {
            $from = (string) $filters['date_from'];

            // Year-only photos are stored as January 1, so match them on the year.
            $query->where(function (Builder $q) use ($from): void {
                $q->whereDate('taken_at', '>=', $from)
                    ->orWhere(fn (Builder $yearOnly) => $yearOnly
                        ->where('taken_at_source', Media::TAKEN_AT_FOLDER)
                        ->whereDate('taken_at', '>=', substr($from, 0, 4).'-01-01'));
            });
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('taken_at', '<=', $filters['date_to']);
        }

        if (filled($filters['folder_id'] ?? null)) {
            $query->where('folder_id', (int) $filters['folder_id']);
        }

        $tagStatus = $filters['tag_status'] ?? null;
        $aiState = $this->aiState($tagStatus);

        foreach (self::TAG_FILTERS as $category => $key) {
            if (filled($filters[$key] ?? null)) {
                $value = (string) $filters[$key];
                $query->whereHas('mediaTags', function (Builder $q) use ($category, $value, $aiState): void {
                    $this->limitAiTagsToState($q, $aiState);
                    $q->whereIn('status', ['suggested', 'confirmed'])
                        ->whereHas('tag', function (Builder $tagQuery) use ($category, $value): void {
                            $tagQuery->where('value', $value)
                                ->whereHas('category', fn (Builder $c) => $c->where('key', $category));
                        });
                });
            }
        }

        $mediaType = $filters['media_type'] ?? null;
        if ($mediaType === 'image') {
            $query->where('mime_type', 'like', 'image/%');
        } elseif ($mediaType === 'video') {
            $query->where('mime_type', 'like', 'video/%');
        }

        if ($aiState !== null) {
            $query->whereHas('mediaTags', function (Builder $q) use ($aiState): void {
                $q->whereHas('tag.category', fn (Builder $c) => $c->where('ai_enabled', true));
                $this->whereAiState($q, $aiState);
            });
        } elseif ($tagStatus === 'untagged') {
            $query->whereDoesntHave('mediaTags');
        } elseif ($tagStatus === 'stale') {
            $currentVersion = (string) config('media.ai.prompt_version');
            $query->where('mime_type', 'like', 'image/%')
                ->where(function (Builder $q) use ($currentVersion): void {
                    $q->whereNull('prompt_version')
                        ->orWhere('prompt_version', '!=', $currentVersion);
                });
        }

        return $query->orderByDesc('taken_at')->orderByDesc('id');
    }

    /**
     * Tags that still have results, per category, given every *other* active filter.
     * A category ignores its own selection so staff can switch between its values.
     *
     * @param  array<string, mixed>  $filters  Same shape as build()
     * @return Collection<string, Collection<int, Tag>> Tags carry a media_count attribute
     */
    public function tagOptions(array $filters): Collection
    {
        $selected = array_filter(
            self::TAG_FILTERS,
            fn (string $key): bool => filled($filters[$key] ?? null),
        );

        // Categories with nothing selected all share the same result set.
        $options = $this->countTags($filters, array_keys(array_diff_key(self::TAG_FILTERS, $selected)));

        foreach ($selected as $category => $key) {
            $options = $options->merge($this->countTags([...$filters, $key => null], [$category]));
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, int> Folder id => result count
     */
    public function folderCounts(array $filters): Collection
    {
        return $this->build([...$filters, 'folder_id' => null])
            ->reorder()
            ->toBase()
            ->whereNotNull('folder_id')
            ->groupBy('folder_id')
            ->selectRaw('folder_id, count(*) as media_count')
            ->pluck('media_count', 'folder_id')
            ->map(fn (mixed $count): int => (int) $count);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{image: int, video: int}
     */
    public function mediaTypeCounts(array $filters): array
    {
        return [
            'image' => $this->build([...$filters, 'media_type' => 'image'])->count(),
            'video' => $this->build([...$filters, 'media_type' => 'video'])->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int> Tag status => result count
     */
    public function tagStatusCounts(array $filters): array
    {
        $counts = [];

        foreach (self::TAG_STATUSES as $status) {
            $counts[$status] = $this->build([...$filters, 'tag_status' => $status])->count();
        }

        return $counts;
    }

    private function aiState(mixed $tagStatus): ?TagState
    {
        return match ($tagStatus) {
            'ai_guess' => TagState::AiGuess,
            'ai_unsure' => TagState::AiUnsure,
            'checked' => TagState::Checked,
            default => null,
        };
    }

    /**
     * With "Checked by staff" on, "Fellows" must mean a checked Fellows tag, not
     * any Fellows tag on a photo that has some other checked tag.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $mediaTags
     */
    private function limitAiTagsToState(Builder $mediaTags, ?TagState $state): void
    {
        if ($state === null) {
            return;
        }

        $mediaTags->where(function (Builder $query) use ($state): void {
            $query->whereHas('tag.category', fn (Builder $c) => $c->where('ai_enabled', false))
                ->orWhere(fn (Builder $q) => $this->whereAiState($q, $state));
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $mediaTags
     */
    private function whereAiState(Builder $mediaTags, TagState $state): void
    {
        $mediaTags
            ->where('source', $state === TagState::Checked ? MediaTag::SOURCE_MANUAL : MediaTag::SOURCE_AI)
            ->where('status', $state === TagState::AiUnsure ? MediaTag::STATUS_SUGGESTED : MediaTag::STATUS_CONFIRMED);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $categories
     * @return Collection<string, Collection<int, Tag>>
     */
    private function countTags(array $filters, array $categories): Collection
    {
        if ($categories === []) {
            return collect();
        }

        $mediaTags = MediaTag::query();
        $this->limitAiTagsToState($mediaTags, $this->aiState($filters['tag_status'] ?? null));

        $counts = $mediaTags
            ->toBase()
            ->whereIn('status', [MediaTag::STATUS_SUGGESTED, MediaTag::STATUS_CONFIRMED])
            ->whereIn('media_id', $this->build($filters)->reorder()->select('media.id')->toBase())
            ->groupBy('tag_id')
            ->selectRaw('tag_id, count(*) as media_count')
            ->pluck('media_count', 'tag_id');

        return Tag::query()
            ->join('tag_categories', 'tag_categories.id', '=', 'tags.category_id')
            ->whereIn('tag_categories.key', $categories)
            ->whereIn('tags.id', $counts->keys())
            ->orderBy('tags.label_en')
            ->select(['tags.*', 'tag_categories.key as category_key'])
            ->get()
            ->each(fn (Tag $tag) => $tag->setAttribute('media_count', (int) $counts[$tag->id]))
            ->toBase()
            ->groupBy('category_key');
    }
}
