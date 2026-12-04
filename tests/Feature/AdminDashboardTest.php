<?php

use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use App\Models\WasteSale;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: User, 2: WasteCategory, 3: Commodity}
 */
function adminFixtures(): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $warga = User::factory()->create(['role' => 'warga']);

    $category = WasteCategory::create([
        'name' => 'Botol Plastik PET Bersih',
        'unit' => 'kg',
        'buy_price' => 3500,
        'sell_price' => 5000,
        'description' => 'Tanpa label',
    ]);
    $category->stock = 10;
    $category->save();

    $commodity = Commodity::create([
        'name' => 'Beras Medium 5 Kg',
        'price' => 65000,
        'stock' => 5,
        'unit' => 'karung',
    ]);

    return [$admin, $warga, $category, $commodity];
}

function voucherFor(User $warga, Commodity $commodity, int $quantity = 2): CommodityVoucher
{
    return CommodityVoucher::create([
        'voucher_code' => 'VCH-TEST'.$commodity->id.$quantity,
        'user_id' => $warga->id,
        'commodity_id' => $commodity->id,
        'quantity' => $quantity,
        'total_cost' => $commodity->price * $quantity,
        'status' => 'aktif',
    ]);
}

test('admin dashboard renders all management modules', function () {
    [$admin] = adminFixtures();

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Kategori Sampah')
        ->assertSee('Katalog Komoditas')
        ->assertSee('Timbangan Manual')
        ->assertSee('Rekapitulasi Bulanan');
});

test('non admin roles cannot open the admin dashboard', function () {
    [, $warga] = adminFixtures();

    $this->actingAs($warga)->get(route('admin.dashboard'))->assertForbidden();
});

test('admin can create and update a waste category', function () {
    [$admin] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.categories.store'), [
        'name' => 'Kaleng Aluminium',
        'unit' => 'kg',
        'buy_price' => 11000,
        'sell_price' => 14500,
        'description' => 'Kaleng minuman bersih',
    ])->assertSessionHasNoErrors();

    $category = WasteCategory::where('name', 'Kaleng Aluminium')->firstOrFail();

    $this->actingAs($admin)->put(route('admin.categories.update', $category), [
        'name' => 'Kaleng Aluminium',
        'unit' => 'kg',
        'buy_price' => 12000,
        'sell_price' => 15000,
        'description' => 'Kaleng minuman bersih',
    ])->assertSessionHasNoErrors();

    expect((float) $category->fresh()->buy_price)->toBe(12000.0);
});

test('validating a voucher marks it used and reduces commodity stock once', function () {
    [$admin, $warga, , $commodity] = adminFixtures();
    $voucher = voucherFor($warga, $commodity, 2);

    $this->actingAs($admin)
        ->post(route('admin.vouchers.validate', $voucher))
        ->assertSessionHasNoErrors();

    expect($voucher->fresh()->status)->toBe('digunakan')
        ->and($commodity->fresh()->stock)->toBe(3);

    $this->actingAs($admin)
        ->post(route('admin.vouchers.validate', $voucher))
        ->assertSessionHasErrors('voucher');

    expect($commodity->fresh()->stock)->toBe(3);
});

test('voucher validation is refused when warehouse stock is not enough', function () {
    [$admin, $warga, , $commodity] = adminFixtures();
    $commodity->update(['stock' => 1]);
    $voucher = voucherFor($warga, $commodity, 3);

    $this->actingAs($admin)
        ->post(route('admin.vouchers.validate', $voucher))
        ->assertSessionHasErrors('voucher');

    expect($voucher->fresh()->status)->toBe('aktif')
        ->and($commodity->fresh()->stock)->toBe(1);
});

test('sale form carries the default sell price per category for auto fill', function () {
    [$admin, , $category] = adminFixtures();

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('data-sell-price="'.(float) $category->sell_price.'"', false);
});

test('recording a waste sale computes total and reduces collected stock', function () {
    [$admin, , $category] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.sales.store'), [
        'waste_category_id' => $category->id,
        'weight' => 4,
        'price_per_unit' => 5000,
        'buyer' => 'PT Daur Plastik',
        'sold_at' => today()->toDateString(),
    ])->assertSessionHasNoErrors();

    $sale = WasteSale::firstOrFail();

    expect((float) $sale->total)->toBe(20000.0)
        ->and((float) $category->fresh()->stock)->toBe(6.0);
});

test('waste sale cannot exceed collected stock', function () {
    [$admin, , $category] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.sales.store'), [
        'waste_category_id' => $category->id,
        'weight' => 50,
        'price_per_unit' => 5000,
        'sold_at' => today()->toDateString(),
    ])->assertSessionHasErrors('weight');

    expect(WasteSale::count())->toBe(0)
        ->and((float) $category->fresh()->stock)->toBe(10.0);
});

