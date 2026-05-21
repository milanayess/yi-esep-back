<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Services\ConsumptionService;
use App\Services\DailySimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResidentDashboardController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
        private readonly DailySimulationService $dailySimulationService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $simulation = $this->dailySimulationService->ensureCurrentData();

        $summary = $this->consumptionService->summaryForUser(
            $request->user(),
            $request->query('month'),
        );

        $monthStart = $this->consumptionService->resolveMonth($request->query('month'));

        $news = News::query()
            ->published()
            ->limit(5)
            ->get()
            ->map(fn (News $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'excerpt' => $item->excerpt,
                'body' => $item->body,
                'published_at' => $item->published_at?->toIso8601String(),
                'is_pinned' => (bool) $item->is_pinned,
            ])->values();

        $tariffs = $this->consumptionService
            ->activeTariffs($monthStart)
            ->map(fn ($tariff): array => [
                'id' => $tariff->id,
                'title' => $tariff->title,
                'resource_code' => $tariff->resourceType?->code,
                'resource_name' => $tariff->resourceType?->name,
                'unit' => $tariff->resourceType?->unit,
                'price_per_unit' => (float) $tariff->price_per_unit,
                'service_fee' => (float) $tariff->service_fee,
            ])
            ->values();

        return response()->json([
            'simulation' => $simulation,
            'user' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'role' => $request->user()->role,
                'apartment_number' => $request->user()->apartment_number,
                'account_number' => $request->user()->account_number,
                'address' => $request->user()->address,
                'floor' => $request->user()->floor,
                'area_m2' => $request->user()->area_m2 ? (float) $request->user()->area_m2 : null,
                'residents_count' => $request->user()->residents_count ?: 1,
            ],
            'month' => $summary['month'],
            'period' => $summary['period'],
            'resources' => $summary['resources'],
            'totals' => $summary['totals'],
            'tariffs' => $tariffs,
            'latest_news' => $news,
        ]);
    }
}
