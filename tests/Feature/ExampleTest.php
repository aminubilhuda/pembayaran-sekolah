<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_login_page_loads(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertStatus(200);
    }

    public function test_production_seeder_creates_only_one_admin_and_forces_password_change(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEquals(1, User::count());
        $admin = User::firstOrFail();
        $this->assertEquals('abdira', $admin->username);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->must_change_password);

        // First login enforces password change before accessing dashboard
        $this->actingAs($admin)->get('/')->assertRedirect('/ganti-password');
    }
}
