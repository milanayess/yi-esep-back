<?php

namespace App\Services;

use App\Models\MeterReading;
use App\Models\ResourceType;
use App\Models\SimulatorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class SimulatorService
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function generateForUser(
        User $user,
        CarbonInterface $from,
        CarbonInterface $to,
        ?ResourceType $resourceType = null,
    ): array {
        $fromDate = CarbonImmutable::parse($from)->startOfDay();
        $toDate = CarbonImmutable::parse($to)->startOfDay();

        if ($toDate->lessThan($fromDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $profiles = SimulatorProfile::query()
            ->with('resourceType')
            ->where('user_id', $user->id)
            ->where('auto_enabled', true)
            ->when($resourceType, fn ($query) => $query->where('resource_type_id', $resourceType->id))
            ->get();

        $created = 0;
        $details = [];

        foreach ($profiles as $profile) {
            $resource = $profile->resourceType;

            if (! $resource) {
                continue;
            }

            $previousReading = MeterReading::query()
                ->where('user_id', $user->id)
                ->where('resource_type_id', $resource->id)
                ->where('reading_date', '<', $fromDate->toDateString())
                ->orderByDesc('reading_date')
                ->first();

            $currentReadingValue = $previousReading
                ? (float) $previousReading->reading_value
                : (float) $profile->initial_reading;

            $resourceCreated = 0;
            $cursor = $fromDate;

            while ($cursor->lessThanOrEqualTo($toDate)) {
                $existing = MeterReading::query()
                    ->where('user_id', $user->id)
                    ->where('resource_type_id', $resource->id)
                    ->whereDate('reading_date', $cursor->toDateString())
                    ->first();

                if ($existing) {
                    $currentReadingValue = (float) $existing->reading_value;
                    $cursor = $cursor->addDay();

                    continue;
                }

                $volume = $this->dailyVolume($profile, $resource, $cursor, $user);

                if ($volume <= 0 && $resource->code !== 'heating') {
                    $cursor = $cursor->addDay();

                    continue;
                }

                $volume = round(max(0.0, $volume), 3);

                if ($volume > 0) {
                    $currentReadingValue = round($currentReadingValue + $volume, 3);
                }

                MeterReading::create([
                    'user_id' => $user->id,
                    'resource_type_id' => $resource->id,
                    'reading_date' => $cursor->toDateString(),
                    'reading_value' => $currentReadingValue,
                    'volume' => $volume,
                    'source' => 'simulated',
                    'note' => $this->noteForVolume($resource, $volume),
                ]);

                $resourceCreated++;
                $created++;
                $cursor = $cursor->addDay();
            }

            $details[] = [
                'resource' => $resource->name,
                'resource_code' => $resource->code,
                'created' => $resourceCreated,
            ];
        }

        return [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'apartment_number' => $user->apartment_number,
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'created' => $created,
            'details' => $details,
        ];
    }

    /**
     * Создаёт недостающие автоматические показания до указанной даты.
     * Метод идемпотентный: уже существующие записи не дублируются.
     *
     * @return array<string, mixed>
     */
    public function generateMissingForUserUntil(
        User $user,
        CarbonInterface $to,
        ?ResourceType $resourceType = null,
    ): array {
        $toDate = CarbonImmutable::parse($to)->startOfDay();

        $profiles = SimulatorProfile::query()
            ->with('resourceType')
            ->where('user_id', $user->id)
            ->where('auto_enabled', true)
            ->when($resourceType, fn ($query) => $query->where('resource_type_id', $resourceType->id))
            ->get();

        $created = 0;
        $details = [];
        $firstFromDate = null;

        foreach ($profiles as $profile) {
            $resource = $profile->resourceType;

            if (! $resource) {
                continue;
            }

            $latestReading = MeterReading::query()
                ->where('user_id', $user->id)
                ->where('resource_type_id', $resource->id)
                ->where('reading_date', '<=', $toDate->toDateString())
                ->orderByDesc('reading_date')
                ->first();

            $fromDate = $latestReading
                ? CarbonImmutable::parse($latestReading->reading_date)->addDay()->startOfDay()
                : $toDate->startOfMonth();

            if (! $firstFromDate || $fromDate->lessThan($firstFromDate)) {
                $firstFromDate = $fromDate;
            }

            if ($fromDate->greaterThan($toDate)) {
                $details[] = [
                    'resource' => $resource->name,
                    'resource_code' => $resource->code,
                    'from' => $fromDate->toDateString(),
                    'to' => $toDate->toDateString(),
                    'created' => 0,
                    'status' => 'up_to_date',
                ];

                continue;
            }

            $result = $this->generateForUser($user, $fromDate, $toDate, $resource);
            $created += (int) $result['created'];

            $details[] = [
                'resource' => $resource->name,
                'resource_code' => $resource->code,
                'from' => $fromDate->toDateString(),
                'to' => $toDate->toDateString(),
                'created' => (int) $result['created'],
                'status' => (int) $result['created'] > 0 ? 'generated' : 'up_to_date',
            ];
        }

        return [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'apartment_number' => $user->apartment_number,
            'from' => ($firstFromDate ?: $toDate)->toDateString(),
            'to' => $toDate->toDateString(),
            'created' => $created,
            'details' => $details,
        ];
    }

    private function dailyVolume(
        SimulatorProfile $profile,
        ResourceType $resourceType,
        CarbonInterface $date,
        User $user,
    ): float {
        if ($resourceType->code === 'heating' && ! $this->consumptionService->isHeatingSeasonMonth($date)) {
            return 0.0;
        }

        $variation = (int) $profile->variation_percent;
        $deviation = $variation > 0
            ? mt_rand(-$variation * 10, $variation * 10) / 1000
            : 0;

        $base = (float) $profile->base_daily_usage;
        $seasonality = (float) $profile->seasonality_factor * $this->monthFactor($resourceType->code, $date->month);
        $householdFactor = $this->householdFactor($resourceType->code, $user);

        return round(max(0.001, $base * $seasonality * $householdFactor * (1 + $deviation)), 3);
    }

    private function householdFactor(string $resourceCode, User $user): float
    {
        $people = max(1, (int) ($user->residents_count ?: 1));
        $area = max(20.0, (float) ($user->area_m2 ?: 50.0));

        return match ($resourceCode) {
            'cold_water', 'hot_water' => 0.35 + ($people * 0.65),
            'electricity' => 0.70 + ($people * 0.32),
            'gas' => 0.50 + ($people * 0.28),
            'heating' => $area / 50.0,
            default => 1.00,
        };
    }

    private function monthFactor(string $resourceCode, int $month): float
    {
        return match ($resourceCode) {
            'cold_water' => in_array($month, [6, 7, 8], true) ? 1.12 : 0.98,
            'hot_water' => in_array($month, [12, 1, 2], true) ? 1.18 : 0.92,
            'electricity' => in_array($month, [12, 1, 2], true) ? 1.22 : 1.00,
            'gas' => in_array($month, [10, 11, 12, 1, 2, 3], true) ? 1.30 : 0.70,
            'heating' => in_array($month, [10, 11, 12, 1, 2, 3], true) ? 1.50 : 0.00,
            default => 1.00,
        };
    }

    private function noteForVolume(ResourceType $resourceType, float $volume): string
    {
        if ($resourceType->code === 'heating' && $volume <= 0) {
            return 'Отопление вне сезона: ежедневная запись создана для статистики, расход и начисление равны 0.';
        }

        return 'Ежедневный автоматический эмулятор обновил показания с учётом площади квартиры и количества проживающих.';
    }
}
