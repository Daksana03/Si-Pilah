<?php

use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function pickupFor(User $warga, string $status): PickupRequest
{
    return PickupRequest::create([
        'user_id' => $warga->id,
        'pickup_date' => today()->toDateString(),
        'time_slot' => 'Pagi (08:00 - 11:00)',
        'pickup_address' => 'Jl. Melati No. 14',
        'estimated_notes' => 'Botol plastik',
        'status' => $status,
    ]);
}

test('warga dashboard ships a custom redemption confirmation modal', function () {
    $warga = User::factory()->create(['role' => 'warga', 'balance' => 0]);

    $this->actingAs($warga)
        ->get(route('warga.dashboard'))
        ->assertOk()
        ->assertSee('id="redeemModal"', false)
        ->assertSee('data-modal-confirm', false);
});

test('warga dashboard script no longer calls the browser confirm dialog', function () {
    $script = file_get_contents(public_path('js/warga-dashboard.js'));

    expect($script)->toContain('redeemModal')
        ->and($script)->not->toContain('confirm(');
});

test('dashboard script remembers the active tab across redirects', function () {
    $script = file_get_contents(public_path('js/warga-dashboard.js'));

    expect($script)->toContain("'activeTab:' + window.location.pathname")
        ->toContain('localStorage.setItem(tabStorageKey, targetId)')
        ->toContain('localStorage.getItem(tabStorageKey)');
});

test('a pickup slot that already ended today is rejected', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 11:30:00'));

    $this->actingAs($warga)->post(route('warga.pickup.store'), [
        'pickup_date' => '2026-12-04',
        'time_slot' => 'Pagi (08:00 - 11:00)',
        'pickup_address' => 'Jl. Melati No. 14, RT 03/RW 05',
        'estimated_notes' => 'Botol plastik PET',
    ])->assertSessionHasErrors('time_slot');

    expect(PickupRequest::count())->toBe(0);
});

test('a pickup slot that closes in less than an hour is rejected', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 10:30:00'));

    $this->actingAs($warga)->post(route('warga.pickup.store'), [
        'pickup_date' => '2026-12-04',
        'time_slot' => 'Pagi (08:00 - 11:00)',
        'pickup_address' => 'Jl. Melati No. 14, RT 03/RW 05',
        'estimated_notes' => 'Botol plastik PET',
    ])->assertSessionHasErrors('time_slot');

    expect(PickupRequest::count())->toBe(0);
});

test('a pickup slot with enough remaining time today is accepted', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 08:00:00'));

    $this->actingAs($warga)->post(route('warga.pickup.store'), [
        'pickup_date' => '2026-12-04',
        'time_slot' => 'Pagi (08:00 - 11:00)',
        'pickup_address' => 'Jl. Melati No. 14, RT 03/RW 05',
        'estimated_notes' => 'Botol plastik PET',
    ])->assertSessionHasNoErrors();

    expect(PickupRequest::count())->toBe(1);
});

test('a pickup for a future date is accepted even when today sessions are closed', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 16:30:00'));

    $this->actingAs($warga)->post(route('warga.pickup.store'), [
        'pickup_date' => '2026-12-05',
        'time_slot' => 'Sore (14:00 - 17:00)',
        'pickup_address' => 'Jl. Melati No. 14, RT 03/RW 05',
        'estimated_notes' => 'Botol plastik PET',
    ])->assertSessionHasNoErrors();

    expect(PickupRequest::count())->toBe(1);
});

test('an unknown pickup slot is rejected', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->actingAs($warga)->post(route('warga.pickup.store'), [
        'pickup_date' => today()->addDay()->toDateString(),
        'time_slot' => 'Malam (20:00 - 22:00)',
        'pickup_address' => 'Jl. Melati No. 14, RT 03/RW 05',
        'estimated_notes' => 'Botol plastik PET',
    ])->assertSessionHasErrors('time_slot');

    expect(PickupRequest::count())->toBe(0);
});

