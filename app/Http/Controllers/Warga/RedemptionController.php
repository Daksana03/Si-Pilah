<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RedemptionController extends Controller
{
    public function store(Request $request)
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
