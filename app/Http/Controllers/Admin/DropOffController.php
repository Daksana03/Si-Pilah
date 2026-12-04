<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerMutation;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DropOffController extends Controller
{
    public function store(Request $request)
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
}
