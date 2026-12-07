<?php

use App\Enums\StockEntryMethod;
use App\Enums\TicketStatus;
use App\Livewire\Sell\TicketPicker;
use App\Livewire\Stock\StockEntry;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Services\SettingsService;
use App\Services\TicketPhotoService;
use App\Support\TicketCode;
use Database\Seeders\SetTypeSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    // Photos are written under public/; keep test files out of the real one.
    $this->publicDir = sys_get_temp_dir().'/ld-public-'.uniqid();
    File::ensureDirectoryExists($this->publicDir);
    app()->usePublicPath($this->publicDir);

    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw();
});

afterEach(function () {
    File::deleteDirectory($this->publicDir);
});

function photoOf(App\Models\Draw $draw, string $number, array $series = []): TicketPhoto
{
    $file = UploadedFile::fake()->image('ticket.jpg', 2400, 1800);

    return app(TicketPhotoService::class)->attach($draw, $file->getRealPath(), $number, $series, owner());
}

test('ticket codes are read from common scanner formats', function () {
    $series = ['WA', 'WB', 'WC'];

    expect(TicketCode::parse('WA 123456', $series))->toBe(['series' => 'WA', 'number' => '123456'])
        ->and(TicketCode::parse('wb-000123', $series))->toBe(['series' => 'WB', 'number' => '000123'])
        ->and(TicketCode::parse('KR735WC654321', $series))->toBe(['series' => 'WC', 'number' => '654321'])
        ->and(TicketCode::parse('ZZ 123456', $series))->toBeNull()
        ->and(TicketCode::parse('WA 12345', $series))->toBeNull()
        ->and(TicketCode::parse('hello', $series))->toBeNull();
});

test('scanned tickets are previewed and saved as a scan entry', function () {
    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->assertSet('tab', 'single')
        ->call('previewScan', ['WA 111111', 'wb-222222', 'KR735WC333333', 'not a ticket', 'WA 111111'])
        ->assertSet('preview.valid_count', 3)
        ->assertSet('preview.error_count', 2)
        ->call('confirm')
        ->assertDispatched('stock-saved');

    expect(Ticket::where('draw_id', $this->draw->id)->pluck('number')->sort()->values()->all())->toBe(['111111', '222222', '333333'])
        ->and(StockBatch::first()->method)->toBe(StockEntryMethod::Scan);
});

test('owner adds one photo for all series of a number; it is shrunk and watermarked', function () {
    app(SettingsService::class)->set(['shop_name' => 'Kerala Lottery Center']);
    stockTickets($this->draw, [['WA', '123456'], ['WB', '123456'], ['WC', '123456'], ['WA', '999999']]);

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'photo')
        ->call('choosePhotoNumber', '123456')
        ->assertSet('photoSeries', ['WA', 'WB', 'WC'])
        ->set('photo', UploadedFile::fake()->image('ticket.jpg', 2400, 1800))
        ->call('savePhoto')
        ->assertHasNoErrors()
        ->assertSet('photoNumber', '999999'); // moves on to the next number without a photo

    $photo = TicketPhoto::firstOrFail();
    expect(Ticket::where('number', '123456')->pluck('photo_id')->unique()->all())->toBe([$photo->id])
        ->and(Ticket::where('number', '999999')->value('photo_id'))->toBeNull()
        ->and(is_file(public_path($photo->path)))->toBeTrue();

    [$w, $h] = getimagesize(public_path($photo->path));
    expect(max($w, $h))->toBe(TicketPhotoService::MAX_SIDE);
});

test('a photo needs the tickets to be in stock first', function () {
    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'photo')
        ->set('photoNumber', '555555')
        ->set('photoSeries', ['WA'])
        ->set('photo', UploadedFile::fake()->image('ticket.jpg', 800, 600))
        ->call('savePhoto')
        ->assertHasErrors('photo');

    expect(TicketPhoto::count())->toBe(0);
});

test('a new photo replaces the old one and the old file is deleted', function () {
    stockTickets($this->draw, [['WA', '123456'], ['WB', '123456']]);
    $old = photoOf($this->draw, '123456');
    $new = photoOf($this->draw, '123456');

    expect(TicketPhoto::pluck('id')->all())->toBe([$new->id])
        ->and(is_file(public_path($old->path)))->toBeFalse();
});

test('employees cannot add photos', function () {
    stockTickets($this->draw, [['WA', '123456']]);

    Livewire::actingAs(employee())->test(StockEntry::class, ['draw' => $this->draw])->assertForbidden();
});

test('customer link shows the photo of available tickets only', function () {
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true]);
    $token = $settings->regeneratePublicStockToken();

    stockTickets($this->draw, [['WA', '123456'], ['WA', '777777']]);
    $photo = photoOf($this->draw, '123456');
    $soldPhoto = photoOf($this->draw, '777777');
    Ticket::where('number', '777777')->update(['status' => TicketStatus::Sold->value, 'sale_id' => blankSale($this->draw)->id]);

    $this->withoutVite()->get("/stock-list/{$token}?cat=single")
        ->assertOk()
        ->assertSee('Tap the camera to see the real photo')
        ->assertSee($photo->path)
        ->assertDontSee($soldPhoto->path)
        ->assertSee('photo-btn', false);
});

test('My Bookings shows the photos of the booked tickets', function () {
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true, 'shop_whatsapp' => '9876543210']);
    $token = $settings->regeneratePublicStockToken();
    stockTickets($this->draw, [['WA', '123456']]);
    $photo = photoOf($this->draw, '123456');

    $single = SetType::where('name', 'Single')->first();
    $response = $this->postJson("/stock-list/{$token}/request", [
        'draw' => $this->draw->id, 'name' => 'Ravi', 'phone' => '9847012345',
        'items' => json_encode([['set_type_id' => $single->id, 'number' => '123456', 'series' => 'WA']]),
    ])->assertOk();

    $this->getJson("/stock-list/{$token}/bookings?r={$response->json('request')}:{$response->json('key')}")
        ->assertJsonCount(1, 'bookings.0.photos')
        ->assertJsonPath('bookings.0.photos.0', fn ($url) => str_contains($url, $photo->path));
});

test('photos are deleted a few days after the draw', function () {
    stockTickets($this->draw, [['WA', '123456']]);
    $photo = photoOf($this->draw, '123456');

    expect(app(TicketPhotoService::class)->prune())->toBe(0);

    $this->draw->update(['draw_date' => now()->subDays(TicketPhotoService::KEEP_DAYS + 1)]);

    expect(app(TicketPhotoService::class)->prune())->toBe(1)
        ->and(is_file(public_path($photo->path)))->toBeFalse()
        ->and(Ticket::first()->photo_id)->toBeNull();
});

test('barcode gun on the sell screen picks the scanned ticket', function () {
    [$ticket] = stockTickets($this->draw, [['WB', '424242']]);
    $anu = employee();
    $single = SetType::where('name', 'Single')->first();

    Livewire::actingAs($anu)->test(TicketPicker::class, ['drawId' => $this->draw->id, 'lotteryId' => $this->draw->lottery_id, 'setTypeId' => $single->id])
        ->set('drawId', $this->draw->id)
        ->set('setTypeId', $single->id)
        ->call('scan', 'WB-424242');

    expect($ticket->fresh()->held_by)->toBe($anu->id);
});
