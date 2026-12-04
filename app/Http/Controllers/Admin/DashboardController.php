<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CommodityVoucher;
use App\Models\PickupItem;
use App\Models\PickupRequest;
use App\Models\User;
use App\Models\WasteCategory;
use App\Models\WasteSale;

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
}
