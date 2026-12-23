<?php

use App\Models\Folder;
use App\Models\Media;
use App\Models\Tag;
use App\Services\Media\FolderIntakeService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Folder intake')] class extends Component {
    use WithPagination;

    #[Url(as: 'folder', except: null)]
    public ?int $selectedFolderId = null;

    public string $year = '';

    public string $program = '';

    public string $category = '';

    public string $place = '';

    public function mount(): void
    {
        if ($this->selectedFolderId !== null) {
            $this->loadFolderForm($this->selectedFolderId);
        }
    }

    public function selectFolder(int $folderId): void
    {
        $this->selectedFolderId = $folderId;
        $this->loadFolderForm($folderId);
    }

    public function updatedSelectedFolderId(?int $value): void
    {
        if ($value !== null) {
            $this->loadFolderForm($value);
        }
    }

    public function confirmIntake(FolderIntakeService $intake): void
    {
        if ($this->selectedFolderId === null) {
            return;
        }

        $folder = Folder::query()->findOrFail($this->selectedFolderId);

        $this->validate([
            'program' => ['nullable', 'required_without:category', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'place' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ], [
            'program.required_without' => __('Choose a program or a category.'),
        ]);

        try {
            $result = $intake->approveAndStartTagging($folder, Auth::user(), [
                'year' => $this->year !== '' ? $this->year : null,
                'program' => $this->program,
                'category' => $this->category,
                'place' => $this->place,
            ]);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        unset($this->pendingFolders, $this->selectedFolder);
        $this->selectedFolderId = null;
        $this->reset(['year', 'program', 'category', 'place']);

        Flux::toast(
            variant: 'success',
            text: __('Intake confirmed. Queued :jobs AI tagging job(s).', ['jobs' => $result['tagged_jobs']]),
        );
    }

    private function loadFolderForm(int $folderId): void
    {
        $folder = Folder::query()->find($folderId);
        if ($folder === null) {
            return;
        }

        $this->year = $folder->year !== null ? (string) $folder->year : '';
        $this->program = (string) ($folder->program ?? '');
        $this->category = (string) ($folder->category ?? '');
        $this->place = (string) ($folder->place ?? '');
    }

    #[Computed]
    public function pendingFolders()
    {
        return Folder::query()
            ->intakePending()
            ->whereHas('media', fn ($q) => $q->where('status', Media::STATUS_ACTIVE))
            ->withCount([
                'media as active_media_count' => fn ($q) => $q->where('status', Media::STATUS_ACTIVE),
                'media as untagged_image_count' => fn ($q) => $q
                    ->where('status', Media::STATUS_ACTIVE)
                    ->where('mime_type', 'like', 'image/%')
                    ->where(function ($inner): void {
                        $inner->whereNull('prompt_version')->orWhereNull('caption');
                    }),
            ])
            ->orderByDesc('updated_at')
            ->paginate(20);
    }

    #[Computed]
    public function selectedFolder(): ?Folder
    {
        if ($this->selectedFolderId === null) {
            return null;
        }

        return Folder::query()
            ->withCount([
                'media as active_media_count' => fn ($q) => $q->where('status', Media::STATUS_ACTIVE),
            ])
            ->find($this->selectedFolderId);
    }

    #[Computed]
    public function programOptions()
    {
        return Tag::query()
            ->whereHas('category', fn ($q) => $q->where('key', 'program'))
            ->orderBy('label_en')
            ->get();
    }

    #[Computed]
    public function categoryOptions()
    {
        return Tag::query()
            ->whereHas('category', fn ($q) => $q->where('key', 'category'))
            ->orderBy('label_en')
            ->get();
    }

    #[Computed]
    public function placeOptions()
    {
        return Tag::query()
            ->whereHas('category', fn ($q) => $q->where('key', 'location'))
            ->orderBy('label_en')
            ->get();
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl">{{ __('Folder intake') }}</flux:heading>
        <flux:text class="mt-1">
            {{ __('Confirm the program or category before AI tagging. Staff upload → sync indexes files → you start ingestion here.') }}
        </flux:text>
    </div>

    <section class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="sm">{{ __('PM checklist') }}</flux:heading>
        <ol class="mt-2 list-decimal space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
            <li>{{ __('Pick a pending folder (email links land here).') }}</li>
            <li>{{ __('Confirm or fix year, program or category, and location if there is one — these become free folder tags on every photo.') }}</li>
            <li>{{ __('Click Confirm intake & start AI tagging.') }}</li>
            <li>{{ __('Later: review AI suggestions under Review; put new Drive folders under program or category → year → event.') }}</li>
        </ol>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="space-y-3">
            <flux:heading size="lg">{{ __('Pending folders') }}</flux:heading>

            <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 dark:bg-zinc-900">
                        <tr>
                            <th class="px-4 py-3 text-start font-medium">{{ __('Folder') }}</th>
                            <th class="px-4 py-3 text-start font-medium">{{ __('Files') }}</th>
                            <th class="px-4 py-3 text-end font-medium">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse ($this->pendingFolders as $folder)
                            <tr wire:key="intake-folder-{{ $folder->id }}" @class(['bg-accent/5' => $selectedFolderId === $folder->id])>
                                <td class="px-4 py-3">
                                    <div class="font-medium">{{ $folder->path ?? $folder->name }}</div>
                                    <div class="text-xs text-zinc-500">
                                        {{ $folder->year ?? '—' }}
                                        · {{ collect([$folder->program, $folder->category])->filter()->join(' · ') ?: __('no program or category') }}
                                        · {{ $folder->place ?: __('no place') }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ $folder->active_media_count }}
                                    <span class="text-xs text-zinc-500">({{ $folder->untagged_image_count }} {{ __('untagged') }})</span>
                                </td>
                                <td class="px-4 py-3 text-end">
                                    <flux:button size="sm" variant="primary" wire:click="selectFolder({{ $folder->id }})">
                                        {{ __('Open') }}
                                    </flux:button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-zinc-500">
                                    {{ __('No folders waiting for intake.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>{{ $this->pendingFolders->links() }}</div>
        </section>

        <section class="space-y-4">
            <flux:heading size="lg">{{ __('Confirm metadata') }}</flux:heading>

            @if ($this->selectedFolder)
                @php($folder = $this->selectedFolder)
                <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div>
                        <flux:heading size="sm">{{ $folder->path ?? $folder->name }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ __(':count files indexed', ['count' => $folder->active_media_count]) }}
                            ·
                            <a href="{{ route('gallery', ['folderId' => $folder->id]) }}" class="underline" wire:navigate>
                                {{ __('Open in gallery') }}
                            </a>
                        </flux:text>
                    </div>

                    <flux:input type="number" wire:model="year" :label="__('Year')" placeholder="2026" />

                    <flux:select wire:model="program" :label="__('Program')" :description="__('Choose a program, a category, or both.')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($this->programOptions as $tag)
                            <flux:select.option value="{{ $tag->label_en }}">{{ $tag->label_en }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="category" :label="__('Category')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($this->categoryOptions as $tag)
                            <flux:select.option value="{{ $tag->label_en }}">{{ $tag->label_en }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="place" :label="__('Location (optional)')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($this->placeOptions as $tag)
                            <flux:select.option value="{{ $tag->label_en }}">{{ $tag->label_en }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:button variant="primary" wire:click="confirmIntake" wire:loading.attr="disabled">
                        {{ __('Confirm intake & start AI tagging') }}
                    </flux:button>
                </div>
            @else
                <flux:text>{{ __('Select a pending folder to confirm metadata and start tagging.') }}</flux:text>
            @endif
        </section>
    </div>
</div>
