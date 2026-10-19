<?php

namespace Tests\Feature\Filament;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DatabaseNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bell_lists_only_the_authenticated_users_notifications_and_marks_them_read(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $recipient = User::factory()->create();
        $otherUser = User::factory()->create();
        Notification::make()->title('Aviso privado de Ana')->sendToDatabase($recipient);
        Notification::make()->title('Aviso privado de otra cuenta')->sendToDatabase($otherUser);
        $recipientNotification = $recipient->notifications()->firstOrFail();
        $otherNotification = $otherUser->notifications()->firstOrFail();

        $this->actingAs($recipient);
        Livewire::test(DatabaseNotifications::class)
            ->assertSeeText('Aviso privado de Ana')
            ->assertDontSeeText('Aviso privado de otra cuenta')
            ->call('markAllNotificationsAsRead');

        $this->assertNotNull($recipientNotification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_panel_enables_the_notification_bell_without_background_polling(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasDatabaseNotifications());
        $this->assertNull($panel->getDatabaseNotificationsPollingInterval());
    }
}
