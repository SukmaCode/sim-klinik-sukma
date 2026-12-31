<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class NumberGenerator
{
    /**
     * Generate nomor dokumen berurutan atomik per klinik (mis. RM-202612-0001).
     * Wajib dipanggil di dalam DB::transaction().
     */
    public function next(string $table, string $column, string $clinicId, string $prefix, int $pad = 4): string
    {
        $likePattern = $prefix.'%';

        $latest = DB::table($table)
            ->where('clinic_id', $clinicId)
            ->where($column, 'like', $likePattern)
            ->orderByDesc($column)
            ->lockForUpdate()
            ->value($column);

        $sequence = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $suffix = substr($latest, strlen($prefix));
            if (ctype_digit($suffix)) {
                $sequence = ((int) $suffix) + 1;
            }
        }

        return $prefix.str_pad((string) $sequence, $pad, '0', STR_PAD_LEFT);
    }
}
