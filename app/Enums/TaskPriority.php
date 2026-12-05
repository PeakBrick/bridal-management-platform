<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TaskPriority: string
{
    use HasLabel;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::Low => 'neutral',
            self::Medium => 'warning',
            self::High => 'danger',
        };
    }
}
