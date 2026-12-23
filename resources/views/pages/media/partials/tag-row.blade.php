@php($state = $mediaTag->state())
@php($isAiTag = $mediaTag->tag->category->ai_enabled)
<div
    wire:key="tag-{{ $mediaTag->id }}"
    @class([
        'flex items-center justify-between gap-2 rounded-lg border bg-white px-3 py-2 dark:bg-zinc-900',
        'border-violet-200 dark:border-violet-800' => $isAiTag,
        'border-zinc-200 dark:border-zinc-700' => ! $isAiTag,
    ])
>
    <div>
        <div @class(['text-sm font-medium', 'line-through opacity-60' => $state === \App\Enums\TagState::Rejected])>
            {{ $mediaTag->tag->category->label_en }}:
            {{ $mediaTag->tag->label_en }}
        </div>
        <div @class([
            'flex items-center gap-1 text-xs',
            'text-green-700 dark:text-green-400' => $state === \App\Enums\TagState::Checked,
            'text-amber-700 dark:text-amber-400' => $state === \App\Enums\TagState::AiUnsure,
            'text-zinc-500' => ! in_array($state, [\App\Enums\TagState::Checked, \App\Enums\TagState::AiUnsure], true),
        ])>
            @if ($state === \App\Enums\TagState::Checked)
                <flux:icon.check variant="micro" />
            @endif
            {{ $state->label() }}
            @if ($state->isUncheckedAi() && $mediaTag->confidence !== null)
                · {{ __(':percent% sure', ['percent' => number_format($mediaTag->confidence * 100)]) }}
            @endif
        </div>
    </div>
    <div class="flex gap-1">
        @if ($state->isUncheckedAi() || $state === \App\Enums\TagState::Rejected)
            <flux:button size="sm" variant="primary" wire:click="confirmTag({{ $mediaTag->id }})">{{ __('Confirm') }}</flux:button>
        @endif
        @if ($state !== \App\Enums\TagState::Rejected)
            <flux:button size="sm" variant="danger" wire:click="rejectTag({{ $mediaTag->id }})">{{ __('Reject') }}</flux:button>
        @endif
    </div>
</div>
