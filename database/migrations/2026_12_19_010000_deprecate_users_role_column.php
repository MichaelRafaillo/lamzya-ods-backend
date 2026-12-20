<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Legacy users.role remains as a synced mirror of the primary Spatie role
 * for one release. Authorization must use Spatie roles/permissions only.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Document-only migration: column kept as mirror via StaffAccessService.
        // Safe no-op so deploy pipelines record the deprecation step.
        DB::table('rbac_audit_logs')->insert([
            'actor_id' => null,
            'action' => 'system.legacy_role_column_deprecated',
            'subject_type' => null,
            'subject_id' => null,
            'meta' => json_encode([
                'note' => 'users.role is a mirror only; Spatie RBAC is authoritative.',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('rbac_audit_logs')
            ->where('action', 'system.legacy_role_column_deprecated')
            ->delete();
    }
};
