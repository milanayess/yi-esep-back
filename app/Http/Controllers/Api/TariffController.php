<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ResourceType;
use App\Models\Tariff;
use App\Services\ConsumptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TariffController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $monthStart = $this->consumptionService->resolveMonth($request->query('month'));

        $tariffs = Tariff::query()
            ->with('resourceType')
            ->activeOn($monthStart)
            ->orderBy('resource_type_id')
            ->orderByDesc('starts_at')
            ->get();

        return response()->json([
            'month' => $monthStart->format('Y-m'),
            'tariffs' => $this->transformTariffs($tariffs, $monthStart),
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        $tariffs = Tariff::query()
            ->with('resourceType')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'tariffs' => $this->transformTariffs($tariffs),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resource_code' => ['required', 'string', 'exists:resource_types,code'],
            'title' => ['required', 'string', 'max:120'],
            'price_per_unit' => ['required', 'numeric', 'min:0'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $resourceType = ResourceType::query()
            ->where('code', $validated['resource_code'])
            ->firstOrFail();

        $tariff = Tariff::create([
            'resource_type_id' => $resourceType->id,
            'title' => $validated['title'],
            'price_per_unit' => $validated['price_per_unit'],
            'service_fee' => $validated['service_fee'] ?? 0,
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $tariff->load('resourceType');

        return response()->json([
            'message' => 'Тариф сохранён.',
            'tariff' => $this->transformTariffs(collect([$tariff]))->first(),
        ], 201);
    }

    private function transformTariffs($tariffs, $monthStart = null)
    {
        return $tariffs->map(fn (Tariff $tariff): array => [
            'id' => $tariff->id,
            'title' => $tariff->title,
            'resource_code' => $tariff->resourceType?->code,
            'resource_name' => $tariff->resourceType?->name,
            'unit' => $tariff->resourceType?->unit,
            'price_per_unit' => (float) $tariff->price_per_unit,
            'service_fee' => (float) $tariff->service_fee,
            'starts_at' => $tariff->starts_at?->toDateString(),
            'ends_at' => $tariff->ends_at?->toDateString(),
            'is_active' => (bool) $tariff->is_active,
            'is_billable' => $monthStart ? $this->consumptionService->isBillable((string) $tariff->resourceType?->code, $monthStart) : true,
        ])->values();
    }
}
