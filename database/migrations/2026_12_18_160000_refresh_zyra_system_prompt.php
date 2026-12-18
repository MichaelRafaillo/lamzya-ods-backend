<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $prompt = (string) config('ai.default_system_prompt');

        if ($prompt === '' || ! DB::getSchemaBuilder()->hasTable('ai_settings')) {
            return;
        }

        DB::table('ai_settings')
            ->where('id', 1)
            ->update([
                'system_prompt' => $prompt,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally left blank — prompt content is not rolled back.
    }
};
