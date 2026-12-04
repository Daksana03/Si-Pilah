<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PickupItem;
use App\Models\WasteCategory;
use App\Models\WasteSale;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function store(Request $request)
    {
        WasteCategory::create($this->categoryData($request));

        return back()->with('success', 'Kategori sampah baru ditambahkan.');
    }

    public function update(Request $request, WasteCategory $category)
    {
        $category->update($this->categoryData($request));

        return back()->with('success', 'Kategori sampah diperbarui. Harga baru berlaku untuk transaksi berikutnya.');
    }

    public function destroy(WasteCategory $category)
    {
        if (PickupItem::where('waste_category_id', $category->id)->exists()
            || WasteSale::where('waste_category_id', $category->id)->exists()) {
            return back()->withErrors(['category' => 'Kategori sudah dipakai transaksi, tidak bisa dihapus.']);
        }

        $category->delete();

        return back()->with('success', 'Kategori sampah dihapus.');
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
}
