<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HistoryLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $trackable_type
 * @property int $trackable_id
 * @property string $event
 * @property string|null $notes
 * @property array<string, mixed>|null $changes
 * @property CarbonImmutable|null $actual_date
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'trackable_type', 'trackable_id', 'event', 'notes', 'changes', 'actual_date'])]
class HistoryLog extends Model
{
    /** @use HasFactory<HistoryLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'actual_date' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
