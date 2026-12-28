<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $drive_file_id
 * @property string $name
 * @property string $mime_type
 * @property int|null $folder_id
 * @property string|null $web_view_link
 * @property string|null $thumb_path
 * @property string|null $md5
 * @property int|null $width
 * @property int|null $height
 * @property Carbon|null $taken_at
 * @property string|null $taken_at_source
 * @property string|null $lat
 * @property string|null $lng
 * @property string $status
 * @property string|null $caption
 * @property array<string, mixed>|null $ai_raw
 * @property string|null $prompt_version
 * @property string|null $embedding
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'drive_file_id',
    'name',
    'mime_type',
    'folder_id',
    'web_view_link',
    'thumb_path',
    'md5',
    'width',
    'height',
    'taken_at',
    'taken_at_source',
    'lat',
    'lng',
    'status',
    'caption',
    'ai_raw',
    'prompt_version',
    'embedding',
])]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_TRASHED = 'trashed';

    public const TAKEN_AT_CAMERA = 'camera';

    public const TAKEN_AT_FILENAME = 'filename';

    public const TAKEN_AT_FOLDER = 'folder';

    public const TAKEN_AT_UPLOAD = 'upload';

    protected function casts(): array
    {
        return [
            'taken_at' => 'datetime',
            'ai_raw' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function mediaTags(): HasMany
    {
        return $this->hasMany(MediaTag::class);
    }

    public function tagRuns(): HasMany
    {
        return $this->hasMany(TagRun::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isVideo(): bool
    {
        return str_starts_with($this->mime_type, 'video/');
    }

    public function canHaveThumbnail(): bool
    {
        return $this->isImage() || $this->isVideo();
    }

    /**
     * Formats HTML5 video can usually play without transcoding.
     */
    public function isBrowserPlayable(): bool
    {
        return in_array($this->mime_type, [
            'video/mp4',
            'video/webm',
            'video/quicktime',
        ], true);
    }

    /**
     * The date as precisely as we know it: a year when only the folder's year is
     * known, and "Added …" when all we have is the Drive upload date.
     */
    public function takenAtLabel(): ?string
    {
        if ($this->taken_at === null) {
            return null;
        }

        return match ($this->taken_at_source) {
            self::TAKEN_AT_FOLDER => (string) $this->taken_at->year,
            self::TAKEN_AT_UPLOAD => __('Added :date', ['date' => $this->taken_at->toFormattedDateString()]),
            default => $this->taken_at->toFormattedDateString(),
        };
    }

    public function takenAtSourceLabel(): ?string
    {
        return match ($this->taken_at_source) {
            self::TAKEN_AT_CAMERA => 'date from the camera',
            self::TAKEN_AT_FILENAME => 'date from the filename',
            self::TAKEN_AT_FOLDER => 'year from the Drive folder, exact date unknown',
            self::TAKEN_AT_UPLOAD => 'date added to Drive, date taken unknown',
            default => null,
        };
    }
}
