<?php

namespace App\Http\Controllers\Warga;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        /** @var User $user */
        $user = Auth::user();
        $wasteCategories = WasteCategory::orderBy('name')->get();
        $commodities = Commodity::where('stock', '>', 0)->orderBy('price')->get();
        // shortcut: dua daftar berbagi parameter ?page, pisahkan nama halaman bila perlu
        $pickups = $user->pickupRequests()->paginate(10);
        $mutations = $user->ledgerMutations()->paginate(15);
        $vouchers = $user->vouchers()->with('commodity')->take(10)->get();

        $totalWeightSetor = PickupRequest::where('user_id', $user->id)
            ->where('status', 'selesai')
            ->sum('total_weight');

        $defaultPickupDate = PickupController::earliestRequestableDate();

        return view('warga.dashboard', compact(
            'user',
            'wasteCategories',
            'commodities',
            'pickups',
            'mutations',
            'vouchers',
            'totalWeightSetor',
            'defaultPickupDate'
        ));
    }
}
