<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index()
    {
        /** @var User $user */
        $user = Auth::user();
        $wasteCategories = WasteCategory::orderBy('name')->get();
        $commodities = Commodity::where('stock', '>', 0)->orderBy('price')->get();
        // shortcut: dua daftar berbagi parameter ?page, pisahkan nama halaman bila perlu
        $pickups = $user->pickupRequests()->paginate(10);
        $mutations = $user->ledgerMutations()->paginate(15);
        $vouchers = $user->vouchers()->with('commodity')->take(10)->get();

        $totalWeightSetor = PickupRequest::where('user_id', $user->id)
            ->where('status', 'selesai')
            ->sum('total_weight');

        return view('warga.dashboard', compact(
            'user',
            'wasteCategories',
            'commodities',
            'pickups',
            'mutations',
            'vouchers',
            'totalWeightSetor'
        ));
    }

    public function storePickup(Request $request)
    {
        $validated = $request->validate([
            'pickup_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', 'string'],
            'pickup_address' => ['required', 'string', 'min:10'],
            'estimated_notes' => ['required', 'string', 'min:5'],
        ], [
            'pickup_date.after_or_equal' => 'Tanggal penjemputan minimal hari ini.',
            'pickup_address.min' => 'Alamat penjemputan mohon diisi lengkap.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        // Simpan alamat default user jika belum ada
        if (! $user->address) {
            $user->update(['address' => $validated['pickup_address']]);
        }

        PickupRequest::create([
            'user_id' => $user->id,
            'pickup_date' => $validated['pickup_date'],
            'time_slot' => $validated['time_slot'],
            'pickup_address' => $validated['pickup_address'],
            'estimated_notes' => $validated['estimated_notes'],
            'status' => 'menunggu',
        ]);

        return back()->with('success', 'Jadwal penjemputan sampah berhasil diajukan! Menunggu konfirmasi Admin/Petugas.');
    }

    public function cancelPickup(PickupRequest $pickup)
    {
        if ((int) $pickup->user_id !== (int) Auth::id()) {
            abort(403);
        }

        if ($pickup->status !== 'menunggu') {
            return back()->withErrors(['pickup' => 'Hanya pengajuan yang belum dijemput yang bisa dibatalkan.']);
        }

        $pickup->update(['status' => 'dibatalkan']);

        return back()->with('success', 'Pengajuan penjemputan dibatalkan. Silakan ajukan jadwal baru bila diperlukan.');
    }

    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = Auth::user();
        $user->update($validated);

        return back()->with('success', 'Profil Anda diperbarui. Alamat ini dipakai sebagai alamat penjemputan default.');
    }

    public function redeemCommodity(Request $request)
    {
        $validated = $request->validate([
            'commodity_id' => ['required', 'exists:commodities,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $voucher = DB::transaction(function () use ($validated) {
            // Kunci baris saldo & stok agar dua penukaran bersamaan tidak lolos validasi
            $user = User::whereKey(Auth::id())->lockForUpdate()->firstOrFail();
            $commodity = Commodity::whereKey($validated['commodity_id'])->lockForUpdate()->firstOrFail();

            $qty = (int) $validated['quantity'];
            $totalCost = (float) $commodity->price * $qty;

            if ((int) $commodity->stock < $qty) {
                throw ValidationException::withMessages(['redeem' => 'Stok komoditas di gudang tidak mencukupi.']);
            }

            if ((float) $user->balance < $totalCost) {
                throw ValidationException::withMessages(['redeem' => 'Saldo tabungan sampah Anda tidak mencukupi untuk penukaran ini.']);
            }

            // 1. Potong saldo user (stok gudang berkurang saat admin memvalidasi voucher)
            $newBalance = (float) $user->balance - $totalCost;
            $user->update(['balance' => $newBalance]);

            // 2. Catat mutasi debit di Buku Besar (Ledger)
            LedgerMutation::create([
                'user_id' => $user->id,
                'type' => 'debit',
                'amount' => $totalCost,
                'balance_after' => $newBalance,
                'description' => "Penukaran {$qty}x {$commodity->name}",
            ]);

            // 3. Terbitkan Kode Voucher Unik
            return CommodityVoucher::create([
                'voucher_code' => 'VCH-'.strtoupper(Str::random(10)),
                'user_id' => $user->id,
                'commodity_id' => $commodity->id,
                'quantity' => $qty,
                'total_cost' => $totalCost,
                'status' => 'aktif',
            ]);
        });

        return back()->with('success', "Berhasil menukar {$voucher->quantity}x {$voucher->commodity->name}! Tunjukkan kode voucher {$voucher->voucher_code} ke Admin Pengelola untuk validasi pengambilan barang.");
    }
}
