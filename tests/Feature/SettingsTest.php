<?php

use App\Livewire\Settings\EditSettings;
use App\Models\User;
use Livewire\Livewire;

test('owner can update settings and the change is logged', function () {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)->test(EditSettings::class)
        ->set('shop_name', 'Test Agency')
        ->set('upi_id', 'testagency@okaxis')
        ->set('hold_minutes', 15)
        ->call('save')
        ->assertHasNoErrors();

    expect(setting('shop_name'))->toBe('Test Agency')
        ->and(setting('upi_id'))->toBe('testagency@okaxis')
        ->and(setting('hold_minutes'))->toBe(15);

    $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated', 'user_id' => $owner->id]);
});

test('settings fall back to defaults', function () {
    expect(setting('hold_minutes'))->toBe(10)
        ->and(setting('reservation_hours'))->toBe(4);
});

test('settings are validated', function () {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)->test(EditSettings::class)
        ->set('shop_name', '')
        ->set('upi_id', 'not a upi id')
        ->set('hold_minutes', 0)
        ->call('save')
        ->assertHasErrors(['shop_name', 'upi_id', 'hold_minutes']);
});

test('employee cannot use the settings component', function () {
    $employee = User::factory()->employee()->create();

    Livewire::actingAs($employee)->test(EditSettings::class)->assertForbidden();
});
