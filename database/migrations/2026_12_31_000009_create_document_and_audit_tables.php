<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_documents', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('visit_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('document_type', 60);
            $table->string('original_filename', 255);
            $table->string('storage_disk', 80)->default('private');
            $table->text('file_path');
            $table->string('mime_type', 120);
            $table->bigInteger('file_size_bytes');
            $table->char('sha256_hash', 64)->nullable();
            $table->uuid('uploaded_by')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('uploaded_at', 6)->useCurrent();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->text('notes')->nullable();

            $table->rawIndex('`patient_id`, `uploaded_at` DESC', 'patient_documents_patient_idx');
            $table->foreign('clinic_id', 'fk_patient_documents_clinic_id')->references('id')->on('clinics');
            $table->foreign('patient_id', 'fk_patient_documents_patient_id')->references('id')->on('patients');
            $table->foreign('visit_id', 'fk_patient_documents_visit_id')->references('id')->on('visits');
            $table->foreign('uploaded_by', 'fk_patient_documents_uploaded_by')->references('id')->on('users');
        });

        Schema::create('document_access_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('document_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('user_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('action', 20);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('accessed_at', 6)->useCurrent();

            $table->rawIndex('`document_id`, `accessed_at` DESC', 'document_access_logs_document_idx');
            $table->foreign('document_id', 'fk_document_access_logs_document_id')->references('id')->on('patient_documents');
            $table->foreign('user_id', 'fk_document_access_logs_user_id')->references('id')->on('users');
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('actor_user_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('actor_type', 30)->default('user');
            $table->string('action', 120);
            $table->string('module', 80);
            $table->string('record_type', 100)->nullable();
            $table->uuid('record_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`clinic_id`, `record_type`, `record_id`, `created_at` DESC', 'activity_logs_record_idx');
            $table->rawIndex('`clinic_id`, `actor_user_id`, `created_at` DESC', 'activity_logs_actor_idx');
            $table->foreign('clinic_id', 'fk_activity_logs_clinic_id')->references('id')->on('clinics');
            $table->foreign('actor_user_id', 'fk_activity_logs_actor_user_id')->references('id')->on('users');
        });

        Schema::create('access_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('user_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('accessed_module', 100);
            $table->string('action', 80);
            $table->string('record_type', 100)->nullable();
            $table->uuid('record_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->boolean('access_granted');
            $table->text('denial_reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->rawIndex('`clinic_id`, `record_type`, `record_id`, `created_at` DESC', 'access_logs_record_idx');
            $table->foreign('clinic_id', 'fk_access_logs_clinic_id')->references('id')->on('clinics');
            $table->foreign('user_id', 'fk_access_logs_user_id')->references('id')->on('users');
        });

        Schema::create('medical_record_access_logs', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('medical_record_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('patient_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('user_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('action', 20);
            $table->string('purpose', 180)->nullable();
            $table->boolean('access_granted')->default(true);
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('accessed_at', 6)->useCurrent();

            $table->rawIndex('`medical_record_id`, `accessed_at` DESC', 'medical_record_access_record_idx');
            $table->rawIndex('`patient_id`, `accessed_at` DESC', 'medical_record_access_patient_idx');
            $table->foreign('clinic_id', 'fk_medical_record_access_logs_clinic_id')->references('id')->on('clinics');
            $table->foreign('medical_record_id', 'fk_medical_record_access_logs_medical_record_id')->references('id')->on('medical_records');
            $table->foreign('patient_id', 'fk_medical_record_access_logs_patient_id')->references('id')->on('patients');
            $table->foreign('user_id', 'fk_medical_record_access_logs_user_id')->references('id')->on('users');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE patient_documents ADD CONSTRAINT chk_patient_documents_size CHECK (file_size_bytes >= 0)');
            DB::statement("ALTER TABLE document_access_logs ADD CONSTRAINT chk_document_access_logs_action CHECK (action IN ('view', 'download', 'upload', 'delete', 'restore'))");
            DB::statement("ALTER TABLE activity_logs ADD CONSTRAINT chk_activity_logs_actor_type CHECK (actor_type IN ('user', 'service', 'system'))");
            DB::statement("ALTER TABLE medical_record_access_logs ADD CONSTRAINT chk_medical_record_access_logs_action CHECK (action IN ('view', 'create', 'sign', 'amend', 'export', 'print'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_access_logs');
        Schema::dropIfExists('access_logs');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('patient_documents');
    }
};
