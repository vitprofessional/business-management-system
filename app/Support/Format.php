<?php

namespace App\Support;

use Carbon\Carbon;

/** Date, greeting and money formatting for the UI (English). */
class Format
{
    public static function date(?Carbon $date = null): string
    {
        return ($date ?? now())->format('l, j F Y');
    }

    public static function greeting(?Carbon $time = null): string
    {
        $hour = ($time ?? now())->hour;

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    /** 25,000 or 3,200.50 (decimals only when there are paisa); negatives use a true minus sign (−25,000). */
    public static function money($amount): string
    {
        $value = round((float) $amount, 2);
        $text = number_format(abs($value), fmod(abs($value), 1) > 0 ? 2 : 0);

        return $value < 0 ? '−'.$text : $text;
    }

    /** ৳ 25,000 or −৳ 25,000: the sign goes before the taka symbol. */
    public static function signed($amount): string
    {
        $value = round((float) $amount, 2);

        return ($value < 0 ? '−' : '').'৳ '.self::money(abs($value));
    }
}
