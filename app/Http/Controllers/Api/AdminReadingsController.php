<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MeterReading;
use App\Services\ConsumptionService;
use App\Services\DailySimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReadingsController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
        private readonly DailySimulationService $dailySimulationService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $simulation = $this->dailySimulationService->ensureCurrentData();
        $monthStart = $this->consumptionService->resolveMonth($request->query('month'));
        $monthEnd = $monthStart->endOfMonth();

        $isEmployee = $request->user()?->role === 'employee';

        $readings = MeterReading::query()
            ->with(['user', 'resourceType'])
            ->whereBetween('reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->when(
                $request->query('apartment'),
                function ($query, string $apartment): void {
                    $query->whereHas('user', fn ($builder) => $builder->where('apartment_number', 'like', '%' . $apartment . '%'));
                }
            )
            ->when(
                $request->query('resource_code'),
                function ($query, string $resourceCode): void {
                    $query->whereHas('resourceType', fn ($builder) => $builder->where('code', $resourceCode));
                }
            )
            ->orderByDesc('reading_date')
            ->orderByDesc('volume')
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return response()->json([
            'month' => $monthStart->format('Y-m'),
            'simulation' => $simulation,
            'readings' => $readings->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
                'resident' => $isEmployee ? null : $reading->user?->name,
                'email' => $isEmployee ? null : $reading->user?->email,
                'apartment_number' => $reading->user?->apartment_number,
                'account_number' => $isEmployee ? null : $reading->user?->account_number,
                'address' => $reading->user?->address,
                'floor' => $reading->user?->floor,
                'area_m2' => $reading->user?->area_m2 ? (float) $reading->user?->area_m2 : null,
                'residents_count' => $reading->user?->residents_count ?: 1,
                'resource_code' => $reading->resourceType?->code,
                'resource_name' => $reading->resourceType?->name,
                'unit' => $reading->resourceType?->unit,
                'reading_date' => $reading->reading_date?->toDateString(),
                'reading_value' => (float) $reading->reading_value,
                'volume' => (float) $reading->volume,
                'source' => $reading->source,
                'note' => $reading->note,
            ])->values(),
            'summary' => [
                'records' => $readings->count(),
                'consumption' => round((float) $readings->sum('volume'), 3),
                'manual_records' => $readings->where('source', 'manual')->count(),
                'simulated_records' => $readings->where('source', 'simulated')->count(),
            ],
        ]);
    }
}
