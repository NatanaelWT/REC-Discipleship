<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'access_scope') || ! Schema::hasColumn('users', 'is_active')) {
            return;
        }

        DB::table('users')
            ->whereIn('access_scope', ['pelayan', 'worship_only'])
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally left as a no-op to avoid re-enabling removed role accounts.
    }
};
