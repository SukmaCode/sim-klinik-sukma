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
        Schema::create('integration_configs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('provider', 80);
            $table->string('environment', 20)->default('sandbox');
            $table->boolean('is_enabled')->default(false);
            $table->text('credential_ref')->nullable();
            $table->json('settings')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('last_verified_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'provider', 'environment']);
            $table->foreign('clinic_id', 'fk_integration_configs_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('provider', 80);
            $table->string('direction', 15);
            $table->string('operation', 120);
            $table->string('external_reference', 180)->nullable();
            $table->string('status', 20);
            $table->string('request_id', 180)->nullable();
            $table->string('response_code', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->json('request_metadata')->default(new Expression('(JSON_OBJECT())'));
            $table->json('response_metadata')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('started_at', 6)->useCurrent();
            $table->dateTime('finished_at', 6)->nullable();

            $table->rawIndex('`clinic_id`, `provider`, `started_at` DESC', 'integration_logs_provider_idx');
            $table->foreign('clinic_id', 'fk_integration_logs_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('event_key', 180);
            $table->string('aggregate_type', 100);
            $table->uuid('aggregate_id')->charset('ascii')->collation('ascii_bin');
            $table->string('event_type', 120);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->integer('attempts')->default(0);
            $table->dateTime('available_at', 6)->useCurrent();
            $table->dateTime('published_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'event_key']);
            $table->index(['status', 'available_at', 'created_at'], 'outbox_events_pending_idx');
            $table->foreign('clinic_id', 'fk_outbox_events_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('setting_key', 150);
            $table->json('setting_value');
            $table->text('description')->nullable();
            $table->uuid('updated_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'setting_key']);
            $table->foreign('clinic_id', 'fk_system_settings_clinic_id')->references('id')->on('clinics');
            $table->foreign('updated_by', 'fk_system_settings_updated_by')->references('id')->on('users');
        });

        Schema::create('backup_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('backup_type', 30);
            $table->text('storage_location');
            $table->string('status', 20);
            $table->bigInteger('size_bytes')->nullable();
            $table->string('checksum', 128)->nullable();
            $table->dateTime('started_at', 6)->useCurrent();
            $table->dateTime('finished_at', 6)->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->text('error_message')->nullable();
            $table->uuid('triggered_by')->charset('ascii')->collation('ascii_bin')->nullable();

            $table->foreign('clinic_id', 'fk_backup_logs_clinic_id')->references('id')->on('clinics');
            $table->foreign('triggered_by', 'fk_backup_logs_triggered_by')->references('id')->on('users');
        });

        Schema::create('health_check_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('component', 80);
            $table->string('status', 20);
            $table->integer('response_time_ms')->nullable();
            $table->json('details')->default(new Expression('(JSON_OBJECT())'));
            $table->dateTime('checked_at', 6)->useCurrent();

            $table->rawIndex('`clinic_id`, `component`, `checked_at` DESC', 'health_check_component_idx');
            $table->foreign('clinic_id', 'fk_health_check_logs_clinic_id')->references('id')->on('clinics');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE integration_configs ADD CONSTRAINT chk_integration_configs_env CHECK (environment IN ('sandbox', 'production'))");
            DB::statement("ALTER TABLE integration_logs ADD CONSTRAINT chk_integration_logs_direction CHECK (direction IN ('inbound', 'outbound'))");
            DB::statement("ALTER TABLE integration_logs ADD CONSTRAINT chk_integration_logs_status CHECK (status IN ('started', 'succeeded', 'failed', 'retrying'))");
            DB::statement("ALTER TABLE outbox_events ADD CONSTRAINT chk_outbox_events_status CHECK (status IN ('pending', 'processing', 'published', 'failed', 'needs_review'))");
            DB::statement('ALTER TABLE outbox_events ADD CONSTRAINT chk_outbox_events_attempts CHECK (attempts >= 0)');
            DB::statement("ALTER TABLE backup_logs ADD CONSTRAINT chk_backup_logs_type CHECK (backup_type IN ('database', 'files', 'full'))");
            DB::statement("ALTER TABLE backup_logs ADD CONSTRAINT chk_backup_logs_status CHECK (status IN ('started', 'succeeded', 'failed', 'verified'))");
            DB::statement('ALTER TABLE backup_logs ADD CONSTRAINT chk_backup_logs_size CHECK (size_bytes IS NULL OR size_bytes >= 0)');
            DB::statement("ALTER TABLE health_check_logs ADD CONSTRAINT chk_health_check_logs_status CHECK (status IN ('healthy', 'degraded', 'unhealthy'))");
            DB::statement('ALTER TABLE health_check_logs ADD CONSTRAINT chk_health_check_logs_response_time CHECK (response_time_ms IS NULL OR response_time_ms >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('health_check_logs');
        Schema::dropIfExists('backup_logs');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integration_configs');
    }
};
