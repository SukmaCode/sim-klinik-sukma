<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practitioners', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('user_id')->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('practitioner_type', 30);
            $table->string('license_number', 100)->nullable();
            $table->string('specialty', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_practitioners_clinic_id')->references('id')->on('clinics');
            $table->foreign('user_id', 'fk_practitioners_user_id')->references('id')->on('users');
        });

        Schema::create('service_catalog', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('service_code', 60);
            $table->string('name', 180);
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->decimal('default_price', 18, 2)->default(0);
            $table->boolean('is_billable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'service_code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_service_catalog_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('practitioner_id')->charset('ascii')->collation('ascii_bin');
            $table->smallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->smallInteger('slot_duration_min')->nullable();
            $table->integer('quota')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['practitioner_id', 'day_of_week', 'is_active'], 'doctor_schedules_practitioner_idx');
            $table->foreign('clinic_id', 'fk_doctor_schedules_clinic_id')->references('id')->on('clinics');
            $table->foreign('practitioner_id', 'fk_doctor_schedules_practitioner_id')->references('id')->on('practitioners');
        });

        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('practitioner_id')->charset('ascii')->collation('ascii_bin');
            $table->date('exception_date');
            $table->string('exception_type', 20);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->text('reason')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('clinic_id', 'fk_schedule_exceptions_clinic_id')->references('id')->on('clinics');
            $table->foreign('practitioner_id', 'fk_schedule_exceptions_practitioner_id')->references('id')->on('practitioners');
            $table->foreign('created_by', 'fk_schedule_exceptions_created_by')->references('id')->on('users');
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('appointment_number', 50);
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('practitioner_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('service_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('scheduled_at', 6);
            $table->smallInteger('duration_min')->nullable();
            $table->string('status', 25)->default('booked');
            $table->string('booking_source', 20)->default('walk_in');
            $table->text('notes')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('cancelled_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'appointment_number']);
            $table->index(['clinic_id', 'scheduled_at', 'status'], 'appointments_schedule_idx');
            $table->rawIndex('`patient_id`, `scheduled_at` DESC', 'appointments_patient_idx');
            $table->foreign(['clinic_id', 'patient_id'], 'fk_appointments_clinic_patient')
                ->references(['clinic_id', 'id'])->on('patients');
            $table->foreign('clinic_id', 'fk_appointments_clinic_id')->references('id')->on('clinics');
            $table->foreign('practitioner_id', 'fk_appointments_practitioner_id')->references('id')->on('practitioners');
            $table->foreign('service_id', 'fk_appointments_service_id')->references('id')->on('service_catalog');
            $table->foreign('created_by', 'fk_appointments_created_by')->references('id')->on('users');
            $table->foreign('cancelled_by', 'fk_appointments_cancelled_by')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE practitioners ADD CONSTRAINT chk_practitioners_type CHECK (practitioner_type IN ('doctor', 'nurse', 'pharmacist', 'laboratory', 'other'))");
            DB::statement('ALTER TABLE service_catalog ADD CONSTRAINT chk_service_catalog_default_price CHECK (default_price >= 0)');
            DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT chk_doctor_schedules_day CHECK (day_of_week BETWEEN 0 AND 6)');
            DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT chk_doctor_schedules_slot CHECK (slot_duration_min > 0)');
            DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT chk_doctor_schedules_quota CHECK (quota IS NULL OR quota > 0)');
            DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT chk_doctor_schedules_time CHECK (end_time > start_time)');
            DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT chk_doctor_schedules_effective CHECK (effective_until IS NULL OR effective_from IS NULL OR effective_until >= effective_from)');
            DB::statement("ALTER TABLE schedule_exceptions ADD CONSTRAINT chk_schedule_exceptions_type CHECK (exception_type IN ('unavailable', 'custom_hours'))");
            DB::statement("ALTER TABLE schedule_exceptions ADD CONSTRAINT chk_schedule_exceptions_hours CHECK ((exception_type = 'unavailable') OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time))");
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT chk_appointments_duration CHECK (duration_min IS NULL OR duration_min > 0)');
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT chk_appointments_status CHECK (status IN ('booked', 'confirmed', 'arrived', 'completed', 'cancelled', 'no_show'))");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT chk_appointments_booking_source CHECK (booking_source IN ('online', 'phone', 'walk_in', 'staff'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('schedule_exceptions');
        Schema::dropIfExists('doctor_schedules');
        Schema::dropIfExists('service_catalog');
        Schema::dropIfExists('practitioners');
    }
};
