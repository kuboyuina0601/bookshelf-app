<?php

namespace App\Enums;

enum ReminderTiming: string
{
    case ThreeDaysBefore = 'three_days_before';
    case OnDueDate = 'on_due_date';
    case ThreeDaysAfter = 'three_days_after';

    /** 通知タイミングの値を返す。 */
    public static function values(): array
    {
        return array_map(fn (self $timing): string => $timing->value, self::cases());
    }
}
