<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->decimal('default_selling_price', 18, 2)->default(0)->after('minimum_stock');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->uuid('merged_into_patient_id')->charset('ascii')->collation('ascii_bin')->nullable()->after('status');
            $table->dateTime('merged_at', 6)->nullable()->after('merged_into_patient_id');
            $table->uuid('merged_by')->charset('ascii')->collation('ascii_bin')->nullable()->after('merged_at');

            $table->foreign('merged_into_patient_id', 'fk_patients_merged_into')->references('id')->on('patients');
            $table->foreign('merged_by', 'fk_patients_merged_by')->references('id')->on('users');
        });

        Schema::table('dispensings', function (Blueprint $table) {
            $table->uuid('cancelled_by')->charset('ascii')->collation('ascii_bin')->nullable()->after('notes');
            $table->dateTime('cancelled_at', 6)->nullable()->after('cancelled_by');
            $table->text('cancellation_reason')->nullable()->after('cancelled_at');

            $table->foreign('cancelled_by', 'fk_dispensings_cancelled_by')->references('id')->on('users');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('mfa_enabled')->default(false)->after('status');
            $table->text('mfa_secret_encrypted')->nullable()->after('mfa_enabled');
            $table->text('mfa_recovery_codes_encrypted')->nullable()->after('mfa_secret_encrypted');
            $table->dateTime('mfa_confirmed_at', 6)->nullable()->after('mfa_recovery_codes_encrypted');
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->index(['clinic_id', 'status', 'prescribed_at'], 'prescriptions_clinic_status_idx');
        });

        Schema::table('patient_allergies', function (Blueprint $table) {
            $table->index(['patient_id', 'is_active'], 'patient_allergies_active_idx');
        });

        Schema::table('medicine_batches', function (Blueprint $table) {
            $table->index(
                ['clinic_id', 'medicine_id', 'status', 'expiry_date', 'received_date'],
                'medicine_batches_fefo_status_idx',
            );
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE medicines ADD CONSTRAINT chk_medicines_selling_price CHECK (default_selling_price >= 0)');
            DB::statement('ALTER TABLE patients DROP CHECK chk_patients_status');
            DB::statement("ALTER TABLE patients ADD CONSTRAINT chk_patients_status CHECK (status IN ('active', 'inactive', 'deceased', 'merged'))");
            DB::statement("ALTER TABLE patients ADD CONSTRAINT chk_patients_merge_consistency CHECK ((status <> 'merged') OR (merged_into_patient_id IS NOT NULL AND merged_into_patient_id <> id AND merged_at IS NOT NULL))");
            DB::statement('ALTER TABLE users ADD CONSTRAINT chk_users_login_identifier CHECK (email IS NOT NULL OR username IS NOT NULL)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE users DROP CHECK chk_users_login_identifier');
            DB::statement('ALTER TABLE patients DROP CHECK chk_patients_merge_consistency');
            DB::statement('ALTER TABLE patients DROP CHECK chk_patients_status');
            DB::statement("ALTER TABLE patients ADD CONSTRAINT chk_patients_status CHECK (status IN ('active', 'inactive', 'deceased'))");
            DB::statement('ALTER TABLE medicines DROP CHECK chk_medicines_selling_price');
        }

        Schema::table('medicine_batches', function (Blueprint $table) {
            $table->dropIndex('medicine_batches_fefo_status_idx');
        });

        Schema::table('patient_allergies', function (Blueprint $table) {
            $table->dropIndex('patient_allergies_active_idx');
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropIndex('prescriptions_clinic_status_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'mfa_enabled',
                'mfa_secret_encrypted',
                'mfa_recovery_codes_encrypted',
                'mfa_confirmed_at',
            ]);
        });

        Schema::table('dispensings', function (Blueprint $table) {
            $table->dropForeign('fk_dispensings_cancelled_by');
            $table->dropColumn(['cancelled_by', 'cancelled_at', 'cancellation_reason']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropForeign('fk_patients_merged_into');
            $table->dropForeign('fk_patients_merged_by');
            $table->dropColumn(['merged_into_patient_id', 'merged_at', 'merged_by']);
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->dropColumn('default_selling_price');
        });
    }
};
