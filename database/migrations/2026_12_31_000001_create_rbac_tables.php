<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['clinic_id', 'slug']);
            $table->unique(['clinic_id', 'id']);
            $table->foreign('clinic_id', 'fk_roles_clinic_id')->references('id')->on('clinics');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('name', 150)->unique();
            $table->string('module', 80);
            $table->text('description')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('id')->charset('ascii')->collation('ascii_bin')->primary();
            $table->uuid('clinic_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('user_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('role_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('assigned_by')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('assigned_at', 6)->useCurrent();

            $table->unique(['user_id', 'role_id']);
            $table->foreign(['clinic_id', 'user_id'], 'fk_user_roles_clinic_user')
                ->references(['clinic_id', 'id'])->on('users');
            $table->foreign(['clinic_id', 'role_id'], 'fk_user_roles_clinic_role')
                ->references(['clinic_id', 'id'])->on('roles');
            $table->foreign('clinic_id', 'fk_user_roles_clinic_id')->references('id')->on('clinics');
            $table->foreign('assigned_by', 'fk_user_roles_assigned_by')->references('id')->on('users');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->innoDb();
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_0900_as_ci');

            $table->uuid('role_id')->charset('ascii')->collation('ascii_bin');
            $table->uuid('permission_id')->charset('ascii')->collation('ascii_bin');
            $table->dateTime('granted_at', 6)->useCurrent();

            $table->primary(['role_id', 'permission_id']);
            $table->foreign('role_id', 'fk_role_permissions_role_id')->references('id')->on('roles');
            $table->foreign('permission_id', 'fk_role_permissions_permission_id')->references('id')->on('permissions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
