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
        Schema::create('medical_records', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('record_type', 30);
            $table->uuid('author_user_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('signed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->text('notes')->nullable();
            $table->json('structured_data')->default(new Expression('(JSON_OBJECT())'));
            $table->string('status', 15)->default('draft');
            $table->dateTime('recorded_at', 6)->useCurrent();
            $table->dateTime('signed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['visit_id', 'recorded_at'], 'medical_records_visit_idx');
            $table->rawIndex('`patient_id`, `recorded_at` DESC', 'medical_records_patient_idx');
            $table->foreign('clinic_id', 'fk_medical_records_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_medical_records_visit_id')->references('id')->on('visits');
            $table->foreign('patient_id', 'fk_medical_records_patient_id')->references('id')->on('patients');
            $table->foreign('author_user_id', 'fk_medical_records_author_user_id')->references('id')->on('users');
            $table->foreign('signed_by', 'fk_medical_records_signed_by')->references('id')->on('users');
        });

        Schema::create('medical_record_amendments', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('medical_record_id')->charset('ascii')->collation('ascii_bin');
            $table->integer('version_number');
            $table->text('reason');
            $table->json('previous_content');
            $table->json('amended_content');
            $table->uuid('amended_by')->charset('ascii')->collation('ascii_bin');
            $table->uuid('reviewed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('amended_at', 6)->useCurrent();

            $table->unique(['medical_record_id', 'version_number'], 'mr_amendments_record_version_unique');
            $table->foreign('medical_record_id', 'fk_medical_record_amendments_medical_record_id')->references('id')->on('medical_records');
            $table->foreign('amended_by', 'fk_medical_record_amendments_amended_by')->references('id')->on('users');
            $table->foreign('reviewed_by', 'fk_medical_record_amendments_reviewed_by')->references('id')->on('users');
        });

        Schema::create('vital_signs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('recorded_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('measured_at', 6)->useCurrent();
            $table->decimal('systolic_mmhg', 6, 2)->nullable();
            $table->decimal('diastolic_mmhg', 6, 2)->nullable();
            $table->decimal('heart_rate_bpm', 6, 2)->nullable();
            $table->decimal('respiratory_rate', 6, 2)->nullable();
            $table->decimal('temperature_c', 5, 2)->nullable();
            $table->decimal('oxygen_saturation', 5, 2)->nullable();
            $table->decimal('weight_kg', 7, 3)->nullable();
            $table->decimal('height_cm', 7, 2)->nullable();
            $table->decimal('bmi', 6, 2)->nullable();
            $table->smallInteger('pain_scale')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`visit_id`, `measured_at` DESC', 'vital_signs_visit_idx');
            $table->foreign('clinic_id', 'fk_vital_signs_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_vital_signs_visit_id')->references('id')->on('visits');
            $table->foreign('patient_id', 'fk_vital_signs_patient_id')->references('id')->on('patients');
            $table->foreign('recorded_by', 'fk_vital_signs_recorded_by')->references('id')->on('users');
        });

        Schema::create('diagnoses', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medical_record_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('diagnosis_code', 40)->nullable();
            $table->string('coding_system', 40)->nullable();
            $table->string('diagnosis_name', 220);
            $table->string('diagnosis_type', 20)->default('secondary');
            $table->text('notes')->nullable();
            $table->uuid('recorded_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('recorded_at', 6)->useCurrent();

            $table->index(['visit_id', 'diagnosis_type'], 'diagnoses_visit_idx');
            $table->foreign('clinic_id', 'fk_diagnoses_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_diagnoses_visit_id')->references('id')->on('visits');
            $table->foreign('medical_record_id', 'fk_diagnoses_medical_record_id')->references('id')->on('medical_records');
            $table->foreign('recorded_by', 'fk_diagnoses_recorded_by')->references('id')->on('users');
        });

        Schema::create('clinical_actions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medical_record_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('action_code', 50)->nullable();
            $table->string('action_name', 220);
            $table->uuid('performed_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('performed_at', 6)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('clinic_id', 'fk_clinical_actions_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_clinical_actions_visit_id')->references('id')->on('visits');
            $table->foreign('medical_record_id', 'fk_clinical_actions_medical_record_id')->references('id')->on('medical_records');
            $table->foreign('performed_by', 'fk_clinical_actions_performed_by')->references('id')->on('practitioners');
            $table->foreign('created_by', 'fk_clinical_actions_created_by')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE medical_records ADD CONSTRAINT chk_medical_records_type CHECK (record_type IN ('nursing_assessment', 'doctor_note', 'procedure_note', 'discharge_note', 'other'))");
            DB::statement("ALTER TABLE medical_records ADD CONSTRAINT chk_medical_records_status CHECK (status IN ('draft', 'signed', 'voided'))");
            DB::statement("ALTER TABLE medical_records ADD CONSTRAINT chk_medical_records_signed CHECK ((status <> 'signed') OR (signed_by IS NOT NULL AND signed_at IS NOT NULL))");
            DB::statement('ALTER TABLE medical_record_amendments ADD CONSTRAINT chk_medical_record_amendments_version CHECK (version_number > 1)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_systolic CHECK (systolic_mmhg IS NULL OR systolic_mmhg > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_diastolic CHECK (diastolic_mmhg IS NULL OR diastolic_mmhg > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_hr CHECK (heart_rate_bpm IS NULL OR heart_rate_bpm > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_rr CHECK (respiratory_rate IS NULL OR respiratory_rate > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_spo2 CHECK (oxygen_saturation IS NULL OR oxygen_saturation BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_weight CHECK (weight_kg IS NULL OR weight_kg > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_height CHECK (height_cm IS NULL OR height_cm > 0)');
            DB::statement('ALTER TABLE vital_signs ADD CONSTRAINT chk_vital_signs_pain CHECK (pain_scale IS NULL OR pain_scale BETWEEN 0 AND 10)');
            DB::statement("ALTER TABLE diagnoses ADD CONSTRAINT chk_diagnoses_type CHECK (diagnosis_type IN ('primary', 'secondary', 'working'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_actions');
        Schema::dropIfExists('diagnoses');
        Schema::dropIfExists('vital_signs');
        Schema::dropIfExists('medical_record_amendments');
        Schema::dropIfExists('medical_records');
    }
};
