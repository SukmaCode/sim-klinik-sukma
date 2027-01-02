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

        $cloudOk = false;
        try {
            DB::connection('mysql_cloud')->select('SELECT 1');
            $cloudOk = true;
        } catch (Throwable) {
            $cloudOk = false;
        }

        if (! $cloudOk) {
            $cloudSync = [
                'status' => 'degraded',
                'label' => 'Offline (Mode Lokal)',
            ];
        } else {
            $pending = 0;
            if ($localOk) {
                try {
                    $pending = DB::table('payment_intents')
                        ->whereIn('sync_status', ['pending', 'failed', 'needs_review'])
                        ->count();
                } catch (Throwable) {
                    $pending = 0;
                }
            }

            $cloudSync = $pending > 0
                ? [
                    'status' => 'degraded',
                    'label' => "Aktif ({$pending} menunggu sinkron)",
                ]
                : [
                    'status' => 'active',
                    'label' => 'Terhubung',
                ];
        }

        return [
            'localServer' => [
                'status' => $localOk ? 'active' : 'degraded',
                'label' => $localOk ? 'Aktif' : 'Gangguan DB',
            ],
            'cloudSync' => $cloudSync,
        ];
    }
}
