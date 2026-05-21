<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\User;
use App\Services\ConsumptionService;
use App\Services\DailySimulationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    private const RESOURCE_GROUPS = [
        'cold_water' => [
            'label' => 'Холодная вода',
            'codes' => ['cold_water'],
            'unit' => 'м³',
        ],
        'hot_water' => [
            'label' => 'Горячая вода',
            'codes' => ['hot_water'],
            'unit' => 'м³',
        ],
        'electricity' => [
            'label' => 'Электроэнергия',
            'codes' => ['electricity'],
            'unit' => 'кВт·ч',
        ],
        'gas' => [
            'label' => 'Газ',
            'codes' => ['gas'],
            'unit' => 'м³',
        ],
        'heating' => [
            'label' => 'Отопление',
            'codes' => ['heating'],
            'unit' => 'Гкал',
        ],
    ];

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

        $resourceAggregates = MeterReading::query()
            ->select(
                'resource_types.id as resource_id',
                'resource_types.code',
                'resource_types.name',
                'resource_types.unit',
                DB::raw('SUM(meter_readings.volume) as total_consumption')
            )
            ->join('resource_types', 'resource_types.id', '=', 'meter_readings.resource_type_id')
            ->whereBetween('meter_readings.reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->groupBy('resource_types.id', 'resource_types.code', 'resource_types.name', 'resource_types.unit')
            ->orderBy('resource_types.id')
            ->get()
            ->map(function ($row) use ($monthStart): array {
                $tariff = Tariff::query()
                    ->where('resource_type_id', $row->resource_id)
                    ->activeOn($monthStart)
                    ->orderByDesc('starts_at')
                    ->first();

                $totalConsumption = round((float) $row->total_consumption, 3);
                $price = $tariff ? (float) $tariff->price_per_unit : 0.0;
                $serviceFee = $tariff ? (float) $tariff->service_fee : 0.0;

                $estimatedAmount = $this->consumptionService->amountForResource(
                    $row->code,
                    $totalConsumption,
                    $price,
                    $serviceFee,
                    $monthStart,
                );

                return [
                    'resource_code' => $row->code,
                    'resource_name' => $row->name,
                    'unit' => $row->unit,
                    'total_consumption' => $totalConsumption,
                    'estimated_amount' => $estimatedAmount,
                    'tariff' => $price,
                    'is_billable' => $this->consumptionService->isBillable($row->code, $monthStart),
                ];
            })
            ->values();

        $dailyResourceRows = MeterReading::query()
            ->select(
                'resource_types.code',
                'meter_readings.reading_date',
                DB::raw('SUM(meter_readings.volume) as total_volume')
            )
            ->join('resource_types', 'resource_types.id', '=', 'meter_readings.resource_type_id')
            ->whereBetween('meter_readings.reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->groupBy('resource_types.code', 'meter_readings.reading_date')
            ->orderBy('meter_readings.reading_date')
            ->get();

        $topConsumers = MeterReading::query()
            ->select(
                'users.id as user_id',
                'users.name',
                'users.apartment_number',
                DB::raw('SUM(meter_readings.volume) as total_consumption')
            )
            ->join('users', 'users.id', '=', 'meter_readings.user_id')
            ->where('users.role', 'resident')
            ->whereBetween('meter_readings.reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->groupBy('users.id', 'users.name', 'users.apartment_number')
            ->orderByDesc('total_consumption')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'user_id' => $row->user_id,
                'name' => $row->name,
                'apartment_number' => $row->apartment_number,
                'total_consumption' => round((float) $row->total_consumption, 3),
            ])
            ->values();

        $latestReadings = MeterReading::query()
            ->with(['user', 'resourceType'])
            ->orderByDesc('reading_date')
            ->orderByDesc('volume')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
                'resident' => $reading->user?->name,
                'apartment_number' => $reading->user?->apartment_number,
                'resource_code' => $reading->resourceType?->code,
                'resource_name' => $reading->resourceType?->name,
                'unit' => $reading->resourceType?->unit,
                'reading_date' => $reading->reading_date?->toDateString(),
                'reading_value' => (float) $reading->reading_value,
                'volume' => (float) $reading->volume,
                'source' => $reading->source,
            ])
            ->values();

        return response()->json([
            'month' => $monthStart->format('Y-m'),
            'simulation' => $simulation,
            'stats' => [
                'residents_count' => User::query()->where('role', 'resident')->where('is_active', true)->count(),
                'employees_count' => User::query()->where('role', 'employee')->where('is_active', true)->count(),
                'active_tariffs' => Tariff::query()->where('is_active', true)->count(),
                'today_readings' => MeterReading::query()->whereDate('reading_date', CarbonImmutable::now()->toDateString())->count(),
                'today_simulated' => MeterReading::query()
                    ->whereDate('reading_date', CarbonImmutable::now()->toDateString())
                    ->where('source', 'simulated')
                    ->count(),
                'estimated_month_total' => round((float) $resourceAggregates->sum('estimated_amount'), 2),
            ],
            'resources' => $resourceAggregates,
            'charts' => [
                'resource_groups' => $this->buildResourceGroups($resourceAggregates),
                'daily_trends' => $this->buildDailyTrends($dailyResourceRows),
            ],
            'top_consumers' => $topConsumers,
            'latest_readings' => $latestReadings,
        ]);
    }

    private function buildResourceGroups(Collection $resourceAggregates): array
    {
        return collect(self::RESOURCE_GROUPS)
            ->map(function (array $group, string $key) use ($resourceAggregates): array {
                $value = $resourceAggregates
                    ->filter(fn (array $resource): bool => in_array($resource['resource_code'], $group['codes'], true))
                    ->sum('total_consumption');

                return [
                    'key' => $key,
                    'label' => $group['label'],
                    'value' => round((float) $value, 3),
                    'unit' => $group['unit'],
                ];
            })
            ->values()
            ->all();
    }

    private function buildDailyTrends(Collection $rows): array
    {
        return collect(self::RESOURCE_GROUPS)
            ->map(function (array $group, string $key) use ($rows): array {
                $points = $rows
                    ->filter(fn ($row): bool => in_array($row->code, $group['codes'], true))
                    ->groupBy(fn ($row): string => $row->reading_date)
                    ->map(function (Collection $items, string $date): array {
                        return [
                            'label' => CarbonImmutable::parse($date)->format('d'),
                            'value' => round((float) $items->sum('total_volume'), 3),
                        ];
                    })
                    ->sortBy('label')
                    ->values()
                    ->all();

                return [
                    'key' => $key,
                    'label' => $group['label'],
                    'unit' => $group['unit'],
                    'points' => $points,
                ];
            })
            ->values()
            ->all();
    }
}
