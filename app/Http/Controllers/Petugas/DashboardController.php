<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\PickupItem;
use App\Models\PickupRequest;
use App\Models\WasteCategory;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $petugas = Auth::user();

        $queue = PickupRequest::with(['user', 'items.category'])
            ->whereIn('status', ['menunggu', 'dijadwalkan', 'dijemput', 'ditimbang'])
            ->orderBy('pickup_date')
            ->get();

        $history = PickupRequest::with('user')
            ->where('petugas_id', $petugas->id)
            ->where('status', 'selesai')
            ->latest()
            ->paginate(10);

        $wasteCategories = WasteCategory::orderBy('name')->get();

        $todayItems = PickupItem::whereDate('pickup_items.created_at', today())
            ->whereHas('pickup', fn ($query) => $query->where('petugas_id', $petugas->id));

        $weighedToday = (clone $todayItems)->sum('weight');
        $creditedToday = (clone $todayItems)->sum('subtotal');

        return view('petugas.dashboard', compact(
            'petugas',
            'queue',
            'history',
            'wasteCategories',
            'weighedToday',
            'creditedToday'
        ));
    }
}