test('pickup date defaults to today while a session is still open', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 08:00:00'));

    $this->actingAs($warga)
        ->get(route('warga.dashboard'))
        ->assertOk()
        ->assertSee('min="2026-12-04"', false)
        ->assertSee('value="2026-12-04"', false);
});

test('pickup date defaults to tomorrow when every session today is closed', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->travelTo(Carbon::parse('2026-12-04 16:30:00'));

    $this->actingAs($warga)
        ->get(route('warga.dashboard'))
        ->assertOk()
        ->assertSee('min="2026-12-05"', false)
        ->assertSee('value="2026-12-05"', false)
        ->assertDontSee('value="2026-12-04"', false);
});

test('warga can cancel a pickup that is still waiting', function () {
    $warga = User::factory()->create(['role' => 'warga']);
    $pickup = pickupFor($warga, 'menunggu');

    $this->actingAs($warga)
        ->post(route('warga.pickup.cancel', $pickup))
        ->assertSessionHasNoErrors();

    expect($pickup->fresh()->status)->toBe('dibatalkan');
});

test('a pickup that a petugas already handles cannot be cancelled by warga', function () {
    $warga = User::factory()->create(['role' => 'warga']);
    $pickup = pickupFor($warga, 'dijemput');

    $this->actingAs($warga)
        ->post(route('warga.pickup.cancel', $pickup))
        ->assertSessionHasErrors('pickup');

    expect($pickup->fresh()->status)->toBe('dijemput');
});

test('a warga cannot cancel another warga pickup', function () {
    $owner = User::factory()->create(['role' => 'warga']);
    $other = User::factory()->create(['role' => 'warga']);
    $pickup = pickupFor($owner, 'menunggu');

    $this->actingAs($other)
        ->post(route('warga.pickup.cancel', $pickup))
        ->assertForbidden();

    expect($pickup->fresh()->status)->toBe('menunggu');
});

test('warga can update name, phone and address from the profile tab', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->actingAs($warga)->post(route('warga.profile.update'), [
        'name' => 'Siti Rahmawati',
        'phone' => '081234567890',
        'address' => 'Jl. Melati No. 14, RT 03/RW 05',
    ])->assertSessionHasNoErrors();

    $warga->refresh();

    expect($warga->name)->toBe('Siti Rahmawati')
        ->and($warga->phone)->toBe('081234567890')
        ->and($warga->address)->toBe('Jl. Melati No. 14, RT 03/RW 05');
});

test('profile update requires a name', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->actingAs($warga)->post(route('warga.profile.update'), [
        'name' => '',
        'phone' => '081234567890',
    ])->assertSessionHasErrors('name');
});

test('ledger history is paginated instead of truncated', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    foreach (range(1, 16) as $index) {
        LedgerMutation::create([
            'user_id' => $warga->id,
            'type' => 'kredit',
            'amount' => 1000,
            'balance_after' => 1000 * $index,
            'description' => 'Mutasi ke-'.$index,
        ]);
    }

    $this->actingAs($warga)
        ->get(route('warga.dashboard'))
        ->assertOk()
        ->assertSee('Halaman 1 dari 2')
        ->assertSee('Berikutnya');
});

test('redeeming a commodity keeps warehouse stock until admin validates the voucher', function () {
    $warga = User::factory()->create(['role' => 'warga', 'balance' => 200000]);

    $commodity = Commodity::create([
        'name' => 'Beras Medium 5 Kg',
        'price' => 65000,
        'stock' => 5,
        'unit' => 'karung',
    ]);

    $this->actingAs($warga)
        ->post(route('warga.commodity.redeem'), [
            'commodity_id' => $commodity->id,
            'quantity' => 2,
        ])
        ->assertSessionHasNoErrors();

    expect($commodity->fresh()->stock)->toBe(5)
        ->and(CommodityVoucher::where('status', 'aktif')->count())->toBe(1)
        ->and((float) $warga->fresh()->balance)->toBe(70000.0);
});
