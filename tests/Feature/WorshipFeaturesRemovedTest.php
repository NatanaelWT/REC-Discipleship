<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Branches\BranchCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorshipFeaturesRemovedTest extends TestCase
{
    public function test_worship_routes_return_not_found(): void
    {
        $this->get('/ibadah/penatalayan')->assertNotFound();
        $this->post('/ibadah/penatalayan')->assertNotFound();
        $this->get('/ibadah/penatalayan/gambar')->assertNotFound();
        $this->delete('/ibadah/penatalayan/2026-06')->assertNotFound();
        $this->get('/index.php?page=worship_penatalayan')->assertNotFound();
    }

    public function test_developer_sidebar_and_user_management_exclude_worship_and_steward_role(): void
    {
        $this->createAuthTables();
        $developer = User::query()->create([
            'username' => 'developer',
            'password' => Hash::make('secret-dev'),
            'branch_id' => null,
            'access_scope' => 'developer',
            'is_active' => true,
        ]);
        User::query()->create([
            'username' => 'legacy_steward',
            'password' => Hash::make('secret-steward'),
            'branch_id' => null,
            'access_scope' => 'pelayan',
            'is_active' => false,
        ]);

        $this->actingAs($developer);

        $this->get('/developer')
            ->assertOk()
            ->assertDontSee('Ibadah Umum')
            ->assertDontSee('/ibadah/penatalayan', false);

        $this->get('/developer/users')
            ->assertOk()
            ->assertDontSee('value="pelayan"', false)
            ->assertDontSee('legacy_steward');

        $this->post('/developer/users', [
            'username' => 'new_steward',
            'password' => 'secret123',
            'access_scope' => 'pelayan',
            'is_active' => '1',
        ])->assertRedirect('/developer/users?error=role_invalid');

        $this->assertDatabaseMissing('users', ['username' => 'new_steward']);
    }

    public function test_legacy_steward_account_cannot_log_in_even_if_still_present_in_database(): void
    {
        $this->createAuthTables();
        User::query()->create([
            'username' => 'legacy_steward',
            'password' => Hash::make('secret-steward'),
            'branch_id' => null,
            'access_scope' => 'pelayan',
            'is_active' => true,
        ]);

        $this->post('/login', [
            'username' => 'legacy_steward',
            'password' => 'secret-steward',
        ])->assertRedirect('/login?error=1');

        $this->assertGuest();
    }

    public function test_deactivation_migration_safely_disables_only_steward_accounts(): void
    {
        $this->createAuthTables();
        DB::table('users')->insert([
            [
                'username' => 'keziaae',
                'password' => Hash::make('secret'),
                'branch_id' => null,
                'access_scope' => 'pelayan',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'username' => 'rec_kutisari',
                'password' => Hash::make('secret'),
                'branch_id' => 1,
                'access_scope' => 'pemuridan_cabang',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'username' => 'developer',
                'password' => Hash::make('secret'),
                'branch_id' => null,
                'access_scope' => 'developer',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $migration = require database_path('migrations/2026_11_27_000001_deactivate_removed_steward_users.php');
        $migration->up();

        $this->assertDatabaseHas('users', ['username' => 'keziaae', 'is_active' => false]);
        $this->assertDatabaseHas('users', ['username' => 'rec_kutisari', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['username' => 'developer', 'is_active' => true]);
    }

    private function createAuthTables(): void
    {
        foreach (['konfigurasi', 'percobaan_login', 'cabang', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username', 120)->nullable()->unique();
            $table->string('password');
            $table->rememberToken();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('access_scope', 80)->default('pemuridan_cabang');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('percobaan_login', function (Blueprint $table): void {
            $table->id();
            $table->string('attempt_key', 120)->unique();
            $table->unsignedInteger('failed_attempt_count')->default(0);
            $table->timestamp('window_started_at')->nullable();
            $table->timestamp('locked_until_at')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cabang', function (Blueprint $table): void {
            $table->id();
            $table->string('label')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('konfigurasi', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->string('updated_by', 120)->nullable();
            $table->timestamps();
        });

        DB::table('cabang')->insert([
            'label' => 'Kutisari',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(BranchCatalog::class)->clearCache();
    }
}
