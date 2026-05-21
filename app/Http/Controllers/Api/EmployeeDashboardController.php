<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MeterReading;
use App\Models\User;
use App\Services\ConsumptionService;
use App\Services\DailySimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeDashboardController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
        private readonly DailySimulationService $dailySimulationService,
    ) {
    }

    public function apartments(): JsonResponse
    {
        return response()->json([
            'apartments' => $this->apartmentList(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $simulation = $this->dailySimulationService->ensureCurrentData();
        $monthStart = $this->consumptionService->resolveMonth($request->query('month'));
        $monthEnd = $monthStart->endOfMonth();

        $activeResidents = User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->get();

        $apartmentsWithoutReadings = $activeResidents->filter(function (User $user) use ($monthStart, $monthEnd): bool {
            return ! MeterReading::query()
                ->where('user_id', $user->id)
                ->whereBetween('reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->exists();
        })->count();

        $apartmentsWithDebt = $activeResidents->filter(function (User $user) use ($monthStart): bool {
            $summary = $this->consumptionService->summaryForUser($user, $monthStart->format('Y-m'));

            return (float) $summary['totals']['amount'] > 0;
        })->count();

        $resident = User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->when(
                $request->query('apartment'),
                fn ($query, string $apartment) => $query->where('apartment_number', $apartment),
            )
            ->orderByRaw('CAST(apartment_number AS UNSIGNED), apartment_number')
            ->first();

        if (! $resident) {
            return response()->json([
                'message' => 'Квартира не найдена или кабинет жильца отключён.',
            ], 404);
        }

        $summary = $this->consumptionService->summaryForUser($resident, $monthStart->format('Y-m'));

        $readings = MeterReading::query()
            ->with('resourceType')
            ->where('user_id', $resident->id)
            ->whereBetween('reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderByDesc('reading_date')
            ->orderByDesc('volume')
            ->orderByDesc('id')
            ->limit(120)
            ->get()
            ->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
                'resource_code' => $reading->resourceType?->code,
                'resource_name' => $reading->resourceType?->name,
                'unit' => $reading->resourceType?->unit,
                'reading_date' => $reading->reading_date?->toDateString(),
                'reading_value' => (float) $reading->reading_value,
                'volume' => (float) $reading->volume,
                'source' => $reading->source,
                'note' => $reading->note,
                'apartment_number' => $resident->apartment_number,
            ])
            ->values();

        return response()->json([
            'simulation' => $simulation,
            'employee' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
            'apartments' => $this->apartmentList(),
            'stats' => [
                'new_requests' => User::query()->where('role', 'resident')->where('registration_status', 'pending')->count(),
                'apartments_without_readings' => $apartmentsWithoutReadings,
                'apartments_with_debt' => $apartmentsWithDebt,
                'latest_requests' => User::query()->where('role', 'resident')->where('registration_status', 'pending')->latest()->limit(5)->get()->map(fn (User $user): array => [
                    'id' => $user->id,
                    'apartment_number' => $user->apartment_number,
                    'address' => $user->address,
                    'created_at' => $user->created_at?->toDateString(),
                ])->values(),
            ],
            'selected_resident' => $this->residentPayload($resident),
            'month' => $summary['month'],
            'period' => $summary['period'],
            'resources' => $summary['resources'],
            'totals' => $summary['totals'],
            'readings' => $readings,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function apartmentList(): array
    {
        return User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->orderByRaw('CAST(apartment_number AS UNSIGNED), apartment_number')
            ->get()
            ->map(fn (User $user): array => $this->residentPayload($user))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function residentPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'apartment_number' => $user->apartment_number,
            'account_number' => $user->account_number,
            'address' => $user->address,
            'floor' => $user->floor,
            'area_m2' => $user->area_m2 ? (float) $user->area_m2 : null,
            'residents_count' => $user->residents_count ?: 1,
            'owner_hidden' => true,
        ];
    }
}
