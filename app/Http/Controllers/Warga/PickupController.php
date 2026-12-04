<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PickupController extends Controller
{
    public function store(Request $request)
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

    public function cancel(PickupRequest $pickup)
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
}
