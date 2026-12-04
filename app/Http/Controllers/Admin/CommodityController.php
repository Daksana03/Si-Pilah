<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use Illuminate\Http\Request;

class CommodityController extends Controller
{
    public function store(Request $request)
    {
        Commodity::create($this->commodityData($request));

        return back()->with('success', 'Komoditas baru ditambahkan ke katalog.');
    }

    public function update(Request $request, Commodity $commodity)
    {
        $commodity->update($this->commodityData($request));

        return back()->with('success', 'Komoditas diperbarui.');
    }

    public function destroy(Commodity $commodity)
    {
        if ($commodity->vouchers()->exists()) {
            return back()->withErrors(['commodity' => 'Komoditas sudah pernah ditukar warga, tidak bisa dihapus.']);
        }

        $commodity->delete();

        return back()->with('success', 'Komoditas dihapus dari katalog.');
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
