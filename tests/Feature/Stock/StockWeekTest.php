<?php

use App\Livewire\Reservations\RequestIndex;
use App\Livewire\Stock\StockEntry;
use App\Livewire\Stock\StockWeek;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\SetType;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Services\SettingsService;
use App\Services\TicketPhotoService;
use App\Support\KeralaLotteries;
use Database\Seeders\SetTypeSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    $this->publicDir = sys_get_temp_dir().'/ld-public-'.uniqid();
    File::ensureDirectoryExists($this->publicDir);
    app()->usePublicPath($this->publicDir);
    $this->seed(SetTypeSeeder::class);
});

afterEach(function () {
    Carbon::setTestNow();
    File::deleteDirectory($this->publicDir);
});

test('the week starts today: Friday shows Suvarna Keralam first', function () {
    Carbon::setTestNow('2026-12-04 09:00'); // Friday
    KeralaLotteries::install();

    $days = Livewire::actingAs(owner())->test(StockWeek::class)
        ->assertSee('Suvarna Keralam')
        ->instance()->days;

    expect($days)->toHaveCount(7)
        ->and($days[0]['today'])->toBeTrue()
        ->and($days[0]['entries'][0]['lottery']->name)->toBe('Suvarna Keralam')
        ->and($days[1]['entries'][0]['lottery']->name)->toBe('Karunya')        // Saturday
        ->and($days[2]['entries'][0]['lottery']->name)->toBe('Samrudhi')       // Sunday
        ->and($days[3]['entries'][0]['lottery']->name)->toBe('Bhagyathara');   // Monday
});

test('starting today\'s draw opens the scan tab', function () {
    Carbon::setTestNow('2026-12-04 09:00');
    KeralaLotteries::install();
    $sk = Lottery::where('code', 'SK')->firstOrFail();

    Livewire::actingAs(owner())->test(StockWeek::class)
        ->call('startDraw', $sk->id, '2026-12-04')
        ->assertSet('draw_number', 'SK-')
        ->assertSet('face_price', '50.00')
        ->set('draw_number', 'SK-31')
        ->call('createDraw')
        ->assertHasNoErrors()
        ->assertRedirect(route('stock.add', ['draw' => Draw::firstOrFail()->id, 'tab' => 'scan']));

    $draw = Draw::firstOrFail();
    expect($draw->lottery_id)->toBe($sk->id)
        ->and($draw->draw_date->toDateString())->toBe('2026-12-04')
        ->and($draw->sale_close_at->format('H:i'))->toBe('13:00');
});

test('after 1 PM today\'s draw is closed and cannot be started', function () {
    Carbon::setTestNow('2026-12-04 14:00');
    KeralaLotteries::install();

    $days = Livewire::actingAs(owner())->test(StockWeek::class)->assertSee('Sales closed at 1:00 PM')->instance()->days;
    expect($days[0]['entries'][0]['closed'])->toBeTrue()
        ->and($days[1]['entries'][0]['closed'])->toBeFalse();
});

test('employees cannot open the week screen', function () {
    $this->actingAs(employee())->get(route('stock.week'))->assertForbidden();
});

test('setup fills the draw day of a lottery added earlier by hand', function () {
    $mine = Lottery::factory()->create(['name' => 'Suvarna Keralam', 'code' => 'S']);

    KeralaLotteries::install();

    expect($mine->fresh()->draw_day)->toBe(5)
        ->and(Lottery::where('name', 'Suvarna Keralam')->count())->toBe(1);
});

test('scanned tickets go straight to the photo list, one photo per ticket', function () {
    $draw = weeklyDraw();

    $page = Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $draw])
        ->set('tab', 'scan')
        ->call('previewScan', ['WA 111111', 'WB 111111', 'WA 222222'])
        ->call('confirm')
        ->assertSet('tab', 'photo')
        ->assertSee('WB 111111');

    expect($page->get('photoBatch'))->not->toBeNull()
        ->and($page->instance()->photoList)->toHaveCount(3);

    $wb = Ticket::where('series', 'WB')->firstOrFail();
    $page->set('photo', UploadedFile::fake()->image('t.jpg', 1200, 900))
        ->call('saveTicketPhoto', $wb->id)
        ->assertHasNoErrors()
        ->assertSet('photo', null);

    expect($wb->fresh()->photo_id)->not->toBeNull()
        ->and(Ticket::where('series', 'WA')->where('number', '111111')->value('photo_id'))->toBeNull() // only that ticket
        ->and(TicketPhoto::count())->toBe(1);
});

test('the shop sees the photos of the booked tickets on Customer requests', function () {
    $draw = weeklyDraw();
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true]);
    $token = $settings->regeneratePublicStockToken();
    stockTickets($draw, [['WA', '123456']]);
    $file = UploadedFile::fake()->image('t.jpg', 800, 600); // keep a reference so the temp file lives
    $photo = app(TicketPhotoService::class)->attach($draw, $file->getRealPath(), '123456', ['WA'], owner());

    $single = SetType::where('name', 'Single')->first();
    $this->postJson("/stock-list/{$token}/request", [
        'draw' => $draw->id, 'name' => 'Ravi', 'phone' => '9847012345',
        'items' => json_encode([['set_type_id' => $single->id, 'number' => '123456', 'series' => 'WA']]),
    ])->assertOk();

    Livewire::actingAs(owner())->test(RequestIndex::class)->assertSee($photo->path);
});
