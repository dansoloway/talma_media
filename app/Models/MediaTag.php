<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TagState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $media_id
 * @property int $tag_id
 * @property string $source
 * @property float|null $confidence
 * @property string $status
 * @property int|null $by_user
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'media_id',
    'tag_id',
    'source',
    'confidence',
    'status',
    'by_user',
])]
class MediaTag extends Model
{
    public const SOURCE_AI = 'ai';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_METADATA = 'metadata';

    public const SOURCE_FOLDER = 'folder';

    public const STATUS_SUGGESTED = 'suggested';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user');
    }

    public function state(): TagState
    {
        if ($this->status === self::STATUS_REJECTED) {
            return TagState::Rejected;
        }

        return match ($this->source) {
            self::SOURCE_AI => $this->status === self::STATUS_SUGGESTED ? TagState::AiUnsure : TagState::AiGuess,
            self::SOURCE_MANUAL => $this->tag->category->ai_enabled ? TagState::Checked : TagState::SetByStaff,
            default => TagState::Folder,
        };
    }

    public function isProtectedFromAiOverwrite(): bool
    {
        return $this->source === self::SOURCE_MANUAL
            || $this->status === self::STATUS_REJECTED;
    }
}
