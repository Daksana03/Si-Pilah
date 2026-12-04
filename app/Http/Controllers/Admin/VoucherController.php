<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CommodityVoucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    public function validate(CommodityVoucher $voucher)
    {
        $voucher = DB::transaction(function () use ($voucher) {
            // Kunci voucher & stok agar dua validasi bersamaan tidak lolos dua kali
            $voucher = CommodityVoucher::whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if ($voucher->status !== 'aktif') {
                throw ValidationException::withMessages(['voucher' => 'Voucher ini sudah pernah diproses.']);
            }

            $commodity = Commodity::whereKey($voucher->commodity_id)->lockForUpdate()->firstOrFail();

            if ((int) $commodity->stock < $voucher->quantity) {
                throw ValidationException::withMessages(['voucher' => 'Stok gudang tidak mencukupi untuk memvalidasi voucher '.$voucher->voucher_code.'.']);
            }

            $commodity->decrement('stock', $voucher->quantity);
            $voucher->update(['status' => 'digunakan']);

            return $voucher;
        });

        return back()->with('success', 'Voucher '.$voucher->voucher_code.' divalidasi. Stok '.$voucher->commodity->name.' berkurang '.$voucher->quantity.' '.$voucher->commodity->unit.'.');
    }
}
