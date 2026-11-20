<?php

namespace Tests\Feature;

use App\Filament\Auth\EditProfile;
use App\Models\User;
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
        $this->get(route('filament.admin.auth.profile'))->assertOk()->assertSeeLivewire(EditProfile::class);
    }

    public function test_web_profile_accepts_a_150_character_name(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('N', 150);

        $this->actingAs($user)->patch('/profile', [
            'name' => $name,
            'email' => $user->email,
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_web_profile_rejects_a_151_character_name(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => str_repeat('N', 151),
            'email' => $user->email,
        ])->assertSessionHasErrors('name')->assertRedirect('/profile');

        $this->assertSame($originalName, $user->fresh()->name);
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
        $originalEmail = $user->email;
        $originalPassword = $user->password;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com', 'currentPassword' => 'password'])
            ->set('data.role', 'admin')
            ->set('data.is_active', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame($originalPassword, $user->password);
    }

    public function test_filament_profile_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com', 'currentPassword' => 'wrong-password'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_accepts_a_150_character_name(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('N', 150);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => $name])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_filament_profile_rejects_a_151_character_name(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => str_repeat('N', 151)])
            ->call('save')
            ->assertHasFormErrors(['name' => 'max']);

        $this->assertSame($originalName, $user->fresh()->name);
    }

    public function test_filament_profile_preserves_verification_when_only_name_changes(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $verifiedAt = $user->email_verified_at->toDateTimeString();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Changed Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('Changed Name', $user->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertSame($verifiedAt, $user->email_verified_at?->toDateTimeString());
    }

    public function test_filament_profile_rejects_uppercase_email_without_changing_the_user(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'NEW@example.com', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasFormErrors(['email' => 'lowercase']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_web_profile_rejects_uppercase_email_without_changing_the_user(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => $user->name,
            'email' => 'NEW@example.com',
            'current_password' => 'password',
        ])->assertSessionHasErrors('email')->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_rejects_an_email_owned_by_another_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => $other->email, 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasFormErrors(['email' => 'unique']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame($other->email, $other->fresh()->email);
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

    public function test_account_deletion_route_is_not_available(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertMethodNotAllowed();

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }
}
