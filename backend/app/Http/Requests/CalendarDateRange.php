<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;

final class CalendarDateRange
{
    public static function rules(bool $hasFrom, bool $historical = false): array
    {
        $date = ['bail', 'date_format:Y-m-d'];
        if ($historical) {
            $date[] = 'before_or_equal:'.CarbonImmutable::today()->toDateString();
        }

        return [
            'from' => $date,
            'to' => $hasFrom ? [...$date, 'after_or_equal:from'] : $date,
        ];
    }

    public static function messages(): array
    {
        return [
            'from.date_format' => 'Enter a valid start date.',
            'to.date_format' => 'Enter a valid end date.',
            'from.before_or_equal' => 'Start date cannot be after today (UTC).',
            'to.before_or_equal' => 'End date cannot be after today (UTC).',
            'to.after_or_equal' => 'End date must be on or after the start date.',
        ];
    }
}
