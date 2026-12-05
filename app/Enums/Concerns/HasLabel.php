<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/**
 * Human readable labels for backed enums, for use in tables, badges and select inputs.
 */
trait HasLabel
{
    public function label(): string
    {
        return Str::headline($this->name);
    }

    /**
     * Every case as a value => label map, ready for a select input.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
