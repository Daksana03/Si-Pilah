<?php

use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

test('warga can update phone and address from the profile tab', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->actingAs($warga)->post(route('warga.profile.update'), [
        'phone' => '081234567890',
        'address' => 'Jl. Melati No. 14, RT 03/RW 05',
    ])->assertSessionHasNoErrors();

    $warga->refresh();

    expect($warga->phone)->toBe('081234567890')
        ->and($warga->address)->toBe('Jl. Melati No. 14, RT 03/RW 05');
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
