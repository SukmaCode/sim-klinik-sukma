<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('patient_number', 50);
            $table->string('full_name', 180);
            $table->string('preferred_name', 120)->nullable();
            $table->string('sex', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('place_of_birth', 120)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->string('blood_type', 5)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('updated_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'patient_number']);
            $table->unique(['clinic_id', 'id']);
            $table->index(['clinic_id', 'full_name'], 'patients_clinic_name_idx');
            $table->rawIndex('`clinic_id`, `created_at` DESC', 'patients_clinic_created_idx');
            $table->foreign('clinic_id', 'fk_patients_clinic_id')->references('id')->on('clinics');
            $table->foreign('created_by', 'fk_patients_created_by')->references('id')->on('users');
            $table->foreign('updated_by', 'fk_patients_updated_by')->references('id')->on('users');
        });

        Schema::create('patient_identifiers', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('identifier_type', 40);
            $table->string('identifier_hash', 128);
            $table->text('identifier_value_encrypted')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->unique(['clinic_id', 'identifier_type', 'identifier_hash'], 'patient_identifiers_clinic_type_hash_unique');
            $table->foreign(['clinic_id', 'patient_id'], 'fk_patient_identifiers_clinic_patient')
                ->references(['clinic_id', 'id'])->on('patients');
            $table->foreign('clinic_id', 'fk_patient_identifiers_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('patient_contacts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('contact_type', 30);
            $table->string('contact_name', 180)->nullable();
            $table->text('contact_value');
            $table->string('relationship', 80)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index('patient_id', 'patient_contacts_patient_idx');
            $table->foreign(['clinic_id', 'patient_id'], 'fk_patient_contacts_clinic_patient')
                ->references(['clinic_id', 'id'])->on('patients');
            $table->foreign('clinic_id', 'fk_patient_contacts_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('allergen', 180);
            $table->text('reaction')->nullable();
            $table->string('severity', 20)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('recorded_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('recorded_at', 6)->useCurrent();
            $table->boolean('is_active')->default(true);

            $table->foreign(['clinic_id', 'patient_id'], 'fk_patient_allergies_clinic_patient')
                ->references(['clinic_id', 'id'])->on('patients');
            $table->foreign('clinic_id', 'fk_patient_allergies_clinic_id')->references('id')->on('clinics');
            $table->foreign('recorded_by', 'fk_patient_allergies_recorded_by')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE patients ADD CONSTRAINT chk_patients_sex CHECK (sex IN ('male', 'female', 'unknown', 'not_recorded'))");
            DB::statement("ALTER TABLE patients ADD CONSTRAINT chk_patients_status CHECK (status IN ('active', 'inactive', 'deceased'))");
            DB::statement("ALTER TABLE patient_contacts ADD CONSTRAINT chk_patient_contacts_type CHECK (contact_type IN ('phone', 'email', 'emergency_contact', 'other'))");
            DB::statement("ALTER TABLE patient_allergies ADD CONSTRAINT chk_patient_allergies_severity CHECK (severity IN ('mild', 'moderate', 'severe', 'unknown'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_allergies');
        Schema::dropIfExists('patient_contacts');
        Schema::dropIfExists('patient_identifiers');
        Schema::dropIfExists('patients');
    }
};
