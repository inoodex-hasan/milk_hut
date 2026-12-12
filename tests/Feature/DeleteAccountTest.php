<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Jetstream\Features;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_accounts_can_be_deleted(): void
    {
        if (! Features::hasAccountDeletionFeatures()) {
            $this->markTestSkipped('Account deletion is not enabled.');
        }

        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('current-user.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_before_account_can_be_deleted(): void
    {
        if (! Features::hasAccountDeletionFeatures()) {
            $this->markTestSkipped('Account deletion is not enabled.');
        }

        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('current-user.destroy'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }
}
