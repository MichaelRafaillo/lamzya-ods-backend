<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->string('label')->nullable()->after('name');
            $table->text('description')->nullable()->after('label');
            $table->boolean('is_system')->default(false)->after('description');
            $table->boolean('is_active')->default(true)->after('is_system');
            $table->foreignId('created_by')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('module')->nullable()->after('name');
            $table->string('label')->nullable()->after('module');
            $table->text('description')->nullable()->after('label');
            $table->boolean('is_sensitive')->default(false)->after('description');
        });

        Schema::create('rbac_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbac_audit_logs');

        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropColumn(['module', 'label', 'description', 'is_sensitive']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['label', 'description', 'is_system', 'is_active']);
        });
    }
};
