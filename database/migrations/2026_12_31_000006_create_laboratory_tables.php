<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_tests', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('test_code', 60);
            $table->string('name', 180);
            $table->string('specimen_type', 100)->nullable();
            $table->string('default_unit', 40)->nullable();
            $table->string('reference_range', 180)->nullable();
            $table->decimal('default_price', 18, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'test_code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_lab_tests_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('lab_orders', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('order_number', 60);
            $table->uuid('ordered_by')->charset('ascii')->collation('ascii_bin');
            $table->string('status', 25)->default('ordered');
            $table->string('priority', 15)->default('routine');
            $table->dateTime('ordered_at', 6)->useCurrent();
            $table->dateTime('completed_at', 6)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'order_number']);
            $table->index(['clinic_id', 'status', 'ordered_at'], 'lab_orders_status_idx');
            $table->foreign('clinic_id', 'fk_lab_orders_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_lab_orders_visit_id')->references('id')->on('visits');
            $table->foreign('patient_id', 'fk_lab_orders_patient_id')->references('id')->on('patients');
            $table->foreign('ordered_by', 'fk_lab_orders_ordered_by')->references('id')->on('users');
        });

        Schema::create('lab_samples', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('lab_order_id')->charset('ascii')->collation('ascii_bin');
            $table->string('sample_code', 60);
            $table->string('specimen_type', 100);
            $table->string('status', 25)->default('pending');
            $table->uuid('collected_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('collected_at', 6)->nullable();
            $table->uuid('received_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'sample_code']);
            $table->foreign('clinic_id', 'fk_lab_samples_clinic_id')->references('id')->on('clinics');
            $table->foreign('lab_order_id', 'fk_lab_samples_lab_order_id')->references('id')->on('lab_orders');
            $table->foreign('collected_by', 'fk_lab_samples_collected_by')->references('id')->on('users');
            $table->foreign('received_by', 'fk_lab_samples_received_by')->references('id')->on('users');
        });

        Schema::create('lab_order_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('lab_order_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('lab_test_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('sample_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('test_name_snapshot', 180);
            $table->decimal('price_snapshot', 18, 2)->default(0);
            $table->string('status', 25)->default('ordered');
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->foreign('lab_order_id', 'fk_lab_order_items_lab_order_id')->references('id')->on('lab_orders');
            $table->foreign('lab_test_id', 'fk_lab_order_items_lab_test_id')->references('id')->on('lab_tests');
            $table->foreign('sample_id', 'fk_lab_order_items_sample_id')->references('id')->on('lab_samples');
        });

        Schema::create('lab_results', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('lab_order_item_id')->charset('ascii')->collation('ascii_bin')->unique();
            $table->text('result_text')->nullable();
            $table->decimal('result_numeric', 18, 6)->nullable();
            $table->string('result_unit', 40)->nullable();
            $table->decimal('reference_min', 18, 6)->nullable();
            $table->decimal('reference_max', 18, 6)->nullable();
            $table->string('qualitative_flag', 30)->nullable();
            $table->text('interpretation')->nullable();
            $table->string('status', 15)->default('draft');
            $table->uuid('entered_by')->charset('ascii')->collation('ascii_bin');
            $table->uuid('validated_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('entered_at', 6)->useCurrent();
            $table->dateTime('validated_at', 6)->nullable();

            $table->foreign('lab_order_item_id', 'fk_lab_results_lab_order_item_id')->references('id')->on('lab_order_items');
            $table->foreign('entered_by', 'fk_lab_results_entered_by')->references('id')->on('users');
            $table->foreign('validated_by', 'fk_lab_results_validated_by')->references('id')->on('users');
        });

        Schema::create('lab_result_versions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('lab_result_id')->charset('ascii')->collation('ascii_bin');
            $table->integer('version_number');
            $table->json('previous_result');
            $table->json('corrected_result');
            $table->text('correction_reason');
            $table->uuid('corrected_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('corrected_at', 6)->useCurrent();

            $table->unique(['lab_result_id', 'version_number']);
            $table->foreign('lab_result_id', 'fk_lab_result_versions_lab_result_id')->references('id')->on('lab_results');
            $table->foreign('corrected_by', 'fk_lab_result_versions_corrected_by')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE lab_tests ADD CONSTRAINT chk_lab_tests_default_price CHECK (default_price >= 0)');
            DB::statement("ALTER TABLE lab_orders ADD CONSTRAINT chk_lab_orders_status CHECK (status IN ('ordered', 'sample_collected', 'processing', 'validated', 'cancelled', 'rejected', 'needs_recollection'))");
            DB::statement("ALTER TABLE lab_orders ADD CONSTRAINT chk_lab_orders_priority CHECK (priority IN ('routine', 'urgent'))");
            DB::statement("ALTER TABLE lab_samples ADD CONSTRAINT chk_lab_samples_status CHECK (status IN ('pending', 'collected', 'received', 'rejected', 'processing', 'completed', 'needs_recollection'))");
            DB::statement('ALTER TABLE lab_order_items ADD CONSTRAINT chk_lab_order_items_price CHECK (price_snapshot >= 0)');
            DB::statement("ALTER TABLE lab_order_items ADD CONSTRAINT chk_lab_order_items_status CHECK (status IN ('ordered', 'sample_collected', 'processing', 'validated', 'cancelled', 'rejected', 'needs_recollection'))");
            DB::statement("ALTER TABLE lab_results ADD CONSTRAINT chk_lab_results_status CHECK (status IN ('draft', 'validated', 'corrected'))");
            DB::statement('ALTER TABLE lab_results ADD CONSTRAINT chk_lab_results_reference_range CHECK (reference_min IS NULL OR reference_max IS NULL OR reference_max >= reference_min)');
            DB::statement("ALTER TABLE lab_results ADD CONSTRAINT chk_lab_results_validated CHECK ((status = 'draft') OR (validated_by IS NOT NULL AND validated_at IS NOT NULL))");
            DB::statement('ALTER TABLE lab_result_versions ADD CONSTRAINT chk_lab_result_versions_version CHECK (version_number > 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_result_versions');
        Schema::dropIfExists('lab_results');
        Schema::dropIfExists('lab_order_items');
        Schema::dropIfExists('lab_samples');
        Schema::dropIfExists('lab_orders');
        Schema::dropIfExists('lab_tests');
    }
};
