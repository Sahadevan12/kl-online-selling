<?php

use App\Livewire\ActivityLog\ActivityLogIndex;
use App\Models\ActivityLog;
use Livewire\Livewire;

// Each entry carries a unique marker in its meta, so assertions don't
// collide with the action names listed in the filter dropdown.

test('owner sees the activity log and can filter by user, action and date', function () {
    $owner = owner();
    $anu = employee();

    ActivityLog::create(['user_id' => $anu->id, 'action' => 'sale.completed', 'meta' => ['marker' => 'MARK-SALE']]);
    ActivityLog::create(['user_id' => $owner->id, 'action' => 'stock.added', 'meta' => ['marker' => 'MARK-STOCK']]);
    $old = ActivityLog::create(['user_id' => $owner->id, 'action' => 'settings.updated', 'meta' => ['marker' => 'MARK-OLD']]);
    $old->forceFill(['created_at' => now()->subDays(30)])->save();

    Livewire::actingAs($owner)->test(ActivityLogIndex::class)
        ->assertSee('MARK-SALE')->assertSee('MARK-STOCK')
        ->assertDontSee('MARK-OLD')                                // outside the default 7 days
        ->set('userId', (string) $anu->id)
        ->assertSee('MARK-SALE')->assertDontSee('MARK-STOCK')
        ->set('userId', '')
        ->set('action', 'stock.*')
        ->assertSee('MARK-STOCK')->assertDontSee('MARK-SALE')
        ->set('action', '')
        ->set('from', now()->subDays(40)->toDateString())
        ->assertSee('MARK-OLD');
});

test('system (scheduler) entries can be filtered', function () {
    ActivityLog::create(['user_id' => null, 'action' => 'draw.closed', 'meta' => ['marker' => 'MARK-SYSTEM']]);
    ActivityLog::create(['user_id' => employee()->id, 'action' => 'auth.login', 'meta' => ['marker' => 'MARK-LOGIN']]);

    Livewire::actingAs(owner())->test(ActivityLogIndex::class)
        ->set('userId', 'system')
        ->assertSee('MARK-SYSTEM')->assertDontSee('MARK-LOGIN');
});

test('employees cannot open the activity log', function () {
    $this->actingAs(employee())->get('/activity')->assertForbidden();
    Livewire::actingAs(employee())->test(ActivityLogIndex::class)->assertForbidden();
});

test('employees can open reservations; guests cannot', function () {
    $this->actingAs(employee())->get('/reservations')->assertOk();
    auth()->logout();
    $this->get('/reservations')->assertRedirect('/login');
});
