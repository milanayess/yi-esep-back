<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MeterReading;
use App\Models\ResourceType;
use App\Services\ConsumptionService;
use App\Services\DailySimulationService;
use App\Services\SimulatorService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MeterReadingController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
        private readonly SimulatorService $simulatorService,
        private readonly DailySimulationService $dailySimulationService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $simulation = $this->dailySimulationService->ensureCurrentData();
        $monthStart = $this->consumptionService->resolveMonth($request->query('month'));
        $monthEnd = $monthStart->endOfMonth();

        $readings = MeterReading::query()
            ->with('resourceType')
            ->where('user_id', $request->user()->id)
            ->whereBetween('reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->when(
                $request->query('resource_code'),
                function ($query, string $resourceCode): void {
                    $query->whereHas('resourceType', fn ($builder) => $builder->where('code', $resourceCode));
                }
            )
            ->orderByDesc('reading_date')
            ->orderByDesc('volume')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'month' => $monthStart->format('Y-m'),
            'simulation' => $simulation,
            'readings' => $readings->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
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

    public function storeManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resource_code' => ['required', 'string', 'exists:resource_types,code'],
            'reading_date' => ['required', 'date'],
            'volume' => ['nullable', 'numeric', 'min:0'],
            'reading_value' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if (! array_key_exists('volume', $validated) && ! array_key_exists('reading_value', $validated)) {
            throw ValidationException::withMessages([
                'volume' => 'Укажите либо расход, либо итоговое значение счётчика.',
            ]);
        }

        $resourceType = ResourceType::query()
            ->where('code', $validated['resource_code'])
            ->firstOrFail();

        $readingDate = CarbonImmutable::parse($validated['reading_date'])->toDateString();

        $existing = MeterReading::query()
            ->where('user_id', $request->user()->id)
            ->where('resource_type_id', $resourceType->id)
            ->whereDate('reading_date', $readingDate)
            ->first();

        if ($existing && $existing->source === 'manual') {
            throw ValidationException::withMessages([
                'reading_date' => 'На выбранную дату уже существует ручная запись. Выберите другую дату.',
            ]);
        }

        $previousReading = MeterReading::query()
            ->where('user_id', $request->user()->id)
            ->where('resource_type_id', $resourceType->id)
            ->where('reading_date', '<', $readingDate)
            ->orderByDesc('reading_date')
            ->first();

        $previousValue = $previousReading ? (float) $previousReading->reading_value : 0.0;

        if (array_key_exists('reading_value', $validated) && $validated['reading_value'] !== null) {
            $currentValue = round((float) $validated['reading_value'], 3);

            if ($currentValue < $previousValue) {
                throw ValidationException::withMessages([
                    'reading_value' => 'Итоговое значение счётчика не может быть меньше предыдущего.',
                ]);
            }

            $volume = round($currentValue - $previousValue, 3);
        } else {
            $volume = round((float) $validated['volume'], 3);
            $currentValue = round($previousValue + $volume, 3);
        }

        if ($existing) {
            $existing->update([
                'reading_value' => $currentValue,
                'volume' => $volume,
                'source' => 'manual',
                'note' => $validated['note'] ?? 'Автоматическая запись заменена ручным показанием жильца.',
            ]);

            $reading = $existing->fresh('resourceType');
            $message = 'Автоматическая запись за выбранную дату заменена ручным показанием.';
        } else {
            $reading = MeterReading::create([
                'user_id' => $request->user()->id,
                'resource_type_id' => $resourceType->id,
                'reading_date' => $readingDate,
                'reading_value' => $currentValue,
                'volume' => $volume,
                'source' => 'manual',
                'note' => $validated['note'] ?? 'Показание внесено через личный кабинет.',
            ]);

            $reading->load('resourceType');
            $message = 'Показание сохранено.';
        }

        return response()->json([
            'message' => $message,
            'reading' => [
                'id' => $reading->id,
                'resource_code' => $reading->resourceType?->code,
                'resource_name' => $reading->resourceType?->name,
                'unit' => $reading->resourceType?->unit,
                'reading_date' => $reading->reading_date?->toDateString(),
                'reading_value' => (float) $reading->reading_value,
                'volume' => (float) $reading->volume,
                'source' => $reading->source,
                'note' => $reading->note,
            ],
        ], 201);
    }

    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,xlsx,xls,pdf,jpg,jpeg,png'],
            'category' => ['nullable', 'string', 'max:30'],
            'month' => ['nullable', 'string', 'max:7'],
        ]);

        $file = $request->file('file');
        $directory = 'reading_uploads/' . $request->user()->id;
        $storedPath = $file->store($directory);

        return response()->json([
            'message' => 'Файл с показаниями успешно загружен.',
            'upload' => [
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $storedPath,
                'size_kb' => round(((int) $file->getSize()) / 1024, 2),
                'category' => $validated['category'] ?? null,
                'month' => $validated['month'] ?? null,
            ],
        ], 201);
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'resource_code' => ['nullable', 'string', 'exists:resource_types,code'],
        ]);

        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'])
            : $this->consumptionService->resolveMonth($request->query('month'));

        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'])
            : CarbonImmutable::now();

        $resourceType = null;

        if (! empty($validated['resource_code'])) {
            $resourceType = ResourceType::query()
                ->where('code', $validated['resource_code'])
                ->first();
        }

        $result = $this->simulatorService->generateForUser(
            $request->user(),
            $from,
            $to,
            $resourceType,
        );

        return response()->json([
            'message' => 'Системная обработка завершена.',
            'result' => $result,
        ]);
    }
}
