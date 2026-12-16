<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Records every change to money records so a wrong edit or a deleted row
 * can be seen and typed back in. Never throws: logging must not block saving.
 */
class ActivityLog
{
    public static function record(string $action, string $subject, $subjectId, $before = null, $after = null): void
    {
        try {
            DB::table('activity_logs')->insert([
                'business_id' => session('business_id'),
                'user_id' => auth()->id(),
                'action' => $action,
                'subject' => $subject,
                'subject_id' => $subjectId,
                'before' => $before === null ? null : json_encode((array) $before, JSON_UNESCAPED_UNICODE),
                'after' => $after === null ? null : json_encode((array) $after, JSON_UNESCAPED_UNICODE),
                'ip' => request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Current row as a plain array (for "before" / "after"). */
    public static function row(string $table, $id): ?array
    {
        $row = DB::table($table)->where('id', $id)->first();
        return $row ? (array) $row : null;
    }
}
