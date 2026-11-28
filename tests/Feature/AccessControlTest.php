<?php

use App\Enums\Permission;
use App\Livewire\Users\UserIndex;
use App\Models\User;
use Livewire\Livewire;
use Livewire\Volt\Volt;

dataset('owner routes', ['/settings', '/users', '/lotteries', '/draws', '/set-types', '/stock/template']);

test('employee can view stock but not add to it', function () {
    $draw = weeklyDraw();
    $employee = User::factory()->employee()->create();

    $this->actingAs($employee)->get('/stock?draw='.$draw->id)->assertOk()->assertDontSee('Add stock');
    $this->actingAs($employee)->get("/stock/{$draw->id}/add")->assertForbidden();
});

test('owner downloads the stock import template as xlsx and csv', function () {
    $draw = weeklyDraw();
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)->get('/stock/template?draw='.$draw->id)->assertOk()->assertDownload("luckydesk-stock-template-{$draw->draw_number}.xlsx");

    $csv = $this->actingAs($owner)->get('/stock/template?format=csv')->assertOk();
    expect($csv->streamedContent() ?: file_get_contents($csv->baseResponse->getFile()->getPathname()))->toContain('012345');
});

test('owner can open the add-stock page', function () {
    $draw = weeklyDraw();

    $this->actingAs(User::factory()->owner()->create())->get("/stock/{$draw->id}/add")->assertOk()->assertSee('Preview');
});

test('employee cannot open owner-only pages', function (string $uri) {
    $employee = User::factory()->employee()->create();

    $this->actingAs($employee)->get($uri)->assertForbidden();
})->with('owner routes');

test('owner can open owner-only pages', function (string $uri) {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)->get($uri)->assertOk();
})->with('owner routes');

test('guests are redirected to login from owner pages', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with('owner routes');

test('roles carry the expected permissions', function () {
    $owner = User::factory()->owner()->create();
    $employee = User::factory()->employee()->create();

    foreach (Permission::cases() as $permission) {
        expect($owner->can($permission->value))->toBeTrue();
    }

    expect($employee->can(Permission::SellTickets->value))->toBeTrue()
        ->and($employee->can(Permission::ViewStock->value))->toBeTrue()
        ->and($employee->can(Permission::ManageStock->value))->toBeFalse()
        ->and($employee->can(Permission::CancelSales->value))->toBeFalse()
        ->and($employee->can(Permission::ViewAllSales->value))->toBeFalse();
});

test('sidebar hides owner links from employees', function () {
    $employee = User::factory()->employee()->create();

    $this->actingAs($employee)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Staff accounts')
        ->assertDontSee(route('settings.edit'));
});

test('deactivated staff cannot sign in', function () {
    $user = User::factory()->employee()->inactive()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasErrors('form.email');

    $this->assertGuest();
});

test('deactivated staff are signed out on their next request', function () {
    $user = User::factory()->employee()->create();
    $this->actingAs($user);

    $user->update(['is_active' => false]);

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

test('owner can create an employee account', function () {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)->test(UserIndex::class)
        ->call('create')
        ->set('name', 'New Staff')
        ->set('email', 'new@luckydesk.test')
        ->set('phone', '9876543210')
        ->set('role', 'employee')
        ->set('password', 'secret-pass-123')
        ->set('password_confirmation', 'secret-pass-123')
        ->call('save')
        ->assertHasNoErrors();

    $created = User::where('email', 'new@luckydesk.test')->firstOrFail();

    expect($created->isEmployee())->toBeTrue();
    $this->assertDatabaseHas('activity_logs', ['action' => 'user.created', 'subject_id' => $created->id]);
});

test('owner cannot demote or deactivate themselves', function () {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)->test(UserIndex::class)
        ->call('edit', $owner->id)
        ->set('role', 'employee')
        ->call('save')
        ->assertHasErrors('role');

    Livewire::actingAs($owner)->test(UserIndex::class)
        ->call('toggleActive', $owner->id)
        ->assertForbidden();

    expect($owner->fresh()->isOwner())->toBeTrue()
        ->and($owner->fresh()->is_active)->toBeTrue();
});

test('staff phone must be a 10-digit Indian mobile', function () {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)->test(UserIndex::class)
        ->call('create')
        ->set('name', 'X')
        ->set('email', 'x@luckydesk.test')
        ->set('phone', '12345')
        ->set('password', 'secret-pass-123')
        ->set('password_confirmation', 'secret-pass-123')
        ->call('save')
        ->assertHasErrors('phone');
});
