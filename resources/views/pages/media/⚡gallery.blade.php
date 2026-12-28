<?php

use App\Jobs\TagMedia;
use App\Models\Folder;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Services\Media\MediaFilterQuery;
use App\Services\Tagging\ManualTagService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Gallery')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    #[Url(except: '')]
    public string $folderId = '';

    #[Url(except: '')]
    public string $program = '';

    #[Url(except: '')]
    public string $categoryTag = '';

    #[Url(except: '')]
    public string $eventTag = '';

    #[Url(except: '')]
    public string $peopleTag = '';

    #[Url(except: '')]
    public string $activityTag = '';

    #[Url(except: '')]
    public string $environmentTag = '';

    #[Url(except: '')]
    public string $compositionTag = '';

    #[Url(except: '')]
    public string $locationTag = '';

    #[Url(except: '')]
    public string $marketingThemesTag = '';

    #[Url(except: 'image')]
    public string $mediaType = 'image';

    #[Url(except: '')]
    public string $tagStatus = '';

    public int $perPage = 24;

    #[Url(as: 'media', except: null)]
    public ?int $selectedMediaId = null;

    public bool $showDetail = false;

    public bool $retagQueued = false;

    public bool $showAiRaw = false;

    /** @var list<int> */
    public array $selectedIds = [];

    public string $bulkTagId = '';

    public string $addTagId = '';

    public bool $showNewTag = false;

    public string $newTagCategoryId = '';

    public string $newTagLabelEn = '';

    public string $newTagLabelHe = '';

    public function mount(): void
    {
        // Old bookmarks may carry a status that no longer exists.
        if (! in_array($this->tagStatus, MediaFilterQuery::TAG_STATUSES, true)) {
            $this->tagStatus = '';
        }

        if ($this->selectedMediaId !== null) {
            $this->showDetail = true;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedFolderId(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedProgram(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedCategoryTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedEventTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedPeopleTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedActivityTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedEnvironmentTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedCompositionTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedLocationTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedMarketingThemesTag(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedMediaType(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function updatedTagStatus(): void
    {
        $this->resetPage();
        $this->perPage = 24;
    }

    public function clearFolderFilter(): void
    {
        $this->folderId = '';
        $this->resetPage();
        $this->perPage = 24;
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search', 'dateFrom', 'dateTo', 'folderId', 'program', 'categoryTag', 'eventTag',
            'peopleTag', 'activityTag', 'environmentTag', 'compositionTag', 'locationTag',
            'marketingThemesTag', 'mediaType', 'tagStatus',
        ]);
        $this->resetPage();
        $this->perPage = 24;
    }

    public function loadMore(): void
    {
        $this->perPage += 24;
    }

    public function openMedia(int $mediaId): void
    {
        $this->selectedMediaId = $mediaId;
        $this->addTagId = '';
        $this->cancelNewTag();
        $this->retagQueued = false;
        $this->showAiRaw = false;
        $this->showDetail = true;
    }

    public function closeMedia(): void
    {
        $this->selectedMediaId = null;
        $this->showDetail = false;
        $this->cancelNewTag();
        $this->retagQueued = false;
        $this->showAiRaw = false;
    }

    public function updatedShowDetail(bool $value): void
    {
        if (! $value) {
            $this->selectedMediaId = null;
            $this->cancelNewTag();
            $this->retagQueued = false;
            $this->showAiRaw = false;
        }
    }

    public function toggleSelect(int $mediaId): void
    {
        if (in_array($mediaId, $this->selectedIds, true)) {
            $this->selectedIds = array_values(array_filter(
                $this->selectedIds,
                fn (int $id): bool => $id !== $mediaId,
            ));

            return;
        }

        $this->selectedIds[] = $mediaId;
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
        $this->bulkTagId = '';
    }

    public function confirmTag(int $mediaTagId, ManualTagService $manualTags): void
    {
        $mediaTag = MediaTag::query()->findOrFail($mediaTagId);
        $manualTags->confirm($mediaTag, Auth::user());
        Flux::toast(variant: 'success', text: __('Tag confirmed.'));
    }

    public function rejectTag(int $mediaTagId, ManualTagService $manualTags): void
    {
        $mediaTag = MediaTag::query()->findOrFail($mediaTagId);
        $manualTags->reject($mediaTag, Auth::user());
        Flux::toast(variant: 'success', text: __('Tag rejected.'));
    }

    public function addTagToSelectedMedia(ManualTagService $manualTags): void
    {
        if ($this->selectedMediaId === null || $this->addTagId === '') {
            return;
        }

        $media = Media::query()->findOrFail($this->selectedMediaId);
        $tag = Tag::query()->findOrFail((int) $this->addTagId);
        $manualTags->add($media, $tag, Auth::user());
        $this->addTagId = '';
        Flux::toast(variant: 'success', text: __('Tag added.'));
    }

    public function startNewTag(): void
    {
        $this->showNewTag = true;
    }

    public function cancelNewTag(): void
    {
        $this->reset(['showNewTag', 'newTagCategoryId', 'newTagLabelEn', 'newTagLabelHe']);
        $this->resetValidation(['newTagCategoryId', 'newTagLabelEn', 'newTagLabelHe']);
    }

    public function createTagForSelectedMedia(ManualTagService $manualTags): void
    {
        if ($this->selectedMediaId === null) {
            return;
        }

        $validated = $this->validate([
            'newTagCategoryId' => ['required', 'exists:tag_categories,id'],
            'newTagLabelEn' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, \Closure $fail): void {
                if (ManualTagService::valueFor((string) $value) === '') {
                    $fail(__('Use at least one letter or number.'));
                }
            }],
            'newTagLabelHe' => ['required', 'string', 'max:100'],
        ], [
            'newTagCategoryId.required' => __('Choose a tag field.'),
        ], attributes: [
            'newTagCategoryId' => __('tag field'),
            'newTagLabelEn' => __('English label'),
            'newTagLabelHe' => __('Hebrew label'),
        ]);

        $media = Media::query()->findOrFail($this->selectedMediaId);
        $category = TagCategory::query()->findOrFail((int) $validated['newTagCategoryId']);

        $tag = $manualTags->createAndAdd(
            $media,
            $category,
            $validated['newTagLabelEn'],
            $validated['newTagLabelHe'],
            Auth::user(),
        );

        $this->cancelNewTag();
        unset($this->allTags, $this->tagChoices, $this->selectedMedia, $this->tagOptions, $this->mediaItems, $this->tagStatusCounts);

        $name = $category->label_en.': '.$tag->label_en;

        Flux::toast(variant: 'success', text: match (true) {
            ! $tag->wasRecentlyCreated => __(':tag already existed and was added to this photo.', ['tag' => $name]),
            $category->ai_enabled => __(':tag created and added. AI can use it from the next tagging run.', ['tag' => $name]),
            default => __(':tag created and added.', ['tag' => $name]),
        });
    }

    public function confirmAllSuggested(ManualTagService $manualTags): void
    {
        if ($this->selectedMediaId === null) {
            return;
        }

        $media = Media::query()->findOrFail($this->selectedMediaId);
        $count = $manualTags->confirmAllSuggested($media, Auth::user());
        Flux::toast(variant: 'success', text: __(':count suggestions confirmed.', ['count' => $count]));
    }

    public function retagSelected(): void
    {
        if ($this->selectedMediaId === null) {
            return;
        }

        $media = Media::query()->findOrFail($this->selectedMediaId);

        if (! $media->isImage()) {
            Flux::toast(variant: 'danger', text: __('Only photos can be AI-tagged.'));

            return;
        }

        TagMedia::dispatch($media->id);
        $this->retagQueued = true;
        Flux::toast(variant: 'success', text: __('Re-tag queued. Run the queue worker if tags do not update.'));
    }

    public function toggleAiRaw(): void
    {
        $this->showAiRaw = ! $this->showAiRaw;
    }

    public function applyBulkTag(ManualTagService $manualTags): void
    {
        if ($this->bulkTagId === '' || $this->selectedIds === []) {
            return;
        }

        $tag = Tag::query()->findOrFail((int) $this->bulkTagId);
        $count = $manualTags->bulkAdd($this->selectedIds, $tag, Auth::user());
        $this->clearSelection();
        Flux::toast(variant: 'success', text: __(':count photos tagged.', ['count' => $count]));
    }

    #[Computed]
    public function mediaItems()
    {
        return app(MediaFilterQuery::class)->build($this->filters())->paginate($this->perPage);
    }

    /**
     * @return array<string, string>
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'folder_id' => $this->folderId,
            'program' => $this->program,
            'category_tag' => $this->categoryTag,
            'event_tag' => $this->eventTag,
            'people_tag' => $this->peopleTag,
            'activity_tag' => $this->activityTag,
            'environment_tag' => $this->environmentTag,
            'composition_tag' => $this->compositionTag,
            'location_tag' => $this->locationTag,
            'marketing_themes_tag' => $this->marketingThemesTag,
            'media_type' => $this->mediaType,
            'tag_status' => $this->tagStatus,
        ];
    }

    #[Computed]
    public function selectedMedia(): ?Media
    {
        if ($this->selectedMediaId === null) {
            return null;
        }

        return Media::query()
            ->with([
                'folder',
                'mediaTags.tag.category',
                'tagRuns' => fn ($q) => $q->latest()->limit(1),
            ])
            ->find($this->selectedMediaId);
    }

    #[Computed]
    public function currentPromptVersion(): string
    {
        return (string) config('media.ai.prompt_version');
    }

    #[Computed]
    public function folders()
    {
        $counts = app(MediaFilterQuery::class)->folderCounts($this->filters());

        return Folder::query()
            ->whereIn('id', $counts->keys())
            ->when($this->folderId !== '', fn ($query) => $query->orWhere('id', (int) $this->folderId))
            ->orderBy('path')
            ->get(['id', 'name', 'path'])
            ->each(fn (Folder $folder) => $folder->setAttribute('media_count', $counts->get($folder->id, 0)));
    }

    #[Computed]
    public function activeFolder(): ?Folder
    {
        if ($this->folderId === '') {
            return null;
        }

        return Folder::query()->find((int) $this->folderId);
    }

    /**
     * Options that still return media with the other active filters applied.
     */
    #[Computed]
    public function tagOptions()
    {
        return app(MediaFilterQuery::class)->tagOptions($this->filters());
    }

    #[Computed]
    public function mediaTypeCounts(): array
    {
        return app(MediaFilterQuery::class)->mediaTypeCounts($this->filters());
    }

    #[Computed]
    public function tagStatusCounts(): array
    {
        return app(MediaFilterQuery::class)->tagStatusCounts($this->filters());
    }

    /**
     * Tag categories filled in by AI photo tagging rather than from Drive folders.
     *
     * @return list<string>
     */
    #[Computed]
    public function aiCategoryKeys(): array
    {
        return TagCategory::query()->where('ai_enabled', true)->pluck('key')->all();
    }

    /**
     * @return array{tagged: int, total: int}
     */
    #[Computed]
    public function aiCoverage(): array
    {
        $photos = Media::query()
            ->where('status', Media::STATUS_ACTIVE)
            ->where('mime_type', 'like', 'image/%');

        return [
            'tagged' => (clone $photos)->whereNotNull('prompt_version')->count(),
            'total' => $photos->count(),
        ];
    }

    /**
     * Every tag, split under the same two headings as the filters.
     */
    #[Computed]
    public function tagChoices()
    {
        [$aiTags, $categoryTags] = $this->allTags
            ->sortBy(fn (Tag $tag): string => $tag->category->label_en.'|'.$tag->label_en)
            ->partition(fn (Tag $tag): bool => $tag->category->ai_enabled);

        return collect([
            __('AI tags') => $aiTags,
            __('Folder tags') => $categoryTags,
        ]);
    }

    #[Computed]
    public function tagFieldChoices()
    {
        [$aiFields, $folderFields] = TagCategory::query()
            ->orderBy('label_en')
            ->get()
            ->partition(fn (TagCategory $category): bool => $category->ai_enabled);

        return collect([
            __('AI tags') => $aiFields,
            __('Folder tags') => $folderFields,
        ]);
    }

    #[Computed]
    public function allTags()
    {
        return Tag::query()->with('category')->orderBy('label_en')->get();
    }
}; ?>

<div class="flex flex-col gap-4 lg:flex-row">
    <aside class="w-full shrink-0 space-y-4 lg:w-72">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">{{ __('Filters') }}</flux:heading>
            <flux:button size="sm" variant="ghost" wire:click="clearFilters">{{ __('Clear') }}</flux:button>
        </div>

        <flux:input wire:model.live.debounce.400ms="search" :label="__('Search')" placeholder="{{ __('Caption, filename, tags…') }}" />

        @php($tagFilters = collect([
            'program' => ['program', __('Program')],
            'categoryTag' => ['category', __('Category')],
            'eventTag' => ['event', __('Event')],
            'locationTag' => ['location', __('Location')],
            'peopleTag' => ['people', __('People')],
            'activityTag' => ['activity', __('Activity')],
            'environmentTag' => ['environment', __('Environment')],
            'compositionTag' => ['composition', __('Composition')],
            'marketingThemesTag' => ['marketing_themes', __('Marketing themes')],
        ])->filter(fn (array $filter, string $property): bool => $this->tagOptions->has($filter[0]) || $this->{$property} !== ''))
        @php([$aiFilters, $folderFilters] = $tagFilters->partition(fn (array $filter): bool => in_array($filter[0], $this->aiCategoryKeys, true))->all())

        @foreach (['folder' => $folderFilters, 'ai' => $aiFilters] as $group => $groupFilters)
            @if ($groupFilters->isNotEmpty())
                <div
                    wire:key="filter-group-{{ $group }}"
                    @class([
                        'space-y-4',
                        'rounded-lg border border-violet-300 bg-violet-50 p-3 dark:border-violet-700 dark:bg-violet-950/40' => $group === 'ai',
                    ])
                    role="group"
                    aria-labelledby="{{ $group === 'ai' ? 'ai-filters-heading' : 'category-filters-heading' }}"
                >
                    @if ($group === 'ai')
                        <div>
                            <div id="ai-filters-heading" class="flex items-center gap-1.5 text-sm font-semibold text-violet-800 dark:text-violet-200">
                                <flux:icon.sparkles variant="micro" />
                                {{ __('AI tags') }}
                            </div>
                            <p class="mt-1 text-xs text-violet-800 dark:text-violet-300">
                                {{ __('Guessed from the image. AI has tagged :tagged of :total photos, so these filters leave out the rest.', [
                                    'tagged' => number_format($this->aiCoverage['tagged']),
                                    'total' => number_format($this->aiCoverage['total']),
                                ]) }}
                            </p>
                        </div>
                    @else
                        <div>
                            <div id="category-filters-heading" class="text-sm font-semibold">{{ __('Folder tags') }}</div>
                            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ __('From Drive folders.') }}</p>
                        </div>
                    @endif

                    @foreach ($groupFilters as $property => [$categoryKey, $label])
                        @php($categoryTags = $this->tagOptions->get($categoryKey, collect()))
                        @php($selectedValue = $this->{$property})
                        <flux:select wire:key="filter-{{ $property }}" wire:model.live="{{ $property }}" :label="$label">
                            <flux:select.option value="">{{ __('Any') }}</flux:select.option>
                            @if ($selectedValue !== '' && ! $categoryTags->contains('value', $selectedValue))
                                <flux:select.option wire:key="{{ $property }}-{{ $selectedValue }}" value="{{ $selectedValue }}">
                                    {{ $this->allTags->first(fn ($tag) => $tag->value === $selectedValue && $tag->category->key === $categoryKey)?->label_en ?? $selectedValue }} (0)
                                </flux:select.option>
                            @endif
                            @foreach ($categoryTags as $tag)
                                <flux:select.option wire:key="{{ $property }}-{{ $tag->value }}" value="{{ $tag->value }}">{{ $tag->label_en }} ({{ $tag->media_count }})</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endforeach
                </div>
            @endif
        @endforeach

        <div class="grid grid-cols-2 gap-3">
            <flux:input type="date" wire:model.live="dateFrom" :label="__('From')" />
            <flux:input type="date" wire:model.live="dateTo" :label="__('To')" />
        </div>

        <flux:select wire:model.live="tagStatus" :label="__('Tag status')">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            @foreach ([
                'ai_guess' => \App\Enums\TagState::AiGuess->label(),
                'ai_unsure' => \App\Enums\TagState::AiUnsure->label(),
                'checked' => \App\Enums\TagState::Checked->label(),
                'untagged' => __('Untagged'),
                'stale' => __('Outdated / untagged AI'),
            ] as $statusValue => $statusLabel)
                @if ($this->tagStatusCounts[$statusValue] > 0 || $tagStatus === $statusValue)
                    <flux:select.option wire:key="tagStatus-{{ $statusValue }}" value="{{ $statusValue }}">{{ $statusLabel }} ({{ $this->tagStatusCounts[$statusValue] }})</flux:select.option>
                @endif
            @endforeach
        </flux:select>

        <details class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" @if ($folderId !== '') open @endif>
            <summary class="cursor-pointer text-sm font-medium text-zinc-600 dark:text-zinc-300">
                {{ __('More / Drive folder') }}
            </summary>
            <div class="mt-3">
                <flux:select wire:model.live="folderId" :label="__('Drive folder')">
                    <flux:select.option value="">{{ __('Any folder') }}</flux:select.option>
                    @foreach ($this->folders as $folder)
                        <flux:select.option wire:key="folder-{{ $folder->id }}" value="{{ $folder->id }}">{{ $folder->path ?? $folder->name }} ({{ $folder->media_count }})</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </details>
    </aside>

    <div class="min-w-0 flex-1 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-4">
                <div>
                    <flux:heading size="xl">{{ __('Gallery') }}</flux:heading>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <flux:text>{{ __(':count items', ['count' => $this->mediaItems->total()]) }}</flux:text>
                        @if ($this->activeFolder)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                {{ __('Folder') }}: {{ $this->activeFolder->path ?? $this->activeFolder->name }}
                                <button type="button" wire:click="clearFolderFilter" class="text-zinc-500 hover:text-zinc-900 dark:hover:text-white" aria-label="{{ __('Clear folder filter') }}">
                                    ×
                                </button>
                            </span>
                        @endif
                    </div>
                </div>

                <div class="inline-flex rounded-lg border border-zinc-200 bg-zinc-100 p-0.5 dark:border-zinc-700 dark:bg-zinc-900" role="group" aria-label="{{ __('Media type') }}">
                    @foreach ([
                        'image' => __('Photos'),
                        'video' => __('Videos'),
                        '' => __('All'),
                    ] as $typeValue => $typeLabel)
                        @php($typeIsEmpty = $typeValue !== '' && $typeValue !== $mediaType && $this->mediaTypeCounts[$typeValue] === 0)
                        <button
                            type="button"
                            @disabled($typeIsEmpty)
                            @if ($typeIsEmpty) title="{{ __('Nothing here with the current filters') }}" @endif
                            wire:click="$set('mediaType', '{{ $typeValue }}')"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-medium transition',
                                'disabled:cursor-not-allowed disabled:opacity-40',
                                'bg-white text-zinc-900 shadow-xs dark:bg-zinc-800 dark:text-white' => $mediaType === $typeValue,
                                'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $mediaType !== $typeValue,
                            ])
                        >
                            {{ $typeLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if (count($selectedIds) > 0)
                <div class="flex flex-wrap items-end gap-2 rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:text>{{ __(':count selected', ['count' => count($selectedIds)]) }}</flux:text>
                    <flux:select wire:model="bulkTagId" class="min-w-48">
                        <flux:select.option value="">{{ __('Choose tag…') }}</flux:select.option>
                        @foreach ($this->tagChoices as $groupLabel => $groupTags)
                            <optgroup label="{{ $groupLabel }}">
                                @foreach ($groupTags as $tag)
                                    <flux:select.option value="{{ $tag->id }}">{{ $tag->category->label_en }}: {{ $tag->label_en }}</flux:select.option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </flux:select>
                    <flux:button variant="primary" wire:click="applyBulkTag">{{ __('Apply tag') }}</flux:button>
                    <flux:button variant="ghost" wire:click="clearSelection">{{ __('Clear') }}</flux:button>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            @forelse ($this->mediaItems as $item)
                <div
                    wire:key="media-{{ $item->id }}"
                    class="group relative overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 {{ in_array($item->id, $selectedIds, true) ? 'ring-2 ring-accent' : '' }}"
                >
                    <button
                        type="button"
                        class="absolute start-2 top-2 z-10 rounded bg-white/90 px-2 py-1 text-xs font-medium shadow dark:bg-zinc-900/90"
                        wire:click.stop="toggleSelect({{ $item->id }})"
                    >
                        {{ in_array($item->id, $selectedIds, true) ? __('Selected') : __('Select') }}
                    </button>

                    <button type="button" class="block w-full text-start" wire:click="openMedia({{ $item->id }})">
                        <div class="relative aspect-square overflow-hidden bg-zinc-200 dark:bg-zinc-800">
                            @if ($item->thumb_path)
                                <img
                                    src="{{ route('media.thumbnail', $item) }}"
                                    alt="{{ $item->name }}"
                                    class="size-full object-cover transition group-hover:scale-[1.02]"
                                    loading="lazy"
                                />
                            @else
                                <div class="flex size-full items-center justify-center text-sm text-zinc-500">
                                    {{ $item->isVideo() ? __('Video') : __('No thumb') }}
                                </div>
                            @endif
                            @if ($item->isVideo())
                                <span class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                    <span class="flex size-10 items-center justify-center rounded-full bg-black/60 text-white shadow">
                                        <svg viewBox="0 0 24 24" class="ms-0.5 size-5 fill-current" aria-hidden="true">
                                            <path d="M8 5.14v13.72L19 12 8 5.14z" />
                                        </svg>
                                    </span>
                                </span>
                            @endif
                        </div>
                        <div class="space-y-1.5 p-3">
                            <div class="truncate text-sm font-medium">{{ $item->name }}</div>
                            <div class="truncate text-xs text-zinc-500">
                                {{ $item->takenAtLabel() ?? __('No date') }}
                            </div>
                            @php($cardTags = $item->mediaTags->filter(fn ($mt) => in_array($mt->status, [\App\Models\MediaTag::STATUS_CONFIRMED, \App\Models\MediaTag::STATUS_SUGGESTED], true) && in_array($mt->tag?->category?->key, ['program', 'category', 'event', 'location'], true)))
                            @if ($cardTags->isNotEmpty())
                                <div class="flex flex-wrap gap-1 pt-0.5">
                                    @foreach ($cardTags->take(3) as $cardTag)
                                        <span class="inline-block rounded bg-zinc-200/80 px-1.5 py-0.5 text-[11px] font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                            {{ $cardTag->tag->label_en }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </button>
                </div>
            @empty
                <div class="col-span-full rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600">
                    <flux:heading size="lg">{{ __('No media matched') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Try a different search or date range, or clear the filters.') }}</flux:text>
                    <flux:button class="mt-4" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                </div>
            @endforelse
        </div>

        @if ($this->mediaItems->hasMorePages())
            <div
                x-data
                x-intersect.margin.200px="$wire.loadMore()"
                class="flex justify-center py-6"
            >
                <flux:text>{{ __('Loading more…') }}</flux:text>
            </div>
        @endif
    </div>

    <flux:modal wire:model="showDetail" class="max-w-5xl">
        @if ($this->selectedMedia)
            @php($media = $this->selectedMedia)
            <div class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <flux:heading size="lg">{{ $media->name }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ $media->taken_at_source === Media::TAKEN_AT_CAMERA ? $media->taken_at?->toDayDateTimeString() : ($media->takenAtLabel() ?? __('Unknown date')) }}
                            @if ($media->takenAtSourceLabel())
                                ({{ __($media->takenAtSourceLabel()) }})
                            @endif
                        </flux:text>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($media->isImage())
                            <flux:button
                                variant="primary"
                                wire:click="retagSelected"
                                wire:loading.attr="disabled"
                                :disabled="$retagQueued"
                                icon="arrow-path"
                            >
                                {{ $retagQueued ? __('Re-tag queued') : __('Re-tag') }}
                            </flux:button>
                        @endif
                        @if ($media->web_view_link)
                            <flux:button href="{{ $media->web_view_link }}" target="_blank" icon="arrow-top-right-on-square">
                                {{ __('Open in Drive') }}
                            </flux:button>
                        @endif
                        <flux:button href="{{ route('media.download', $media) }}" icon="arrow-down-tray">
                            {{ __('Download') }}
                        </flux:button>
                    </div>
                </div>

                @php($latestRun = $media->tagRuns->first())
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500">
                    <span>
                        {{ __('Prompt') }}:
                        {{ $media->prompt_version ?? __('none') }}
                        @if (($media->prompt_version ?? null) !== $this->currentPromptVersion)
                            <span class="text-amber-600 dark:text-amber-400">({{ __('current') }}: {{ $this->currentPromptVersion }})</span>
                        @endif
                    </span>
                    @if ($latestRun)
                        <span>{{ __('Model') }}: {{ $latestRun->model }} · {{ $latestRun->status }}</span>
                    @endif
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-900">
                        @if ($media->isVideo())
                            <div wire:ignore wire:key="player-{{ $media->id }}">
                                @if ($media->isBrowserPlayable())
                                    <video
                                        class="max-h-[28rem] w-full bg-black"
                                        controls
                                        playsinline
                                        preload="metadata"
                                        @if ($media->thumb_path) poster="{{ route('media.thumbnail', $media) }}" @endif
                                    >
                                        <source src="{{ route('media.stream', $media) }}" type="{{ $media->mime_type }}">
                                    </video>
                                @elseif ($media->thumb_path)
                                    <img src="{{ route('media.thumbnail', $media) }}" alt="{{ $media->name }}" class="max-h-[28rem] w-full object-contain" />
                                    <p class="p-3 text-sm text-zinc-500">{{ __('This format cannot play in the browser. Download it or open it in Drive.') }}</p>
                                @else
                                    <div class="flex aspect-video items-center justify-center p-4 text-center text-zinc-500">
                                        {{ __('This format cannot play in the browser. Download it or open it in Drive.') }}
                                    </div>
                                @endif
                            </div>
                        @elseif ($media->thumb_path)
                            <img src="{{ route('media.thumbnail', $media) }}" alt="{{ $media->name }}" class="max-h-[28rem] w-full object-contain" />
                        @else
                            <div class="flex aspect-video items-center justify-center text-zinc-500">{{ __('No preview') }}</div>
                        @endif
                    </div>

                    <div class="space-y-4">
                        @php([$aiTags, $categoryTags] = $media->mediaTags->sortBy(fn ($t) => $t->tag->category->key.'-'.$t->tag->label_en)->partition(fn ($t) => $t->tag->category->ai_enabled)->all())

                        <div class="rounded-lg border border-violet-300 bg-violet-50 p-3 dark:border-violet-700 dark:bg-violet-950/40">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 text-sm font-semibold text-violet-800 dark:text-violet-200">
                                    <flux:icon.sparkles variant="micro" />
                                    {{ __('AI tags') }}
                                </div>
                                @if ($aiTags->contains(fn ($t) => $t->state() === \App\Enums\TagState::AiUnsure))
                                    <flux:button size="sm" variant="ghost" wire:click="confirmAllSuggested">
                                        {{ __('Confirm all unsure') }}
                                    </flux:button>
                                @endif
                            </div>
                            <div class="mt-2 space-y-2">
                                @forelse ($aiTags as $mediaTag)
                                    @include('pages.media.partials.tag-row')
                                @empty
                                    <p class="text-sm text-violet-800 dark:text-violet-300">{{ __('No AI tags yet.') }}</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="flex items-end gap-2">
                            <flux:select wire:model="addTagId" :label="__('Add tag')" class="flex-1">
                                <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                                @foreach ($this->tagChoices as $groupLabel => $groupTags)
                                    <optgroup label="{{ $groupLabel }}">
                                        @foreach ($groupTags as $tag)
                                            <flux:select.option value="{{ $tag->id }}">{{ $tag->category->label_en }}: {{ $tag->label_en }}</flux:select.option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </flux:select>
                            <flux:button variant="primary" wire:click="addTagToSelectedMedia">{{ __('Add') }}</flux:button>
                        </div>

                        @if ($showNewTag)
                            <form wire:submit="createTagForSelectedMedia" class="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <div>
                                    <flux:heading size="sm">{{ __('New tag value') }}</flux:heading>
                                    <p class="mt-1 text-xs text-zinc-500">{{ __('Adds a new option to an existing tag field and tags this photo with it.') }}</p>
                                </div>
                                <flux:select wire:model="newTagCategoryId" :label="__('Tag field')">
                                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                                    @foreach ($this->tagFieldChoices as $groupLabel => $groupFields)
                                        <optgroup label="{{ $groupLabel }}">
                                            @foreach ($groupFields as $field)
                                                <flux:select.option value="{{ $field->id }}">{{ $field->label_en }}</flux:select.option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </flux:select>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <flux:input wire:model="newTagLabelEn" :label="__('Label (EN)')" placeholder="Zoom" />
                                    <flux:input wire:model="newTagLabelHe" :label="__('Label (HE)')" placeholder="זום" dir="rtl" />
                                </div>
                                <div class="flex gap-2">
                                    <flux:button type="submit" size="sm" variant="primary">{{ __('Create and add') }}</flux:button>
                                    <flux:button type="button" size="sm" variant="ghost" wire:click="cancelNewTag">{{ __('Cancel') }}</flux:button>
                                </div>
                            </form>
                        @else
                            <div class="-mt-2">
                                <flux:button size="sm" variant="ghost" icon="plus" wire:click="startNewTag">{{ __('Create a new tag value') }}</flux:button>
                            </div>
                        @endif

                        @if ($media->caption)
                            <div>
                                <flux:heading size="sm">{{ __('Caption') }}</flux:heading>
                                <flux:text class="mt-1 whitespace-pre-wrap">{{ $media->caption }}</flux:text>
                            </div>
                        @endif

                        <details wire:key="folder-details-{{ $media->id }}" wire:ignore.self class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <summary class="cursor-pointer text-sm font-medium text-zinc-600 dark:text-zinc-300">
                                {{ __('Folder details') }}
                            </summary>
                            <div class="mt-3 space-y-3">
                                @if ($media->folder)
                                    <p class="break-words text-xs text-zinc-500">{{ $media->folder->path ?? $media->folder->name }}</p>
                                @endif
                                <div class="space-y-2">
                                    @forelse ($categoryTags as $mediaTag)
                                        @include('pages.media.partials.tag-row')
                                    @empty
                                        <flux:text>{{ __('No program, event or location yet.') }}</flux:text>
                                    @endforelse
                                </div>
                            </div>
                        </details>

                        @if ($media->ai_raw)
                            <div>
                                <flux:button size="sm" variant="ghost" wire:click="toggleAiRaw">
                                    {{ $showAiRaw ? __('Hide AI raw JSON') : __('Show AI raw JSON') }}
                                </flux:button>
                                @if ($showAiRaw)
                                    <pre class="mt-2 max-h-64 overflow-auto rounded-lg bg-zinc-950 p-3 text-xs text-zinc-100">{{ json_encode($media->ai_raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
