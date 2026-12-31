<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_cloud';

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $db = DB::connection($this->getConnection());

        $schema->create('cloud_clinics', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('clinic_code', 50)->unique();
            $table->string('display_name', 180);
            $table->string('merchant_reference', 180)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
        });

        $schema->create('service_clients', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('client_name', 120);
            $table->string('api_key_hash', 255)->unique();
            $table->json('allowed_scopes')->default(new Expression("(JSON_ARRAY('payments:register', 'payments:sync', 'payments:ack'))"));
            $table->boolean('is_active')->default(true);
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('last_used_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->foreign('clinic_id', 'fk_service_clients_clinic_id')->references('id')->on('cloud_clinics');
        });

        $schema->create('cloud_payment_intents', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('local_invoice_id')->charset('ascii')->collation('ascii_bin');
            $table->string('local_invoice_number', 60);
            $table->string('order_id', 180);
            $table->string('provider', 80);
            $table->string('provider_transaction_id', 180)->nullable();
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3)->default('IDR');
            $table->string('payment_status', 25)->default('pending');
            $table->string('sync_status', 20)->default('pending');
            $table->json('provider_payment_reference')->default(new Expression('(JSON_OBJECT())'));
            $table->text('checkout_url')->nullable();
            $table->text('qr_payload')->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('last_event_received_at', 6)->nullable();
            $table->dateTime('last_synced_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'order_id']);
            $table->unique(['id', 'clinic_id']);
            $table->unique(['provider', 'provider_transaction_id'], 'cloud_payment_provider_txn_unique');
            $table->index(['clinic_id', 'sync_status', 'created_at'], 'cloud_payment_pending_sync_idx');
            $table->index(['clinic_id', 'local_invoice_id'], 'cloud_payment_invoice_idx');
            $table->foreign('clinic_id', 'fk_cloud_payment_intents_clinic_id')->references('id')->on('cloud_clinics');
        });

        $schema->create('webhook_events', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('payment_intent_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('provider', 80);
            $table->string('provider_event_id', 180);
            $table->string('event_type', 120);
            $table->string('provider_transaction_id', 180)->nullable();
            $table->boolean('signature_verified')->default(false);
            $table->string('verification_method', 80)->nullable();
            $table->char('payload_hash', 64);
            $table->json('payload_redacted')->default(new Expression('(JSON_OBJECT())'));
            $table->rawColumn('raw_payload_ciphertext', 'LONGBLOB')->nullable();
            $table->string('processing_status', 20)->default('received');
            $table->dateTime('received_at', 6)->useCurrent();
            $table->dateTime('processed_at', 6)->nullable();
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();

            $table->unique(['provider', 'provider_event_id']);
            $table->index(['processing_status', 'received_at'], 'webhook_events_status_idx');
            $table->rawIndex('`payment_intent_id`, `received_at` DESC', 'webhook_events_intent_idx');
            $table->foreign('clinic_id', 'fk_webhook_events_clinic_id')->references('id')->on('cloud_clinics');
            $table->foreign('payment_intent_id', 'fk_webhook_events_payment_intent_id')->references('id')->on('cloud_payment_intents');
        });

        $schema->create('payment_sync_attempts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('payment_intent_id')->charset('ascii')->collation('ascii_bin');
            $table->integer('attempt_number');
            $table->string('request_id', 180)->nullable();
            $table->string('status', 20);
            $table->dateTime('started_at', 6)->useCurrent();
            $table->dateTime('finished_at', 6)->nullable();
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->json('response_metadata')->default(new Expression('(JSON_OBJECT())'));

            $table->unique(['payment_intent_id', 'attempt_number']);
            $table->rawIndex('`payment_intent_id`, `started_at` DESC', 'payment_sync_attempts_intent_idx');
            $table->foreign('payment_intent_id', 'fk_payment_sync_attempts_payment_intent_id')->references('id')->on('cloud_payment_intents');
        });

        $schema->create('sync_acknowledgements', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('payment_intent_id')->charset('ascii')->collation('ascii_bin')->unique();
            $table->uuid('local_payment_id')->charset('ascii')->collation('ascii_bin');
            $table->string('local_payment_number', 60);
            $table->dateTime('acknowledged_at', 6)->useCurrent();
            $table->string('acknowledgement_key', 180);
            $table->json('response_metadata')->default(new Expression('(JSON_OBJECT())'));

            $table->unique(['clinic_id', 'acknowledgement_key']);
            $table->foreign('clinic_id', 'fk_sync_acknowledgements_clinic_id')->references('id')->on('cloud_clinics');
            $table->foreign('payment_intent_id', 'fk_sync_acknowledgements_payment_intent_id')->references('id')->on('cloud_payment_intents');
        });

        $schema->create('cloud_audit_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('actor_type', 20);
            $table->uuid('actor_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('action', 120);
            $table->string('entity_type', 100)->nullable();
            $table->uuid('entity_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('metadata')->default(new Expression('(JSON_OBJECT())'));
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`clinic_id`, `entity_type`, `entity_id`, `created_at` DESC', 'cloud_audit_entity_idx');
            $table->foreign('clinic_id', 'fk_cloud_audit_logs_clinic_id')->references('id')->on('cloud_clinics');
        });

        $schema->create('cloud_health_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('component', 80);
            $table->string('status', 20);
            $table->integer('response_time_ms')->nullable();
            $table->json('details')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('checked_at', 6)->useCurrent();

            $table->rawIndex('`component`, `checked_at` DESC', 'cloud_health_component_idx');
        });

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->statement('ALTER TABLE cloud_payment_intents ADD CONSTRAINT chk_cloud_payment_intents_amount CHECK (amount > 0)');
            $db->statement("ALTER TABLE cloud_payment_intents ADD CONSTRAINT chk_cloud_payment_intents_payment_status CHECK (payment_status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'needs_review'))");
            $db->statement("ALTER TABLE cloud_payment_intents ADD CONSTRAINT chk_cloud_payment_intents_sync_status CHECK (sync_status IN ('pending', 'processing', 'synced', 'failed', 'needs_review'))");
            $db->statement("ALTER TABLE webhook_events ADD CONSTRAINT chk_webhook_events_status CHECK (processing_status IN ('received', 'verified', 'processed', 'ignored', 'failed', 'needs_review'))");
            $db->statement('ALTER TABLE payment_sync_attempts ADD CONSTRAINT chk_cloud_sync_attempts_number CHECK (attempt_number > 0)');
            $db->statement("ALTER TABLE payment_sync_attempts ADD CONSTRAINT chk_cloud_sync_attempts_status CHECK (status IN ('started', 'succeeded', 'failed'))");
            $db->statement("ALTER TABLE cloud_audit_logs ADD CONSTRAINT chk_cloud_audit_logs_actor_type CHECK (actor_type IN ('service_client', 'system', 'operator'))");
            $db->statement("ALTER TABLE cloud_health_logs ADD CONSTRAINT chk_cloud_health_logs_status CHECK (status IN ('healthy', 'degraded', 'unhealthy'))");
            $db->statement('ALTER TABLE cloud_health_logs ADD CONSTRAINT chk_cloud_health_logs_response_time CHECK (response_time_ms IS NULL OR response_time_ms >= 0)');
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->dropIfExists('cloud_health_logs');
        $schema->dropIfExists('cloud_audit_logs');
        $schema->dropIfExists('sync_acknowledgements');
        $schema->dropIfExists('payment_sync_attempts');
        $schema->dropIfExists('webhook_events');
        $schema->dropIfExists('cloud_payment_intents');
        $schema->dropIfExists('service_clients');
        $schema->dropIfExists('cloud_clinics');
    }
};
