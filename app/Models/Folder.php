<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\FolderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $drive_folder_id
 * @property string $name
 * @property string|null $path
 * @property int|null $parent_id
 * @property int|null $year
 * @property string|null $program
 * @property string|null $category
 * @property string|null $event Name of the event-level Drive folder
 * @property string|null $place
 * @property string $intake_status
 * @property Carbon|null $intake_approved_at
 * @property int|null $intake_approved_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'drive_folder_id',
    'name',
    'path',
    'parent_id',
    'year',
    'program',
    'category',
    'event',
    'place',
    'intake_status',
    'intake_approved_at',
    'intake_approved_by',
])]
class Folder extends Model
{
    /** @use HasFactory<FolderFactory> */
    use HasFactory;

    public const INTAKE_PENDING = 'pending';

    public const INTAKE_APPROVED = 'approved';

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'intake_approved_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'intake_approved_by');
    }

    public function isIntakePending(): bool
    {
        return $this->intake_status === self::INTAKE_PENDING;
    }

    public function isIntakeApproved(): bool
    {
        return $this->intake_status === self::INTAKE_APPROVED;
    }

    public function markIntakePending(): void
    {
        if ($this->intake_status === self::INTAKE_PENDING) {
            return;
        }

        $this->forceFill([
            'intake_status' => self::INTAKE_PENDING,
            'intake_approved_at' => null,
            'intake_approved_by' => null,
        ])->save();
    }

    /**
     * @param  Builder<Folder>  $query
     * @return Builder<Folder>
     */
    public function scopeIntakePending(Builder $query): Builder
    {
        return $query->where('intake_status', self::INTAKE_PENDING);
    }
}
