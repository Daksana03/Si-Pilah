<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\LedgerMutation;
use App\Models\PickupItem;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use App\Models\WasteSale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index()
    {
        $wasteCategories = WasteCategory::orderBy('name')->get();
        $commodities = Commodity::orderBy('name')->get();

        $vouchers = CommodityVoucher::with(['user', 'commodity'])
            ->where('status', 'aktif')
            ->latest()
            ->get();

        $sales = WasteSale::with('category')
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(15);

        $incomingByCategory = PickupItem::with('category')->get()
            ->groupBy('waste_category_id')
            ->map(fn ($rows) => [
                'name' => $rows->first()->category->name,
                'unit' => $rows->first()->category->unit,
                'weight' => (float) $rows->sum('weight'),
                'value' => (float) $rows->sum('subtotal'),
            ])
            ->sortByDesc('weight')
            ->values();

        $monthlyRecap = WasteSale::orderByDesc('sold_at')->get()
            ->groupBy(fn (WasteSale $sale) => $sale->sold_at->format('Y-m'))
            ->map(fn ($rows, $month) => [
                'month' => $month,
                'weight' => (float) $rows->sum('weight'),
                'total' => (float) $rows->sum('total'),
            ])
            ->take(6)
            ->values();

        $dropOffs = PickupRequest::with(['user', 'items.category'])
            ->whereNull('petugas_id')
            ->where('status', 'selesai')
            ->latest()
            ->paginate(10);

        return view('admin.dashboard', [
            'wasteCategories' => $wasteCategories,
            'commodities' => $commodities,
            'vouchers' => $vouchers,
            'sales' => $sales,
            'monthlyRecap' => $monthlyRecap,
            'wargaList' => User::where('role', 'warga')->orderBy('name')->get(),
            'dropOffs' => $dropOffs,
            'incomingByCategory' => $incomingByCategory,
            'totalWasteStock' => (float) $wasteCategories->sum('stock'),
            'totalCommodityStock' => (int) $commodities->sum('stock'),
            'voucherPending' => $vouchers->count(),
            'monthRevenue' => (float) WasteSale::whereYear('sold_at', now()->year)
                ->whereMonth('sold_at', now()->month)
                ->sum('total'),
        ]);
    }

    public function storeCategory(Request $request)
    {
        WasteCategory::create($this->categoryData($request));

        return back()->with('success', 'Kategori sampah baru ditambahkan.');
    }

    public function updateCategory(Request $request, WasteCategory $category)
    {
        $category->update($this->categoryData($request));

        return back()->with('success', 'Kategori sampah diperbarui. Harga baru berlaku untuk transaksi berikutnya.');
    }

    public function destroyCategory(WasteCategory $category)
    {
        if (PickupItem::where('waste_category_id', $category->id)->exists()
            || WasteSale::where('waste_category_id', $category->id)->exists()) {
            return back()->withErrors(['category' => 'Kategori sudah dipakai transaksi, tidak bisa dihapus.']);
        }

        $category->delete();

        return back()->with('success', 'Kategori sampah dihapus.');
    }

    public function storeCommodity(Request $request)
    {
        Commodity::create($this->commodityData($request));

        return back()->with('success', 'Komoditas baru ditambahkan ke katalog.');
    }

    public function updateCommodity(Request $request, Commodity $commodity)
    {
        $commodity->update($this->commodityData($request));

        return back()->with('success', 'Komoditas diperbarui.');
    }

    public function destroyCommodity(Commodity $commodity)
    {
        if ($commodity->vouchers()->exists()) {
            return back()->withErrors(['commodity' => 'Komoditas sudah pernah ditukar warga, tidak bisa dihapus.']);
        }

        $commodity->delete();

        return back()->with('success', 'Komoditas dihapus dari katalog.');
    }

    public function validateVoucher(CommodityVoucher $voucher)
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

    public function exportSales()
    {
        $sales = WasteSale::with('category')->orderByDesc('sold_at')->orderByDesc('id')->get();

        // shortcut: Excel locale Indonesia memakai ';' sebagai pemisah kolom, ganti bila locale lain
        $separator = ';';

        $lines = [implode($separator, ['Tanggal', 'Kategori', 'Berat', 'Satuan', 'Harga per Satuan', 'Total', 'Pembeli'])];

        foreach ($sales as $sale) {
            $lines[] = implode($separator, [
                $sale->sold_at->format('Y-m-d'),
                $sale->category->name,
                number_format((float) $sale->weight, 2, ',', ''),
                $sale->category->unit,
                number_format((float) $sale->price_per_unit, 2, ',', ''),
                number_format((float) $sale->total, 2, ',', ''),
                $sale->buyer ?? '-',
            ]);
        }

        return response("\u{FEFF}".implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-penjualan-limbah-'.now()->format('Ymd-His').'.csv"',
        ]);
    }

    public function storeSale(Request $request)
    {
        $validated = $request->validate([
            'waste_category_id' => ['required', 'exists:waste_categories,id'],
            'weight' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'price_per_unit' => ['required', 'numeric', 'min:0'],
            'buyer' => ['nullable', 'string', 'max:100'],
            'sold_at' => ['required', 'date'],
        ], [
            'waste_category_id.required' => 'Pilih kategori limbah yang dijual.',
            'weight.min' => 'Berat penjualan minimal 0,01.',
        ]);

        $category = WasteCategory::findOrFail($validated['waste_category_id']);
        $weight = round((float) $validated['weight'], 2);

        if ((float) $category->stock < $weight) {
            return back()->withErrors(['weight' => 'Stok terkumpul '.$category->name.' hanya '.number_format((float) $category->stock, 2, ',', '.').' '.$category->unit.'.']);
        }

        $total = round((float) $validated['price_per_unit'] * $weight, 2);

        DB::transaction(function () use ($category, $validated, $weight, $total) {
            WasteSale::create([
                'waste_category_id' => $category->id,
                'weight' => $weight,
                'price_per_unit' => $validated['price_per_unit'],
                'total' => $total,
                'buyer' => $validated['buyer'] ?? null,
                'sold_at' => $validated['sold_at'],
            ]);

            $category->decrement('stock', $weight);
        });

        return back()->with('success', 'Penjualan ke pabrik dicatat: '.number_format($weight, 2, ',', '.').' '.$category->unit.' '.$category->name.', kas masuk Rp '.number_format($total, 0, ',', '.').'.');
    }

    public function storeDropOff(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'weights' => ['required', 'array'],
            'weights.*' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
        ], [
            'user_id.required' => 'Pilih warga yang menyetor sampah.',
            'weights.*.min' => 'Berat per kategori minimal 0,1 kg.',
        ]);

        $warga = User::where('role', 'warga')->find($validated['user_id']);

        if (! $warga) {
            return back()->withErrors(['user_id' => 'Akun yang dipilih bukan warga / nasabah.']);
        }

        $weights = collect($validated['weights'])
            ->map(fn ($weight) => round((float) $weight, 2))
            ->filter(fn ($weight) => $weight > 0);

        if ($weights->isEmpty()) {
            return back()->withErrors(['weights' => 'Isi minimal satu kategori sampah dengan berat lebih dari 0 kg.']);
        }

        $categories = WasteCategory::whereIn('id', $weights->keys())->get()->keyBy('id');

        if ($categories->count() !== $weights->count()) {
            return back()->withErrors(['weights' => 'Kategori sampah yang dipilih tidak ditemukan.']);
        }

        // Setoran langsung ditandai petugas_id null; penimbangan petugas selalu mengisi petugas_id.
        $dropOff = DB::transaction(function () use ($warga, $weights, $categories) {
            // Kunci saldo agar dua input bersamaan tidak menimpa satu sama lain
            $warga = User::whereKey($warga->id)->lockForUpdate()->firstOrFail();

            $dropOff = PickupRequest::create([
                'user_id' => $warga->id,
                'pickup_date' => today()->toDateString(),
                'time_slot' => 'Datang langsung ke kantor',
                'pickup_address' => 'Antar sendiri ke kantor Bank Sampah Induk',
                'estimated_notes' => 'Setoran langsung tanpa penjemputan petugas',
                'status' => 'selesai',
            ]);

            $totalWeight = 0.0;
            $totalEarned = 0.0;

            foreach ($weights as $categoryId => $weight) {
                $category = $categories[$categoryId];
                $unitPrice = (float) $category->buy_price; // harga dikunci saat transaksi
                $subtotal = round($unitPrice * $weight, 2);

                $dropOff->items()->create([
                    'waste_category_id' => $category->id,
                    'weight' => $weight,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ]);

                $category->increment('stock', $weight);

                $totalWeight += $weight;
                $totalEarned += $subtotal;
            }

            $newBalance = (float) $warga->balance + $totalEarned;

            $dropOff->update([
                'total_weight' => round($totalWeight, 2),
                'total_earned' => $totalEarned,
            ]);

            $warga->update(['balance' => $newBalance]);

            LedgerMutation::create([
                'user_id' => $warga->id,
                'type' => 'kredit',
                'amount' => $totalEarned,
                'balance_after' => $newBalance,
                'description' => sprintf('Setoran langsung %.2f kg (timbangan manual #%d)', $totalWeight, $dropOff->id),
            ]);

            return $dropOff;
        });

        return back()->with('success', 'Setoran langsung '.$warga->name.' tercatat: '.number_format((float) $dropOff->total_weight, 2, ',', '.').' kg, saldo masuk Rp '.number_format((float) $dropOff->total_earned, 0, ',', '.').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:20'],
            'buy_price' => ['required', 'numeric', 'min:0'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function commodityData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'unit' => ['required', 'string', 'max:20'],
        ], [
            'name.required' => 'Nama komoditas wajib diisi.',
        ]);
    }
}
