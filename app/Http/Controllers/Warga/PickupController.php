<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class PickupController extends Controller
{
    /**
     * Jam tutup tiap sesi penjemputan.
     */
    private const SLOT_ENDS = [
        'Pagi (08:00 - 11:00)' => '11:00',
        'Sore (14:00 - 17:00)' => '17:00',
    ];

    // Pengajuan ditutup bila sisa waktu sebelum sesi berakhir kurang dari ini.
    private const MIN_MINUTES_BEFORE_SLOT_ENDS = 60;

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pickup_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', Rule::in(array_keys(self::SLOT_ENDS))],
            'pickup_address' => ['required', 'string', 'min:10'],
            'estimated_notes' => ['required', 'string', 'min:5'],
        ], [
            'pickup_date.after_or_equal' => 'Tanggal penjemputan minimal hari ini.',
            'time_slot.in' => 'Sesi penjemputan tidak dikenal.',
            'pickup_address.min' => 'Alamat penjemputan mohon diisi lengkap.',
        ]);

        if (! $this->slotStillOpen($validated['pickup_date'], $validated['time_slot'])) {
            return back()->withInput()->withErrors([
                'time_slot' => 'Sesi '.$validated['time_slot'].' sudah lewat atau terlalu mepet (kurang dari '.self::MIN_MINUTES_BEFORE_SLOT_ENDS.' menit sebelum sesi berakhir). Pilih tanggal atau sesi lain.',
            ]);
        }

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

    /**
     * Tanggal paling awal yang masih punya sesi terbuka: hari ini bila masih ada
     * sesi yang bisa diajukan, besok bila semua sesi hari ini sudah lewat/mepet.
     */
    public static function earliestRequestableDate(): string
    {
        foreach (array_values(self::SLOT_ENDS) as $slotEnd) {
            if (self::slotEndsAfterDeadline(today()->toDateString(), $slotEnd)) {
                return today()->toDateString();
            }
        }

        return today()->addDay()->toDateString();
    }

    /**
     * Sesi masih bisa diajukan: tanggalnya belum lewat dan sisa waktu sebelum sesi
     * berakhir masih lebih dari MIN_MINUTES_BEFORE_SLOT_ENDS.
     */
    private function slotStillOpen(string $pickupDate, string $timeSlot): bool
    {
        return self::slotEndsAfterDeadline($pickupDate, self::SLOT_ENDS[$timeSlot]);
    }

    private static function slotEndsAfterDeadline(string $pickupDate, string $slotEnd): bool
    {
        $endsAt = Carbon::parse($pickupDate.' '.$slotEnd);

        return now()->addMinutes(self::MIN_MINUTES_BEFORE_SLOT_ENDS)->lessThan($endsAt);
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
