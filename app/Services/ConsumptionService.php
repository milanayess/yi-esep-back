<?php

namespace App\Services;

use App\Models\MeterReading;
use App\Models\ResourceType;
use App\Models\Tariff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ConsumptionService
{
    /**
     * @var array<int>
     */
    private array $heatingSeasonMonths = [10, 11, 12, 1, 2, 3];

    public function resolveMonth(?string $month = null): CarbonImmutable
    {
        if ($month) {
            return CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * @return array<string, mixed>
     */
    public function summaryForUser(User $user, ?string $month = null): array
    {
        $monthStart = $this->resolveMonth($month);
        $monthEnd = $monthStart->endOfMonth();

        $resourceTypes = ResourceType::query()->orderBy('id')->get();

        $resources = $resourceTypes
            ->map(function (ResourceType $resourceType) use ($user, $monthStart, $monthEnd): array {
                $monthlyReadings = MeterReading::query()
                    ->where('user_id', $user->id)
                    ->where('resource_type_id', $resourceType->id)
                    ->whereBetween('reading_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                    ->orderBy('reading_date')
                    ->get();

                $firstMonthlyReading = $monthlyReadings->first();
                $latestReading = $monthlyReadings->last();
                $consumption = round((float) $monthlyReadings->sum('volume'), 3);
                $openingReading = $firstMonthlyReading
                    ? round(max(0, (float) $firstMonthlyReading->reading_value - (float) $firstMonthlyReading->volume), 3)
                    : null;
                $closingReading = $latestReading ? round((float) $latestReading->reading_value, 3) : null;

                $tariff = Tariff::query()
                    ->with('resourceType')
                    ->where('resource_type_id', $resourceType->id)
                    ->activeOn($monthStart)
                    ->orderByDesc('starts_at')
                    ->first();

                $pricePerUnit = $tariff ? (float) $tariff->price_per_unit : 0.0;
                $serviceFee = $tariff ? (float) $tariff->service_fee : 0.0;
                $monthlyCost = $this->amountForResource($resourceType->code, $consumption, $pricePerUnit, $serviceFee, $monthStart);

                return [
                    'resource_id' => $resourceType->id,
                    'code' => $resourceType->code,
                    'name' => $resourceType->name,
                    'unit' => $resourceType->unit,
                    'consumption' => $consumption,
                    'opening_reading' => $openingReading,
                    'closing_reading' => $closingReading,
                    'latest_reading' => $closingReading,
                    'latest_reading_date' => $latestReading?->reading_date?->toDateString(),
                    'monthly_cost' => $monthlyCost,
                    'tariff' => $pricePerUnit,
                    'service_fee' => $serviceFee,
                    'is_billable' => $this->isBillable($resourceType->code, $monthStart),
                    'billing_basis' => $this->billingBasis($resourceType->code, $user),
                    'calculation_note' => $this->calculationNote($resourceType->code, $user, $monthStart),
                    'manual_entries' => $monthlyReadings->where('source', 'manual')->count(),
                    'simulated_entries' => $monthlyReadings->where('source', 'simulated')->count(),
                    'daily' => $monthlyReadings->map(fn (MeterReading $reading): array => [
                        'date' => $reading->reading_date->toDateString(),
                        'volume' => (float) $reading->volume,
                        'reading_value' => (float) $reading->reading_value,
                        'source' => $reading->source,
                    ])->values()->all(),
                ];
            })
            ->values();

        $totalConsumption = round((float) $resources->sum('consumption'), 3);
        $totalAmount = round((float) $resources->sum('monthly_cost'), 2);

        return [
            'month' => $monthStart->format('Y-m'),
            'period' => [
                'from' => $monthStart->toDateString(),
                'to' => $monthEnd->toDateString(),
            ],
            'user_meta' => [
                'area_m2' => $user->area_m2 ? (float) $user->area_m2 : null,
                'residents_count' => $user->residents_count ?: 1,
            ],
            'resources' => $resources->all(),
            'totals' => [
                'consumption' => $totalConsumption,
                'amount' => $totalAmount,
            ],
        ];
    }

    public function activeTariffs(CarbonInterface $monthStart): Collection
    {
        return Tariff::query()
            ->with('resourceType')
            ->activeOn($monthStart)
            ->orderBy('resource_type_id')
            ->orderByDesc('starts_at')
            ->get();
    }

    public function amountForResource(
        string $resourceCode,
        float $consumption,
        float $pricePerUnit,
        float $serviceFee,
        CarbonInterface $monthStart,
    ): float {
        if (! $this->isBillable($resourceCode, $monthStart)) {
            return 0.0;
        }

        return round($consumption * $pricePerUnit, 2);
    }

    public function isBillable(string $resourceCode, CarbonInterface $monthStart): bool
    {
        if ($resourceCode !== 'heating') {
            return true;
        }

        return $this->isHeatingSeasonMonth($monthStart);
    }

    public function isHeatingSeasonMonth(CarbonInterface $date): bool
    {
        return in_array((int) $date->month, $this->heatingSeasonMonths, true);
    }

    public function billingBasis(string $resourceCode, User $user): string
    {
        $people = $user->residents_count ?: 1;
        $area = $user->area_m2 ? round((float) $user->area_m2, 2) : null;

        return match ($resourceCode) {
            'cold_water', 'hot_water' => "по счётчику, с учётом {$people} проживающих",
            'electricity' => "по счётчику, нагрузка зависит от {$people} проживающих",
            'gas' => "по счётчику, бытовое потребление зависит от {$people} проживающих",
            'heating' => $area
                ? "по тепловому объёму, рассчитанному от площади {$area} м²"
                : 'по тепловому объёму квартиры; площадь не указана',
            default => 'по показаниям счётчика',
        };
    }

    public function calculationNote(string $resourceCode, User $user, CarbonInterface $monthStart): string
    {
        if ($resourceCode === 'heating' && ! $this->isHeatingSeasonMonth($monthStart)) {
            return 'Отопительный период не активен, поэтому начисление за отопление в этом месяце равно 0.';
        }

        $people = $user->residents_count ?: 1;
        $area = $user->area_m2 ? round((float) $user->area_m2, 2) : null;

        return match ($resourceCode) {
            'cold_water' => "Начисление: расход м³ × тариф. Демонстрационный расход масштабируется по {$people} проживающим.",
            'hot_water' => "Начисление: расход м³ × тариф. Демонстрационный расход масштабируется по {$people} проживающим.",
            'electricity' => "Начисление: кВт·ч × тариф. Базовая модель учитывает количество проживающих: {$people}.",
            'gas' => "Начисление: м³ × тариф. Базовая модель учитывает количество проживающих: {$people}.",
            'heating' => $area
                ? "Начисление: Гкал × тариф. Демонстрационный объём тепла рассчитан относительно площади {$area} м²."
                : 'Начисление: Гкал × тариф. Для более точной модели нужно указать площадь квартиры.',
            default => 'Начисление формируется по расходу и активному тарифу.',
        };
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function calculationGuide(): array
    {
        return [
            [
                'resource' => 'Холодная вода',
                'basis' => 'показания счётчика, м³',
                'formula' => 'расход за месяц × тариф',
                'note' => 'В демонстрационных данных расход увеличивается при большем количестве проживающих.',
            ],
            [
                'resource' => 'Горячая вода',
                'basis' => 'показания счётчика, м³',
                'formula' => 'расход за месяц × тариф',
                'note' => 'Если горячая вода отключена на профилактику, новые показания можно не начислять за период отключения.',
            ],
            [
                'resource' => 'Электроэнергия',
                'basis' => 'показания счётчика, кВт·ч',
                'formula' => 'расход за месяц × тариф',
                'note' => 'В демо-модели суточный расход зависит от количества проживающих.',
            ],
            [
                'resource' => 'Газ',
                'basis' => 'показания счётчика, м³',
                'formula' => 'расход за месяц × тариф',
                'note' => 'В демо-модели бытовое потребление газа зависит от количества проживающих.',
            ],
            [
                'resource' => 'Отопление',
                'basis' => 'отопительный период и площадь квартиры',
                'formula' => 'Гкал × тариф; вне отопительного периода начисление равно 0',
                'note' => 'В демо-модели отопление начисляется только в октябре–марте, а в апреле–сентябре ежедневный эмулятор создаёт нулевые записи для полноты статистики.',
            ],
        ];
    }
}
