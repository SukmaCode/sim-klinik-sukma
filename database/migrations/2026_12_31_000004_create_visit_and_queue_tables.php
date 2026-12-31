<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('visit_number', 50);
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('appointment_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('primary_practitioner_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('visit_type', 20)->default('outpatient');
            $table->string('registration_type', 20)->default('walk_in');
            $table->string('payment_guarantee', 30)->nullable();
            $table->text('chief_complaint')->nullable();
            $table->string('status', 30)->default('registered');
            $table->dateTime('registered_at', 6)->useCurrent();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('updated_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'visit_number']);
            $table->rawIndex('`patient_id`, `registered_at` DESC', 'visits_patient_idx');
            $table->rawIndex('`clinic_id`, `status`, `registered_at` DESC', 'visits_clinic_status_idx');
            $table->foreign(['clinic_id', 'patient_id'], 'fk_visits_clinic_patient')
                ->references(['clinic_id', 'id'])->on('patients');
            $table->foreign('clinic_id', 'fk_visits_clinic_id')->references('id')->on('clinics');
            $table->foreign('appointment_id', 'fk_visits_appointment_id')->references('id')->on('appointments');
            $table->foreign('primary_practitioner_id', 'fk_visits_primary_practitioner_id')->references('id')->on('practitioners');
            $table->foreign('created_by', 'fk_visits_created_by')->references('id')->on('users');
            $table->foreign('updated_by', 'fk_visits_updated_by')->references('id')->on('users');
        });

        Schema::create('visit_services', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('service_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('performed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->string('status', 20)->default('ordered');
            $table->dateTime('performed_at', 6)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['visit_id', 'status'], 'visit_services_visit_idx');
            $table->foreign('clinic_id', 'fk_visit_services_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_visit_services_visit_id')->references('id')->on('visits');
            $table->foreign('service_id', 'fk_visit_services_service_id')->references('id')->on('service_catalog');
            $table->foreign('performed_by', 'fk_visit_services_performed_by')->references('id')->on('practitioners');
            $table->foreign('created_by', 'fk_visit_services_created_by')->references('id')->on('users');
        });

        Schema::create('queue_types', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('service_area', 60);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_queue_types_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('queue_entries', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('queue_type_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->date('queue_date');
            $table->integer('queue_number');
            $table->string('display_number', 30);
            $table->smallInteger('priority_level')->default(0);
            $table->string('status', 20)->default('waiting');
            $table->dateTime('called_at', 6)->nullable();
            $table->dateTime('serving_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'queue_type_id', 'queue_date', 'queue_number'], 'queue_entries_clinic_type_date_number_unique');
            $table->unique(['visit_id', 'queue_type_id']);
            $table->rawIndex('`clinic_id`, `queue_type_id`, `queue_date`, `status`, `priority_level` DESC, `queue_number`', 'queue_entries_display_idx');
            $table->foreign('clinic_id', 'fk_queue_entries_clinic_id')->references('id')->on('clinics');
            $table->foreign('queue_type_id', 'fk_queue_entries_queue_type_id')->references('id')->on('queue_types');
            $table->foreign('visit_id', 'fk_queue_entries_visit_id')->references('id')->on('visits');
            $table->foreign('created_by', 'fk_queue_entries_created_by')->references('id')->on('users');
        });

        Schema::create('queue_calls', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('queue_entry_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('called_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('call_type', 20);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`queue_entry_id`, `created_at` DESC', 'queue_calls_entry_idx');
            $table->foreign('queue_entry_id', 'fk_queue_calls_queue_entry_id')->references('id')->on('queue_entries');
            $table->foreign('called_by', 'fk_queue_calls_called_by')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE visits ADD CONSTRAINT chk_visits_type CHECK (visit_type IN ('outpatient', 'inpatient', 'other'))");
            DB::statement("ALTER TABLE visits ADD CONSTRAINT chk_visits_registration_type CHECK (registration_type IN ('appointment', 'walk_in'))");
            DB::statement("ALTER TABLE visits ADD CONSTRAINT chk_visits_status CHECK (status IN ('draft', 'registered', 'waiting', 'in_service', 'follow_up_required', 'ready_to_close', 'completed', 'cancelled', 'no_show', 'referred'))");
            DB::statement('ALTER TABLE visit_services ADD CONSTRAINT chk_visit_services_qty CHECK (quantity > 0)');
            DB::statement('ALTER TABLE visit_services ADD CONSTRAINT chk_visit_services_price CHECK (unit_price >= 0)');
            DB::statement('ALTER TABLE visit_services ADD CONSTRAINT chk_visit_services_discount CHECK (discount_amount >= 0)');
            DB::statement('ALTER TABLE visit_services ADD CONSTRAINT chk_visit_services_total CHECK (line_total >= 0)');
            DB::statement("ALTER TABLE visit_services ADD CONSTRAINT chk_visit_services_status CHECK (status IN ('ordered', 'in_progress', 'completed', 'cancelled'))");
            DB::statement('ALTER TABLE queue_entries ADD CONSTRAINT chk_queue_entries_number CHECK (queue_number > 0)');
            DB::statement('ALTER TABLE queue_entries ADD CONSTRAINT chk_queue_entries_priority CHECK (priority_level >= 0)');
            DB::statement("ALTER TABLE queue_entries ADD CONSTRAINT chk_queue_entries_status CHECK (status IN ('waiting', 'called', 'serving', 'completed', 'skipped', 'cancelled'))");
            DB::statement("ALTER TABLE queue_calls ADD CONSTRAINT chk_queue_calls_type CHECK (call_type IN ('call', 'recall', 'skip', 'start', 'complete', 'cancel', 'priority_change'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_calls');
        Schema::dropIfExists('queue_entries');
        Schema::dropIfExists('queue_types');
        Schema::dropIfExists('visit_services');
        Schema::dropIfExists('visits');
    }
};
