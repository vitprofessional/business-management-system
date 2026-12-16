<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * বাংলা তারিখ ও টাকার ফরম্যাট।
 */
class BnFormat
{
    private const DIGITS = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];
    private const MONTHS = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    private const DAYS = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];

    public static function digits($value): string
    {
        return strtr((string) $value, self::DIGITS);
    }

    public static function date(?Carbon $date = null): string
    {
        $date ??= now();

        return self::DAYS[$date->dayOfWeek] . ', ' . self::digits($date->day) . ' ' . self::MONTHS[$date->month] . ' ' . self::digits($date->year);
    }

    public static function greeting(?Carbon $time = null): string
    {
        $hour = ($time ?? now())->hour;

        return match (true) {
            $hour < 12 => 'সুপ্রভাত',
            $hour < 17 => 'শুভ অপরাহ্ন',
            $hour < 20 => 'শুভ সন্ধ্যা',
            default => 'শুভ রাত্রি',
        };
    }

    /**
     * পয়সা থাকলে ২ ঘর দশমিক, না থাকলে পূর্ণ সংখ্যা: 25,000 / 3,200.50
     */
    public static function amount($amount): string
    {
        $value = round((float) $amount, 2);

        return self::money($value, fmod(abs($value), 1) > 0 ? 2 : 0);
    }

    /**
     * দেশি ধাঁচে কমা: 1,88,200
     */
    public static function money($amount, int $decimals = 0): string
    {
        $amount = round((float) $amount, $decimals);
        $negative = $amount < 0;
        $amount = abs($amount);

        $whole = (string) floor($amount);
        $fraction = $decimals > 0 ? '.' . str_pad((string) round(($amount - floor($amount)) * (10 ** $decimals)), $decimals, '0', STR_PAD_LEFT) : '';

        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest . ',' . $last3;
        }

        return ($negative ? '-' : '') . $whole . $fraction;
    }

    /**
     * অ্যাকাউন্ট নম্বর ৩-৩-বাকি করে ভাগ: 1471100099911 → 147 110 0099911
     */
    public static function accountNo($value): string
    {
        $raw = trim((string) $value);
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '' || $digits !== $raw || strlen($digits) <= 6) {
            return $raw;
        }

        return substr($digits, 0, 3) . ' ' . substr($digits, 3, 3) . ' ' . substr($digits, 6);
    }

    /** ১০ মার্চ ২০৩০ */
    public static function dayMonth(?Carbon $date): string
    {
        return $date ? self::digits($date->day) . ' ' . self::MONTHS[$date->month] . ' ' . self::digits($date->year) : '—';
    }

    /** মার্চ ২০৩০ */
    public static function monthYear(?Carbon $date): string
    {
        return $date ? self::MONTHS[$date->month] . ' ' . self::digits($date->year) : '—';
    }

    /** ৳ ১,০০০ */
    public static function taka($amount): string
    {
        return '৳ ' . self::digits(self::amount($amount));
    }

    /** ইংরেজিতে টাকার কথা: 73000 → "Seventy Three Thousand Taka Only" */
    public static function wordsEn($amount): string
    {
        $total = (int) round(((float) $amount) * 100);
        $taka = intdiv($total, 100);
        $paisa = $total % 100;
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $below100 = fn (int $n) => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        $below1000 = function (int $n) use ($ones, $below100) {
            $out = [];
            if ($n >= 100) {
                $out[] = $ones[intdiv($n, 100)] . ' Hundred';
                $n %= 100;
            }
            if ($n > 0) {
                $out[] = $below100($n);
            }

            return implode(' ', $out);
        };
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$unit, $label]) {
            if ($taka >= $unit) {
                $parts[] = $below1000(intdiv($taka, $unit)) . ' ' . $label;
                $taka %= $unit;
            }
        }
        if ($taka > 0) {
            $parts[] = $below1000($taka);
        }
        $text = $parts ? implode(' ', $parts) . ' Taka' : 'Zero Taka';
        if ($paisa > 0) {
            $text .= ' ' . $below100($paisa) . ' Paisa';
        }

        return $text . ' Only';
    }

    private const WORDS = ['শূন্য','এক','দুই','তিন','চার','পাঁচ','ছয়','সাত','আট','নয়','দশ','এগারো','বারো','তেরো','চৌদ্দ','পনেরো','ষোলো','সতেরো','আঠারো','উনিশ','বিশ','একুশ','বাইশ','তেইশ','চব্বিশ','পঁচিশ','ছাব্বিশ','সাতাশ','আটাশ','ঊনত্রিশ','ত্রিশ','একত্রিশ','বত্রিশ','তেত্রিশ','চৌত্রিশ','পঁয়ত্রিশ','ছত্রিশ','সাঁইত্রিশ','আটত্রিশ','ঊনচল্লিশ','চল্লিশ','একচল্লিশ','বিয়াল্লিশ','তেতাল্লিশ','চুয়াল্লিশ','পঁয়তাল্লিশ','ছেচল্লিশ','সাতচল্লিশ','আটচল্লিশ','ঊনপঞ্চাশ','পঞ্চাশ','একান্ন','বায়ান্ন','তিপ্পান্ন','চুয়ান্ন','পঞ্চান্ন','ছাপ্পান্ন','সাতান্ন','আটান্ন','ঊনষাট','ষাট','একষট্টি','বাষট্টি','তেষট্টি','চৌষট্টি','পঁয়ষট্টি','ছেষট্টি','সাতষট্টি','আটষট্টি','ঊনসত্তর','সত্তর','একাত্তর','বাহাত্তর','তিয়াত্তর','চুয়াত্তর','পঁচাত্তর','ছিয়াত্তর','সাতাত্তর','আটাত্তর','ঊনআশি','আশি','একাশি','বিরাশি','তিরাশি','চুরাশি','পঁচাশি','ছিয়াশি','সাতাশি','অষ্টাশি','ঊননব্বই','নব্বই','একানব্বই','বিরানব্বই','তিরানব্বই','চুরানব্বই','পঁচানব্বই','ছিয়ানব্বই','সাতানব্বই','আটানব্বই','নিরানব্বই'];

    private static function wordsBelowThousand(int $n): string
    {
        $out = [];
        if ($n >= 100) {
            $out[] = self::WORDS[intdiv($n, 100)] . 'শত';
            $n %= 100;
        }
        if ($n > 0) {
            $out[] = self::WORDS[$n];
        }
        return implode(' ', $out);
    }

    /** ১১২১১.৫৪ → "এগারো হাজার দুইশত এগারো টাকা চুয়ান্ন পয়সা মাত্র" */
    public static function words($amount): string
    {
        $total = (int) round(((float) $amount) * 100);
        $taka = intdiv($total, 100);
        $paisa = $total % 100;

        $parts = [];
        foreach ([[10000000, 'কোটি'], [100000, 'লাখ'], [1000, 'হাজার']] as [$unit, $label]) {
            if ($taka >= $unit) {
                $q = intdiv($taka, $unit);
                $parts[] = ($q < 100 ? self::WORDS[$q] : self::wordsBelowThousand($q)) . ' ' . $label;
                $taka %= $unit;
            }
        }
        if ($taka > 0) {
            $parts[] = self::wordsBelowThousand($taka);
        }
        $text = $parts ? implode(' ', $parts) . ' টাকা' : 'শূন্য টাকা';
        if ($paisa > 0) {
            $text .= ' ' . self::WORDS[$paisa] . ' পয়সা';
        }
        return $text . ' মাত্র';
    }
}
