<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AccountTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounts_can_be_transferred_once_without_sessions_or_password_changes(): void
    {
        $dir = sys_get_temp_dir().'/transfer-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            $args = ['file' => "$dir/users.dcaccounts", '--key-file' => "$dir/users.dckey"];
            $staff = User::factory()->create(['avatar_path' => 'private.png', 'account_status' => 'approved']);
            $admin = User::factory()->create(['is_admin' => true, 'account_status' => 'approved']);
            $staff->forceFill(['approved_by' => $admin->id, 'approved_at' => now()])->save();
            User::factory()->create(['account_status' => 'suspended']);
            User::factory()->create(['account_status' => 'pending']);
            $this->artisan('accounts:export', $args)->assertSuccessful();
            $this->assertStringNotContainsString($staff->email, file_get_contents($args['file']));
            $this->artisan('accounts:export', $args)->assertFailed();
            DB::table('users')->delete();
            file_put_contents("$dir/wrong", base64_encode(random_bytes(32)));
            $this->artisan('accounts:import', ['--key-file' => "$dir/wrong"] + $args)->assertFailed();
            $this->assertDatabaseCount('users', 0);
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
            $this->artisan('accounts:import', $args)->assertSuccessful();
            $this->assertTrue($admin->fresh()->isAdmin());
            $this->assertDatabaseHas('users', ['account_status' => 'pending']);
            $this->assertDatabaseHas('users', ['account_status' => 'suspended']);
            $this->assertDatabaseHas('users', ['id' => $staff->id, 'approved_by' => $admin->id,
                'approved_at' => $staff->approved_at, 'password' => $staff->password, 'remember_token' => null, 'avatar_path' => null]);
            $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('workbooks.index'));
            $this->assertAuthenticatedAs($staff);
            $staff->update(['name' => 'Changed']);
            $this->artisan('accounts:import', $args)->assertFailed();
            $this->assertSame('Changed', $staff->fresh()->name);
            $this->assertDatabaseCount('users', 4);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
