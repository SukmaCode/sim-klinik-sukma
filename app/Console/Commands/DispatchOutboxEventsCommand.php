<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Modules\Integration\Services\OutboxService;
use Illuminate\Console\Command;

class DispatchOutboxEventsCommand extends Command
{
    protected $signature = 'integrations:dispatch-outbox {--limit=25 : Maksimum event per klinik}';

    protected $description = 'Mengirim event outbox integrasi BPJS FKTP & SATUSEHAT yang tertunda.';

    public function handle(OutboxService $outboxService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $clinics = Clinic::query()->where('is_active', true)->get();

        foreach ($clinics as $clinic) {
            $summary = $outboxService->dispatchPending($clinic->id, $limit);
            $this->info(sprintf(
                '[%s] published=%d failed=%d needs_review=%d skipped=%d',
                $clinic->clinic_code,
                $summary['published'],
                $summary['failed'],
                $summary['needs_review'],
                $summary['skipped'],
            ));
        }

        return self::SUCCESS;
    }
}
