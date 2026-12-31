<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('code', 30);
            $table->string('name', 80);
            $table->string('method_type', 30);
            $table->boolean('requires_gateway')->default(false);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->unique(['clinic_id', 'code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_payment_methods_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('shift_number', 60);
            $table->uuid('cashier_user_id')->charset('ascii')->collation('ascii_bin');
            $table->string('status', 15)->default('open');
            $table->uuid('open_cashier_user_id')->charset('ascii')->collation('ascii_bin')
                ->storedAs("CASE WHEN status = 'open' THEN cashier_user_id ELSE NULL END")
                ->nullable();
            $table->dateTime('opened_at', 6)->useCurrent();
            $table->decimal('opening_cash', 18, 2)->default(0);
            $table->dateTime('closed_at', 6)->nullable();
            $table->decimal('expected_cash', 18, 2)->nullable();
            $table->decimal('actual_cash', 18, 2)->nullable();
            $table->decimal('cash_difference', 18, 2)->nullable();
            $table->text('closing_notes')->nullable();
            $table->uuid('reviewed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'shift_number']);
            $table->unique(['clinic_id', 'open_cashier_user_id'], 'cashier_one_open_shift_per_user');
            $table->rawIndex('`cashier_user_id`, `opened_at` DESC', 'cashier_shifts_user_idx');
            $table->foreign('clinic_id', 'fk_cashier_shifts_clinic_id')->references('id')->on('clinics');
            $table->foreign('cashier_user_id', 'fk_cashier_shifts_cashier_user_id')->references('id')->on('users');
            $table->foreign('reviewed_by', 'fk_cashier_shifts_reviewed_by')->references('id')->on('users');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('invoice_number', 60);
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('status', 20)->default('draft');
            $table->char('currency', 3)->default('IDR');
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('rounding_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->decimal('amount_paid', 18, 2)->default(0);
            $table->decimal('balance_due', 18, 2)->default(0);
            $table->dateTime('issued_at', 6)->nullable();
            $table->dateTime('due_at', 6)->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin');
            $table->uuid('voided_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('voided_at', 6)->nullable();
            $table->text('void_reason')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'invoice_number']);
            $table->rawIndex('`patient_id`, `created_at` DESC', 'invoices_patient_idx');
            $table->rawIndex('`clinic_id`, `status`, `created_at` DESC', 'invoices_status_idx');
            $table->foreign('clinic_id', 'fk_invoices_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_invoices_visit_id')->references('id')->on('visits');
            $table->foreign('patient_id', 'fk_invoices_patient_id')->references('id')->on('patients');
            $table->foreign('created_by', 'fk_invoices_created_by')->references('id')->on('users');
            $table->foreign('voided_by', 'fk_invoices_voided_by')->references('id')->on('users');
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('invoice_id')->charset('ascii')->collation('ascii_bin');
            $table->string('item_type', 30);
            $table->string('source_type', 60)->nullable();
            $table->uuid('source_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('service_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('item_code_snapshot', 60)->nullable();
            $table->string('description_snapshot', 220);
            $table->decimal('quantity', 14, 3);
            $table->string('unit_name_snapshot', 80)->nullable();
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->index('invoice_id', 'invoice_items_invoice_idx');
            $table->foreign('invoice_id', 'fk_invoice_items_invoice_id')->references('id')->on('invoices');
            $table->foreign('service_id', 'fk_invoice_items_service_id')->references('id')->on('service_catalog');
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('invoice_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('cloud_payment_intent_id')->charset('ascii')->collation('ascii_bin')->nullable()->unique();
            $table->string('provider', 80);
            $table->string('order_id', 180);
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3)->default('IDR');
            $table->string('provider_transaction_id', 180)->nullable();
            $table->string('payment_status', 25)->default('pending');
            $table->string('sync_status', 20)->default('pending');
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('last_synced_at', 6)->nullable();
            $table->json('provider_reference')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'order_id']);
            $table->index(['sync_status', 'created_at'], 'payment_intents_sync_idx');
            $table->foreign('clinic_id', 'fk_payment_intents_clinic_id')->references('id')->on('clinics');
            $table->foreign('invoice_id', 'fk_payment_intents_invoice_id')->references('id')->on('invoices');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('invoice_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('payment_method_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('cashier_shift_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('payment_intent_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('payment_number', 60);
            $table->string('provider', 80)->nullable();
            $table->string('provider_transaction_id', 180)->nullable();
            $table->string('idempotency_key', 180)->nullable();
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3)->default('IDR');
            $table->string('status', 25)->default('pending');
            $table->dateTime('paid_at', 6)->nullable();
            $table->uuid('processed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('provider_payload')->default(new Expression('(JSON_OBJECT())'));
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'payment_number']);
            $table->unique(['provider', 'provider_transaction_id'], 'payments_provider_transaction_unique');
            $table->unique(['clinic_id', 'idempotency_key'], 'payments_idempotency_key_unique');
            $table->unique('payment_intent_id', 'payments_one_record_per_intent');
            $table->rawIndex('`invoice_id`, `created_at` DESC', 'payments_invoice_idx');
            $table->rawIndex('`clinic_id`, `status`, `created_at` DESC', 'payments_status_idx');
            $table->foreign('clinic_id', 'fk_payments_clinic_id')->references('id')->on('clinics');
            $table->foreign('invoice_id', 'fk_payments_invoice_id')->references('id')->on('invoices');
            $table->foreign('payment_method_id', 'fk_payments_payment_method_id')->references('id')->on('payment_methods');
            $table->foreign('cashier_shift_id', 'fk_payments_cashier_shift_id')->references('id')->on('cashier_shifts');
            $table->foreign('payment_intent_id', 'fk_payments_payment_intent_id')->references('id')->on('payment_intents');
            $table->foreign('processed_by', 'fk_payments_processed_by')->references('id')->on('users');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('payment_id')->charset('ascii')->collation('ascii_bin');
            $table->string('refund_number', 60);
            $table->string('provider_refund_id', 180)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('status', 20)->default('pending');
            $table->text('reason');
            $table->uuid('requested_by')->charset('ascii')->collation('ascii_bin');
            $table->uuid('approved_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('processed_at', 6)->nullable();
            $table->json('provider_response')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'refund_number']);
            $table->rawIndex('`payment_id`, `created_at` DESC', 'refunds_payment_idx');
            $table->foreign('clinic_id', 'fk_refunds_clinic_id')->references('id')->on('clinics');
            $table->foreign('payment_id', 'fk_refunds_payment_id')->references('id')->on('payments');
            $table->foreign('requested_by', 'fk_refunds_requested_by')->references('id')->on('users');
            $table->foreign('approved_by', 'fk_refunds_approved_by')->references('id')->on('users');
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('payment_id')->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('receipt_number', 60);
            $table->text('receipt_path')->nullable();
            $table->dateTime('generated_at', 6)->useCurrent();
            $table->uuid('generated_by')->charset('ascii')->collation('ascii_bin')->nullable();

            $table->unique(['clinic_id', 'receipt_number']);
            $table->foreign('clinic_id', 'fk_receipts_clinic_id')->references('id')->on('clinics');
            $table->foreign('payment_id', 'fk_receipts_payment_id')->references('id')->on('payments');
            $table->foreign('generated_by', 'fk_receipts_generated_by')->references('id')->on('users');
        });

        Schema::create('receipt_print_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('receipt_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('printed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('printer_name', 120)->nullable();
            $table->string('print_type', 20)->default('original');
            $table->dateTime('printed_at', 6)->useCurrent();
            $table->text('notes')->nullable();

            $table->foreign('receipt_id', 'fk_receipt_print_logs_receipt_id')->references('id')->on('receipts');
            $table->foreign('printed_by', 'fk_receipt_print_logs_printed_by')->references('id')->on('users');
        });

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('cashier_shift_id')->charset('ascii')->collation('ascii_bin');
            $table->string('transaction_type', 20);
            $table->decimal('amount', 18, 2);
            $table->text('reason');
            $table->string('reference_type', 60)->nullable();
            $table->uuid('reference_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('recorded_by')->charset('ascii')->collation('ascii_bin');
            $table->uuid('approved_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->index(['cashier_shift_id', 'created_at'], 'cash_transactions_shift_idx');
            $table->foreign('clinic_id', 'fk_cash_transactions_clinic_id')->references('id')->on('clinics');
            $table->foreign('cashier_shift_id', 'fk_cash_transactions_cashier_shift_id')->references('id')->on('cashier_shifts');
            $table->foreign('recorded_by', 'fk_cash_transactions_recorded_by')->references('id')->on('users');
            $table->foreign('approved_by', 'fk_cash_transactions_approved_by')->references('id')->on('users');
        });

        Schema::create('payment_sync_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('payment_intent_id')->charset('ascii')->collation('ascii_bin');
            $table->string('direction', 15);
            $table->string('event_reference', 180)->nullable();
            $table->string('status', 20);
            $table->string('request_id', 180)->nullable();
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->dateTime('started_at', 6)->useCurrent();
            $table->dateTime('finished_at', 6)->nullable();

            $table->rawIndex('`payment_intent_id`, `started_at` DESC', 'payment_sync_logs_intent_idx');
            $table->foreign('payment_intent_id', 'fk_payment_sync_logs_payment_intent_id')->references('id')->on('payment_intents');
        });

        Schema::create('payment_sync_attempts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('payment_sync_log_id')->charset('ascii')->collation('ascii_bin');
            $table->integer('attempt_number');
            $table->dateTime('attempted_at', 6)->useCurrent();
            $table->string('result', 20);
            $table->text('error_message')->nullable();

            $table->unique(['payment_sync_log_id', 'attempt_number'], 'payment_sync_attempts_log_attempt_unique');
            $table->foreign('payment_sync_log_id', 'fk_payment_sync_attempts_payment_sync_log_id')->references('id')->on('payment_sync_logs');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT chk_payment_methods_type CHECK (method_type IN ('cash', 'bank_transfer', 'qris', 'card', 'other'))");
            DB::statement("ALTER TABLE cashier_shifts ADD CONSTRAINT chk_cashier_shifts_status CHECK (status IN ('open', 'closed', 'reviewed'))");
            DB::statement('ALTER TABLE cashier_shifts ADD CONSTRAINT chk_cashier_shifts_opening_cash CHECK (opening_cash >= 0)');
            DB::statement('ALTER TABLE cashier_shifts ADD CONSTRAINT chk_cashier_shifts_expected_cash CHECK (expected_cash IS NULL OR expected_cash >= 0)');
            DB::statement('ALTER TABLE cashier_shifts ADD CONSTRAINT chk_cashier_shifts_actual_cash CHECK (actual_cash IS NULL OR actual_cash >= 0)');
            DB::statement("ALTER TABLE cashier_shifts ADD CONSTRAINT chk_cashier_shifts_closed_at CHECK ((status = 'open') OR closed_at IS NOT NULL)");
            DB::statement("ALTER TABLE invoices ADD CONSTRAINT chk_invoices_status CHECK (status IN ('draft', 'open', 'partially_paid', 'paid', 'void', 'cancelled', 'overdue'))");
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_subtotal CHECK (subtotal >= 0)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_discount CHECK (discount_amount >= 0)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_tax CHECK (tax_amount >= 0)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_total CHECK (total_amount >= 0)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_amount_paid CHECK (amount_paid >= 0)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_balance_due CHECK (balance_due >= 0)');
            DB::statement("ALTER TABLE invoices ADD CONSTRAINT chk_invoices_paid_lte_total CHECK (amount_paid <= total_amount OR status IN ('void', 'cancelled'))");
            DB::statement("ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_type CHECK (item_type IN ('service', 'medicine', 'lab', 'room', 'other'))");
            DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_qty CHECK (quantity > 0)');
            DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_price CHECK (unit_price >= 0)');
            DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_discount CHECK (discount_amount >= 0)');
            DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_tax CHECK (tax_amount >= 0)');
            DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_total CHECK (line_total >= 0)');
            DB::statement('ALTER TABLE payment_intents ADD CONSTRAINT chk_payment_intents_amount CHECK (amount > 0)');
            DB::statement("ALTER TABLE payment_intents ADD CONSTRAINT chk_payment_intents_payment_status CHECK (payment_status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'needs_review'))");
            DB::statement("ALTER TABLE payment_intents ADD CONSTRAINT chk_payment_intents_sync_status CHECK (sync_status IN ('pending', 'processing', 'synced', 'failed', 'needs_review'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount > 0)');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT chk_payments_status CHECK (status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'partially_refunded', 'refunded', 'needs_review'))");
            DB::statement('ALTER TABLE refunds ADD CONSTRAINT chk_refunds_amount CHECK (amount > 0)');
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT chk_refunds_status CHECK (status IN ('pending', 'processing', 'succeeded', 'failed', 'cancelled'))");
            DB::statement("ALTER TABLE receipt_print_logs ADD CONSTRAINT chk_receipt_print_logs_type CHECK (print_type IN ('original', 'reprint'))");
            DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT chk_cash_transactions_type CHECK (transaction_type IN ('cash_in', 'cash_out'))");
            DB::statement('ALTER TABLE cash_transactions ADD CONSTRAINT chk_cash_transactions_amount CHECK (amount > 0)');
            DB::statement("ALTER TABLE payment_sync_logs ADD CONSTRAINT chk_payment_sync_logs_direction CHECK (direction IN ('cloud_to_local', 'local_to_cloud'))");
            DB::statement("ALTER TABLE payment_sync_logs ADD CONSTRAINT chk_payment_sync_logs_status CHECK (status IN ('started', 'succeeded', 'failed', 'needs_review'))");
            DB::statement('ALTER TABLE payment_sync_attempts ADD CONSTRAINT chk_payment_sync_attempts_number CHECK (attempt_number > 0)');
            DB::statement("ALTER TABLE payment_sync_attempts ADD CONSTRAINT chk_payment_sync_attempts_result CHECK (result IN ('succeeded', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_sync_attempts');
        Schema::dropIfExists('payment_sync_logs');
        Schema::dropIfExists('cash_transactions');
        Schema::dropIfExists('receipt_print_logs');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('payment_methods');
    }
};
