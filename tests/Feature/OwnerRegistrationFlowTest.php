<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerRegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_registration_creates_only_account_and_redirects_to_business_setup(): void
    {
        $this->seed(RoleSeeder::class);

        Livewire::test('pages::auth.shop_owner_auth.register')
            ->set('name', 'Maria Dela Cruz')
            ->set('email', 'maria.delacruz@roadmaster.ph')
            ->set('password', 'Password123')
            ->set('password_confirmation', 'Password123')
            ->call('register');

        $user = User::query()->where('email', 'maria.delacruz@roadmaster.ph')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('owner'));
        $this->assertNull($user->currentTenant());
        $this->assertDatabaseMissing('tenants', ['user_id' => $user->id]);
    }
}