test('admin can record a manual drop-off weighing that credits balance and stock', function () {
    [$admin, $warga, $category] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.weighings.store'), [
        'user_id' => $warga->id,
        'weights' => [$category->id => 3.5],
    ])->assertSessionHasNoErrors();

    $dropOff = PickupRequest::whereNull('petugas_id')->where('status', 'selesai')->firstOrFail();

    expect((float) $dropOff->total_weight)->toBe(3.5)
        ->and((float) $dropOff->total_earned)->toBe(12250.0)
        ->and((float) $category->fresh()->stock)->toBe(13.5)
        ->and((float) $warga->fresh()->balance)->toBe(12250.0)
        ->and($dropOff->items()->count())->toBe(1)
        ->and(LedgerMutation::where('user_id', $warga->id)->where('type', 'kredit')->count())->toBe(1);
});

test('manual weighing is rejected when no category weight is filled', function () {
    [$admin, $warga, $category] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.weighings.store'), [
        'user_id' => $warga->id,
        'weights' => [$category->id => 0],
    ])->assertSessionHasErrors('weights.'.$category->id);

    expect((float) $warga->fresh()->balance)->toBe(0.0)
        ->and((float) $category->fresh()->stock)->toBe(10.0)
        ->and(PickupRequest::count())->toBe(0);
});

test('manual weighing only accepts warga accounts', function () {
    [$admin, , $category] = adminFixtures();

    $this->actingAs($admin)->post(route('admin.weighings.store'), [
        'user_id' => $admin->id,
        'weights' => [$category->id => 1],
    ])->assertSessionHasErrors('user_id');

    expect((float) $category->fresh()->stock)->toBe(10.0)
        ->and(PickupRequest::count())->toBe(0);
});

test('admin can export the waste sales recap as a flat CSV table', function () {
    [$admin, , $category] = adminFixtures();

    $second = WasteCategory::create([
        'name' => 'Kardus & Kertas Karton',
        'unit' => 'kg',
        'buy_price' => 2200,
        'sell_price' => 3200,
    ]);

    WasteSale::create([
        'waste_category_id' => $category->id,
        'weight' => 4,
        'price_per_unit' => 5000,
        'total' => 20000,
        'buyer' => 'PT Daur Plastik',
        'sold_at' => today()->toDateString(),
    ]);

    WasteSale::create([
        'waste_category_id' => $second->id,
        'weight' => 6,
        'price_per_unit' => 3200,
        'total' => 19200,
        'buyer' => 'CV Kertas Jaya',
        'sold_at' => today()->toDateString(),
    ]);

    $response = $this->actingAs($admin)->get(route('admin.sales.export'));

    $response->assertOk();

    $content = $response->getContent();
    $lines = array_values(array_filter(explode("\r\n", trim($content))));

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toBe("\u{FEFF}Tanggal;Kategori;Berat;Satuan;Harga per Satuan;Total;Pembeli")
        ->and($content)->toContain('Botol Plastik PET Bersih;4,00;kg;5000,00;20000,00;PT Daur Plastik')
        ->and($content)->toContain('Kardus & Kertas Karton;6,00;kg;3200,00;19200,00;CV Kertas Jaya')
        ->and($content)->not->toContain('"');
});

test('admin dashboard shows incoming waste recap per category', function () {
    [$admin, $warga, $category] = adminFixtures();

    PickupRequest::create([
        'user_id' => $warga->id,
        'pickup_date' => today()->toDateString(),
        'time_slot' => 'Datang langsung ke kantor',
        'pickup_address' => 'Antar sendiri ke kantor Bank Sampah Induk',
        'estimated_notes' => 'Setoran langsung tanpa penjemputan petugas',
        'status' => 'selesai',
    ])->items()->create([
        'waste_category_id' => $category->id,
        'weight' => 2.5,
        'unit_price' => 3500,
        'subtotal' => 8750,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Sampah Masuk per Kategori')
        ->assertSee('Botol Plastik PET Bersih');
});

test('a category used by transactions cannot be deleted', function () {
    [$admin, $warga, $category] = adminFixtures();

    PickupRequest::create([
        'user_id' => $warga->id,
        'pickup_date' => today()->toDateString(),
        'time_slot' => 'Pagi (08:00 - 11:00)',
        'pickup_address' => 'Jl. Melati No. 14',
        'estimated_notes' => 'Botol plastik',
        'status' => 'menunggu',
    ])->items()->create([
        'waste_category_id' => $category->id,
        'weight' => 1,
        'unit_price' => 3500,
        'subtotal' => 3500,
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.categories.destroy', $category))
        ->assertSessionHasErrors('category');

    expect(WasteCategory::find($category->id))->not->toBeNull();
});
