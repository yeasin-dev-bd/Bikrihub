<?php

use App\Domain\Access\Role;
use App\Domain\Settings\SettingsRepository;
use App\Livewire\Admin\Settings\Telegram;
use Livewire\Livewire;

it('turns test messages and alerts off immediately', function () {
    $user = staff(Role::SuperAdmin);
    app(SettingsRepository::class)->setMany('telegram', ['enabled' => true, 'test_messages_enabled' => true]);

    Livewire::actingAs($user)->test(Telegram::class)
        ->assertSee('Send test message')
        ->assertSee('Turn off test messages')
        ->assertSee('Turn off alerts')
        ->call('toggleTestMessages')
        ->assertSet('testMessages', false)
        ->call('sendTest')
        ->assertSet('result', 'Test messages are OFF. Turn them on first.')
        ->call('turnOffAlerts')
        ->assertSet('enabled', false);

    expect(app(SettingsRepository::class)->get('telegram.test_messages_enabled'))->toBeFalse()
        ->and(app(SettingsRepository::class)->get('telegram.enabled'))->toBeFalse();
});
