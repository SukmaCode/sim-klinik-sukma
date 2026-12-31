<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

class SystemHealthSnapshot
{
    /** @return array{localServer: array{status: string, label: string}, cloudSync: array{status: string, label: string}} */
    public function current(): array
    {
        $localOk = false;
        try {
            DB::connection()->getPdo();
            DB::select('SELECT 1');
            $localOk = true;
        } catch (Throwable) {
            $localOk = false;
        }

        return [
            'localServer' => [
                'status' => $localOk ? 'active' : 'degraded',
                'label' => $localOk ? 'Aktif' : 'Gangguan DB',
            ],
            'cloudSync' => [
                'status' => 'disabled_mvp',
                'label' => 'Belum Aktif (Fase 3)',
            ],
        ];
    }
}
