<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WasteCategory;
use App\Models\WasteSale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WasteSaleController extends Controller
{
    public function store(Request $request)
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

        $category = null;
        $weight = round((float) $validated['weight'], 2);
        $total = round((float) $validated['price_per_unit'] * $weight, 2);

        DB::transaction(function () use ($validated, $weight, $total, &$category) {
            // Kunci baris kategori agar dua penjualan bersamaan tidak membuat stok minus
            $category = WasteCategory::whereKey($validated['waste_category_id'])->lockForUpdate()->firstOrFail();

            if ((float) $category->stock < $weight) {
                throw ValidationException::withMessages(['weight' => 'Stok terkumpul '.$category->name.' hanya '.number_format((float) $category->stock, 2, ',', '.').' '.$category->unit.'.']);
            }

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

    public function export()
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
}
