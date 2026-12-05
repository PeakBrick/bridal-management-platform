<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TaskStatus: string
{
    use HasLabel;

    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Blocked = 'blocked';
    case Done = 'done';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::Todo => 'neutral',
            self::InProgress => 'info',
            self::Blocked => 'danger',
            self::Done => 'success',
        };
    }
}
