<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a media tag stands, in the words staff see.
 *
 * Categories (program, event, location) come from Drive folders or staff.
 * AI tags are guesses until a person checks them.
 */
enum TagState: string
{
    case Folder = 'folder';
    case SetByStaff = 'set_by_staff';
    case AiGuess = 'ai_guess';
    case AiUnsure = 'ai_unsure';
    case Checked = 'checked';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Folder => __('From Drive folder'),
            self::SetByStaff => __('Set by staff'),
            self::AiGuess => __('AI guess'),
            self::AiUnsure => __('AI unsure, needs review'),
            self::Checked => __('Checked by staff'),
            self::Rejected => __('Rejected'),
        };
    }

    public function isUncheckedAi(): bool
    {
        return $this === self::AiGuess || $this === self::AiUnsure;
    }
}
