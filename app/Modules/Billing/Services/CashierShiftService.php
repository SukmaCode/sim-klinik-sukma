<?php

namespace App\Modules\Billing\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\CashierShift;
use App\Modules\Billing\Models\CashTransaction;
use App\Support\NumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierShiftService
{
    public function __construct(
        private readonly NumberGenerator $numberGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function findOpenShift(string $clinicId, string $userId): ?CashierShift
    {
        return CashierShift::query()
            ->where('clinic_id', $clinicId)
            ->where('cashier_user_id', $userId)
            ->where('status', 'open')
            ->first();
    }

    public function openShift(User $actor, float $openingCash, ?Request $request = null): CashierShift
    {
        $opening = max(0, round($openingCash, 0));

        return DB::transaction(function () use ($actor, $opening, $request): CashierShift {
            if ($this->findOpenShift($actor->clinic_id, $actor->id) !== null) {
                throw ValidationException::withMessages([
                    'shift' => 'Anda masih memiliki sesi kasir yang terbuka. Tutup sesi aktif sebelum membuka sesi baru.',
                ]);
            }

            $prefix = 'SHF-'.now()->format('Ymd').'-';
            $shiftNumber = $this->numberGenerator->next('cashier_shifts', 'shift_number', $actor->clinic_id, $prefix, 3);

            $shift = CashierShift::query()->create([
                'clinic_id' => $actor->clinic_id,
                'shift_number' => $shiftNumber,
                'cashier_user_id' => $actor->id,
                'status' => 'open',
                'opened_at' => now(),
                'opening_cash' => $opening,
            ]);

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'cashier_shift.opened',
                recordType: 'cashier_shifts',
                recordId: $shift->id,
                newValues: ['shift_number' => $shiftNumber, 'opening_cash' => $opening],
                request: $request,
            );

            return $shift;
        });
    }

    public function recordCashTransaction(
        User $actor,
        CashierShift $shift,
        string $type,
        float $amount,
        string $reason,
        ?Request $request = null,
    ): CashTransaction {
        if ($shift->clinic_id !== $actor->clinic_id || $shift->cashier_user_id !== $actor->id) {
            abort(403, 'Sesi kasir berada di luar kewenangan akun Anda.');
        }

        if ($shift->status !== 'open') {
            throw ValidationException::withMessages([
                'shift' => 'Transaksi kas hanya dapat dicatat pada sesi kasir yang masih terbuka.',
            ]);
        }

        $rounded = round($amount, 0);
        if ($rounded <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal transaksi kas harus lebih dari Rp 0.']);
        }

        $tx = CashTransaction::query()->create([
            'clinic_id' => $actor->clinic_id,
            'cashier_shift_id' => $shift->id,
            'transaction_type' => $type,
            'amount' => $rounded,
            'reason' => trim($reason),
            'recorded_by' => $actor->id,
        ]);

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'billing',
            action: 'cashier_shift.cash_transaction',
            recordType: 'cash_transactions',
            recordId: $tx->id,
            newValues: ['shift_number' => $shift->shift_number, 'type' => $type, 'amount' => $rounded],
            reason: $tx->reason,
            request: $request,
        );

        return $tx;
    }

    /** @return array{opening_cash: float, cash_payments: float, cash_refunds: float, cash_in: float, cash_out: float, expected_cash: float} */
    public function expectedCashForShift(CashierShift $shift): array
    {
        $cashPaymentIds = DB::table('payments')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('payments.cashier_shift_id', $shift->id)
            ->where('payment_methods.method_type', 'cash')
            ->whereIn('payments.status', ['paid', 'partially_refunded', 'refunded'])
            ->pluck('payments.id');

        $cashPayments = $cashPaymentIds->isNotEmpty()
            ? (float) DB::table('payments')->whereIn('id', $cashPaymentIds->all())->sum('amount')
            : 0.0;

        $cashRefunds = $cashPaymentIds->isNotEmpty()
            ? (float) DB::table('refunds')
                ->whereIn('payment_id', $cashPaymentIds->all())
                ->where('status', 'succeeded')
                ->sum('amount')
            : 0.0;

        $cashIn = (float) DB::table('cash_transactions')
            ->where('cashier_shift_id', $shift->id)
            ->where('transaction_type', 'cash_in')
            ->sum('amount');

        $cashOut = (float) DB::table('cash_transactions')
            ->where('cashier_shift_id', $shift->id)
            ->where('transaction_type', 'cash_out')
            ->sum('amount');

        $opening = (float) $shift->opening_cash;
        $expected = max(0, round($opening + $cashPayments - $cashRefunds + $cashIn - $cashOut, 0));

        return [
            'opening_cash' => $opening,
            'cash_payments' => round($cashPayments, 0),
            'cash_refunds' => round($cashRefunds, 0),
            'cash_in' => round($cashIn, 0),
            'cash_out' => round($cashOut, 0),
            'expected_cash' => $expected,
        ];
    }

    public function closeShift(
        User $actor,
        CashierShift $shift,
        float $actualCash,
        ?string $notes = null,
        ?Request $request = null,
    ): CashierShift {
        if ($shift->clinic_id !== $actor->clinic_id) {
            abort(403, 'Sesi kasir berada di luar cakupan klinik Anda.');
        }
        if ($shift->cashier_user_id !== $actor->id && ! $actor->hasPermission('payments.void')) {
            abort(403, 'Anda tidak berwenang menutup sesi kasir milik pengguna lain.');
        }

        return DB::transaction(function () use ($actor, $shift, $actualCash, $notes, $request): CashierShift {
            $locked = CashierShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'Sesi kasir ini sudah ditutup.']);
            }

            $calc = $this->expectedCashForShift($locked);
            $actual = max(0, round($actualCash, 0));
            $diff = round($actual - $calc['expected_cash'], 0);

            $locked->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'expected_cash' => $calc['expected_cash'],
                'actual_cash' => $actual,
                'cash_difference' => $diff,
                'closing_notes' => $notes,
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'cashier_shift.closed',
                recordType: 'cashier_shifts',
                recordId: $locked->id,
                newValues: [
                    'shift_number' => $locked->shift_number,
                    'expected_cash' => $calc['expected_cash'],
                    'actual_cash' => $actual,
                    'cash_difference' => $diff,
                ],
                reason: $notes,
                request: $request,
            );

            return $locked;
        });
    }

    public function reviewShift(User $actor, CashierShift $shift, ?string $notes = null, ?Request $request = null): CashierShift
    {
        if ($shift->clinic_id !== $actor->clinic_id) {
            abort(403, 'Sesi kasir berada di luar cakupan klinik Anda.');
        }

        return DB::transaction(function () use ($actor, $shift, $notes, $request): CashierShift {
            $locked = CashierShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'closed') {
                throw ValidationException::withMessages(['shift' => 'Hanya sesi kasir yang sudah ditutup yang dapat ditinjau.']);
            }

            $locked->forceFill([
                'status' => 'reviewed',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'closing_notes' => $notes ? trim(($locked->closing_notes ? $locked->closing_notes.' | ' : '')."Review: {$notes}") : $locked->closing_notes,
            ])->save();

            $this->auditLogger->logActivity(
                clinicId: $actor->clinic_id,
                actorUserId: $actor->id,
                module: 'billing',
                action: 'cashier_shift.reviewed',
                recordType: 'cashier_shifts',
                recordId: $locked->id,
                newValues: ['status' => 'reviewed'],
                reason: $notes,
                request: $request,
            );

            return $locked;
        });
    }
}
