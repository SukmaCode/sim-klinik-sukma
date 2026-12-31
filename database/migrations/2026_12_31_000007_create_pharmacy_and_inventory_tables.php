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
        Schema::create('units', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('unit_code', 30);
            $table->string('unit_name', 80);
            $table->boolean('is_active')->default(true);

            $table->unique(['clinic_id', 'unit_code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_units_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('medicine_code', 60);
            $table->string('name', 180);
            $table->string('generic_name', 180)->nullable();
            $table->string('brand_name', 180)->nullable();
            $table->string('dosage_form', 80)->nullable();
            $table->string('strength', 80)->nullable();
            $table->uuid('base_unit_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('minimum_stock', 14, 3)->default(0);
            $table->boolean('is_prescription')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'medicine_code']);
            $table->unique(['clinic_id', 'id']);
            $table->index(['clinic_id', 'name'], 'medicines_name_idx');
            $table->foreign('clinic_id', 'fk_medicines_clinic_id')->references('id')->on('clinics');
            $table->foreign('base_unit_id', 'fk_medicines_base_unit_id')->references('id')->on('units');
        });

        Schema::create('medicine_units', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('unit_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('conversion_factor', 14, 4);
            $table->boolean('is_dispensing_unit')->default(false);

            $table->unique(['medicine_id', 'unit_id']);
            $table->foreign('medicine_id', 'fk_medicine_units_medicine_id')->references('id')->on('medicines');
            $table->foreign('unit_id', 'fk_medicine_units_unit_id')->references('id')->on('units');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('supplier_code', 60);
            $table->string('name', 180);
            $table->string('contact_name', 180)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'supplier_code']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_suppliers_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('purchase_order_no', 60);
            $table->uuid('supplier_id')->charset('ascii')->collation('ascii_bin');
            $table->string('status', 20)->default('draft');
            $table->dateTime('ordered_at', 6)->useCurrent();
            $table->date('expected_at')->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->uuid('created_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('approved_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'purchase_order_no']);
            $table->foreign('clinic_id', 'fk_purchase_orders_clinic_id')->references('id')->on('clinics');
            $table->foreign('supplier_id', 'fk_purchase_orders_supplier_id')->references('id')->on('suppliers');
            $table->foreign('created_by', 'fk_purchase_orders_created_by')->references('id')->on('users');
            $table->foreign('approved_by', 'fk_purchase_orders_approved_by')->references('id')->on('users');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('purchase_order_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('unit_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('quantity_ordered', 14, 3);
            $table->decimal('unit_cost', 18, 2);
            $table->decimal('quantity_received', 14, 3)->default(0);
            $table->decimal('line_total', 18, 2);

            $table->foreign('purchase_order_id', 'fk_purchase_order_items_purchase_order_id')->references('id')->on('purchase_orders');
            $table->foreign('medicine_id', 'fk_purchase_order_items_medicine_id')->references('id')->on('medicines');
            $table->foreign('unit_id', 'fk_purchase_order_items_unit_id')->references('id')->on('units');
        });

        Schema::create('medicine_batches', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->string('batch_number', 100);
            $table->date('expiry_date')->nullable();
            $table->date('received_date')->default(new Expression('(CURRENT_DATE)'));
            $table->uuid('supplier_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->decimal('unit_cost', 18, 2)->default(0);
            $table->decimal('on_hand_quantity', 14, 3)->default(0);
            $table->decimal('reserved_quantity', 14, 3)->default(0);
            $table->string('status', 20)->default('available');
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'medicine_id', 'batch_number']);
            $table->index(['clinic_id', 'medicine_id', 'expiry_date', 'received_date'], 'medicine_batches_fefo_idx');
            $table->foreign('clinic_id', 'fk_medicine_batches_clinic_id')->references('id')->on('clinics');
            $table->foreign('medicine_id', 'fk_medicine_batches_medicine_id')->references('id')->on('medicines');
            $table->foreign('supplier_id', 'fk_medicine_batches_supplier_id')->references('id')->on('suppliers');
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('receipt_number', 60);
            $table->uuid('purchase_order_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('supplier_id')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('received_at', 6)->useCurrent();
            $table->string('status', 20)->default('received');
            $table->text('notes')->nullable();
            $table->uuid('received_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'receipt_number']);
            $table->foreign('clinic_id', 'fk_goods_receipts_clinic_id')->references('id')->on('clinics');
            $table->foreign('purchase_order_id', 'fk_goods_receipts_purchase_order_id')->references('id')->on('purchase_orders');
            $table->foreign('supplier_id', 'fk_goods_receipts_supplier_id')->references('id')->on('suppliers');
            $table->foreign('received_by', 'fk_goods_receipts_received_by')->references('id')->on('users');
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('goods_receipt_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('purchase_order_item_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_batch_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('unit_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('quantity_received', 14, 3);
            $table->decimal('unit_cost', 18, 2);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('goods_receipt_id', 'fk_goods_receipt_items_goods_receipt_id')->references('id')->on('goods_receipts');
            $table->foreign('purchase_order_item_id', 'fk_goods_receipt_items_purchase_order_item_id')->references('id')->on('purchase_order_items');
            $table->foreign('medicine_id', 'fk_goods_receipt_items_medicine_id')->references('id')->on('medicines');
            $table->foreign('medicine_batch_id', 'fk_goods_receipt_items_medicine_batch_id')->references('id')->on('medicine_batches');
            $table->foreign('unit_id', 'fk_goods_receipt_items_unit_id')->references('id')->on('units');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_batch_id')->charset('ascii')->collation('ascii_bin');
            $table->string('movement_type', 30);
            $table->decimal('quantity_delta', 14, 3);
            $table->decimal('quantity_after', 14, 3)->nullable();
            $table->string('source_type', 60)->nullable();
            $table->uuid('source_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('reason')->nullable();
            $table->uuid('performed_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('occurred_at', 6)->useCurrent();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`medicine_batch_id`, `occurred_at` DESC', 'stock_movements_batch_idx');
            $table->rawIndex('`clinic_id`, `medicine_id`, `occurred_at` DESC', 'stock_movements_medicine_idx');
            $table->foreign('clinic_id', 'fk_stock_movements_clinic_id')->references('id')->on('clinics');
            $table->foreign('medicine_id', 'fk_stock_movements_medicine_id')->references('id')->on('medicines');
            $table->foreign('medicine_batch_id', 'fk_stock_movements_medicine_batch_id')->references('id')->on('medicine_batches');
            $table->foreign('performed_by', 'fk_stock_movements_performed_by')->references('id')->on('users');
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('opname_number', 60);
            $table->string('status', 20)->default('draft');
            $table->dateTime('counted_at', 6)->nullable();
            $table->uuid('counted_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->uuid('approved_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('approved_at', 6)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'opname_number']);
            $table->foreign('clinic_id', 'fk_stock_opnames_clinic_id')->references('id')->on('clinics');
            $table->foreign('counted_by', 'fk_stock_opnames_counted_by')->references('id')->on('users');
            $table->foreign('approved_by', 'fk_stock_opnames_approved_by')->references('id')->on('users');
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('stock_opname_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_batch_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('system_quantity', 14, 3);
            $table->decimal('counted_quantity', 14, 3);
            $table->decimal('variance_quantity', 14, 3)->storedAs('counted_quantity - system_quantity')->nullable();
            $table->text('notes')->nullable();

            $table->unique(['stock_opname_id', 'medicine_batch_id']);
            $table->foreign('stock_opname_id', 'fk_stock_opname_items_stock_opname_id')->references('id')->on('stock_opnames');
            $table->foreign('medicine_id', 'fk_stock_opname_items_medicine_id')->references('id')->on('medicines');
            $table->foreign('medicine_batch_id', 'fk_stock_opname_items_medicine_batch_id')->references('id')->on('medicine_batches');
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->string('prescription_number', 60);
            $table->uuid('prescribed_by')->charset('ascii')->collation('ascii_bin');
            $table->string('status', 25)->default('created');
            $table->dateTime('prescribed_at', 6)->useCurrent();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'prescription_number']);
            $table->foreign('clinic_id', 'fk_prescriptions_clinic_id')->references('id')->on('clinics');
            $table->foreign('visit_id', 'fk_prescriptions_visit_id')->references('id')->on('visits');
            $table->foreign('patient_id', 'fk_prescriptions_patient_id')->references('id')->on('patients');
            $table->foreign('prescribed_by', 'fk_prescriptions_prescribed_by')->references('id')->on('users');
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('prescription_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('quantity_prescribed', 14, 3);
            $table->uuid('unit_id')->charset('ascii')->collation('ascii_bin');
            $table->string('dosage', 180)->nullable();
            $table->string('frequency', 180)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->decimal('quantity_dispensed', 14, 3)->default(0);
            $table->string('status', 25)->default('pending');

            $table->foreign('prescription_id', 'fk_prescription_items_prescription_id')->references('id')->on('prescriptions');
            $table->foreign('medicine_id', 'fk_prescription_items_medicine_id')->references('id')->on('medicines');
            $table->foreign('unit_id', 'fk_prescription_items_unit_id')->references('id')->on('units');
        });

        Schema::create('dispensings', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('prescription_id')->charset('ascii')->collation('ascii_bin');
            $table->string('dispensing_number', 60);
            $table->string('status', 20)->default('processing');
            $table->uuid('dispensed_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('dispensed_at', 6)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'dispensing_number']);
            $table->foreign('clinic_id', 'fk_dispensings_clinic_id')->references('id')->on('clinics');
            $table->foreign('prescription_id', 'fk_dispensings_prescription_id')->references('id')->on('prescriptions');
            $table->foreign('dispensed_by', 'fk_dispensings_dispensed_by')->references('id')->on('users');
        });

        Schema::create('dispensing_items', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('dispensing_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('prescription_item_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medicine_batch_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('unit_id')->charset('ascii')->collation('ascii_bin');
            $table->decimal('quantity_dispensed', 14, 3);
            $table->decimal('unit_price_snapshot', 18, 2)->default(0);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('dispensing_id', 'fk_dispensing_items_dispensing_id')->references('id')->on('dispensings');
            $table->foreign('prescription_item_id', 'fk_dispensing_items_prescription_item_id')->references('id')->on('prescription_items');
            $table->foreign('medicine_id', 'fk_dispensing_items_medicine_id')->references('id')->on('medicines');
            $table->foreign('medicine_batch_id', 'fk_dispensing_items_medicine_batch_id')->references('id')->on('medicine_batches');
            $table->foreign('unit_id', 'fk_dispensing_items_unit_id')->references('id')->on('units');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE medicines ADD CONSTRAINT chk_medicines_min_stock CHECK (minimum_stock >= 0)');
            DB::statement('ALTER TABLE medicine_units ADD CONSTRAINT chk_medicine_units_factor CHECK (conversion_factor > 0)');
            DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT chk_purchase_orders_status CHECK (status IN ('draft', 'submitted', 'partially_received', 'received', 'cancelled'))");
            DB::statement('ALTER TABLE purchase_orders ADD CONSTRAINT chk_purchase_orders_subtotal CHECK (subtotal >= 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_qty_ordered CHECK (quantity_ordered > 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_unit_cost CHECK (unit_cost >= 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_qty_received CHECK (quantity_received >= 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_line_total CHECK (line_total >= 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_received_lte_ordered CHECK (quantity_received <= quantity_ordered)');
            DB::statement('ALTER TABLE medicine_batches ADD CONSTRAINT chk_medicine_batches_unit_cost CHECK (unit_cost >= 0)');
            DB::statement('ALTER TABLE medicine_batches ADD CONSTRAINT chk_medicine_batches_on_hand CHECK (on_hand_quantity >= 0)');
            DB::statement('ALTER TABLE medicine_batches ADD CONSTRAINT chk_medicine_batches_reserved CHECK (reserved_quantity >= 0)');
            DB::statement("ALTER TABLE medicine_batches ADD CONSTRAINT chk_medicine_batches_status CHECK (status IN ('available', 'quarantined', 'expired', 'depleted', 'recalled'))");
            DB::statement('ALTER TABLE medicine_batches ADD CONSTRAINT chk_medicine_batches_reserved_lte_on_hand CHECK (reserved_quantity <= on_hand_quantity)');
            DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT chk_goods_receipts_status CHECK (status IN ('draft', 'received', 'cancelled'))");
            DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT chk_gr_items_qty_received CHECK (quantity_received > 0)');
            DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT chk_gr_items_unit_cost CHECK (unit_cost >= 0)');
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('opening', 'purchase_receipt', 'dispensing', 'return_in', 'return_out', 'adjustment_in', 'adjustment_out', 'expired', 'damaged', 'stock_opname'))");
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_delta CHECK (quantity_delta <> 0)');
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_after CHECK (quantity_after IS NULL OR quantity_after >= 0)');
            DB::statement("ALTER TABLE stock_opnames ADD CONSTRAINT chk_stock_opnames_status CHECK (status IN ('draft', 'counting', 'pending_approval', 'approved', 'cancelled'))");
            DB::statement('ALTER TABLE stock_opname_items ADD CONSTRAINT chk_stock_opname_items_system CHECK (system_quantity >= 0)');
            DB::statement('ALTER TABLE stock_opname_items ADD CONSTRAINT chk_stock_opname_items_counted CHECK (counted_quantity >= 0)');
            DB::statement("ALTER TABLE prescriptions ADD CONSTRAINT chk_prescriptions_status CHECK (status IN ('created', 'queued', 'processing', 'partially_dispensed', 'dispensed', 'cancelled'))");
            DB::statement('ALTER TABLE prescription_items ADD CONSTRAINT chk_prescription_items_qty_prescribed CHECK (quantity_prescribed > 0)');
            DB::statement('ALTER TABLE prescription_items ADD CONSTRAINT chk_prescription_items_qty_dispensed CHECK (quantity_dispensed >= 0)');
            DB::statement("ALTER TABLE prescription_items ADD CONSTRAINT chk_prescription_items_status CHECK (status IN ('pending', 'partially_dispensed', 'dispensed', 'unavailable', 'cancelled'))");
            DB::statement('ALTER TABLE prescription_items ADD CONSTRAINT chk_prescription_items_dispensed_lte_prescribed CHECK (quantity_dispensed <= quantity_prescribed)');
            DB::statement("ALTER TABLE dispensings ADD CONSTRAINT chk_dispensings_status CHECK (status IN ('processing', 'partially_dispensed', 'dispensed', 'cancelled'))");
            DB::statement('ALTER TABLE dispensing_items ADD CONSTRAINT chk_dispensing_items_qty CHECK (quantity_dispensed > 0)');
            DB::statement('ALTER TABLE dispensing_items ADD CONSTRAINT chk_dispensing_items_price CHECK (unit_price_snapshot >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dispensing_items');
        Schema::dropIfExists('dispensings');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('medicine_batches');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('medicine_units');
        Schema::dropIfExists('medicines');
        Schema::dropIfExists('units');
    }
};
