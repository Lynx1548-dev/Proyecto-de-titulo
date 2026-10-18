<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertRedirect(route('filament.admin.auth.profile'));
        $this->get(route('filament.admin.auth.profile'))->assertOk();
    }

    public function test_profile_information_can_be_updated_with_current_password_when_email_changes(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'current_password' => 'password',
                'role' => 'admin',
                'is_active' => false,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_email_cannot_be_changed_without_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $originalName = $user->name;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => 'Changed Name',
            'email' => 'new@example.com',
        ])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame($originalName, $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_cannot_be_changed_with_an_incorrect_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => 'Changed Name',
            'email' => 'new@example.com',
            'current_password' => 'incorrect-password',
        ])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_requires_current_password_to_change_email(): void
    {
        $user = User::factory()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame($user->email, $user->fresh()->email);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('new@example.com', $user->fresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
