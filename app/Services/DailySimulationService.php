<?php

namespace App\Services;

use App\Models\MeterReading;
use App\Models\SimulatorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class DailySimulationService
{
    private const CACHE_KEY_PREFIX = 'myresource_daily_simulator_';

    public function __construct(
        private readonly SimulatorService $simulatorService,
    ) {
    }

    /**
     * Проверяет наличие ежедневных данных и создаёт недостающие показания за текущую дату.
     * Метод можно безопасно вызывать из разных кабинетов: повторные запуски не создают дубли.
     *
     * @return array<string, mixed>
     */
    public function ensureCurrentData(CarbonInterface|string|null $date = null, bool $force = false): array
    {
        $targetDate = $this->resolveDate($date);
        $cacheKey = self::CACHE_KEY_PREFIX . $targetDate->toDateString();
        $activeResidents = $this->activeResidentsCount();
        $expectedRecords = $this->activeProfileCount();
        $before = $this->countersForDate($targetDate);

        if (! $force && Cache::has($cacheKey) && $this->isComplete($before, $expectedRecords)) {
            return $this->buildResponse(
                targetDate: $targetDate,
                activeResidents: $activeResidents,
                expectedRecords: $expectedRecords,
                before: $before,
                after: $before,
                recordsCreated: 0,
                skipped: true,
                results: [],
            );
        }

        $results = User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->orderByRaw('CAST(apartment_number AS UNSIGNED), apartment_number')
            ->get()
            ->map(fn (User $user): array => $this->simulatorService->generateMissingForUserUntil($user, $targetDate))
            ->values()
            ->all();

        $recordsCreated = array_sum(array_map(fn (array $result): int => (int) $result['created'], $results));
        $after = $this->countersForDate($targetDate);

        Cache::put($cacheKey, [
            'date' => $targetDate->toDateString(),
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'records_created' => $recordsCreated,
            'today_records' => $after['records'],
        ], $targetDate->endOfDay()->addMinutes(10));

        return $this->buildResponse(
            targetDate: $targetDate,
            activeResidents: $activeResidents,
            expectedRecords: $expectedRecords,
            before: $before,
            after: $after,
            recordsCreated: $recordsCreated,
            skipped: false,
            results: $results,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function statusForDate(CarbonInterface|string|null $date = null): array
    {
        $targetDate = $this->resolveDate($date);
        $activeResidents = $this->activeResidentsCount();
        $expectedRecords = $this->activeProfileCount();
        $counters = $this->countersForDate($targetDate);

        return $this->buildResponse(
            targetDate: $targetDate,
            activeResidents: $activeResidents,
            expectedRecords: $expectedRecords,
            before: $counters,
            after: $counters,
            recordsCreated: 0,
            skipped: true,
            results: [],
        );
    }

    private function resolveDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::parse($date->toDateString())->startOfDay();
        }

        return $date
            ? CarbonImmutable::parse($date)->startOfDay()
            : CarbonImmutable::now()->startOfDay();
    }

    private function activeResidentsCount(): int
    {
        return User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->count();
    }

    private function activeProfileCount(): int
    {
        return SimulatorProfile::query()
            ->where('auto_enabled', true)
            ->whereHas('user', fn ($query) => $query
                ->where('role', 'resident')
                ->where('is_active', true))
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function countersForDate(CarbonImmutable $date): array
    {
        $baseQuery = MeterReading::query()->whereDate('reading_date', $date->toDateString());

        return [
            'records' => (clone $baseQuery)->count(),
            'simulated_records' => (clone $baseQuery)->where('source', 'simulated')->count(),
            'manual_records' => (clone $baseQuery)->where('source', 'manual')->count(),
            'residents_with_readings' => (clone $baseQuery)->distinct('user_id')->count('user_id'),
            'resources_with_readings' => (clone $baseQuery)->distinct('resource_type_id')->count('resource_type_id'),
            'latest_generated_at' => (clone $baseQuery)->max('created_at'),
        ];
    }

    /**
     * @param array<string, mixed> $counters
     */
    private function isComplete(array $counters, int $expectedRecords): bool
    {
        return $expectedRecords > 0 && (int) $counters['records'] >= $expectedRecords;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<int, array<string, mixed>> $results
     * @return array<string, mixed>
     */
    private function buildResponse(
        CarbonImmutable $targetDate,
        int $activeResidents,
        int $expectedRecords,
        array $before,
        array $after,
        int $recordsCreated,
        bool $skipped,
        array $results,
    ): array {
        return [
            'date' => $targetDate->toDateString(),
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'skipped' => $skipped,
            'is_complete' => $this->isComplete($after, $expectedRecords),
            'active_residents' => $activeResidents,
            'expected_today_records' => $expectedRecords,
            'residents_with_today_data' => (int) $after['residents_with_readings'],
            'today_records' => (int) $after['records'],
            'today_simulated_records' => (int) $after['simulated_records'],
            'today_manual_records' => (int) $after['manual_records'],
            'records_before' => (int) $before['records'],
            'records_created' => $recordsCreated,
            'latest_generated_at' => $after['latest_generated_at'],
            'results' => array_map(fn (array $result): array => [
                'user_id' => $result['user_id'],
                'user_name' => $result['user_name'],
                'apartment_number' => $result['apartment_number'],
                'created' => (int) $result['created'],
            ], $results),
        ];
    }
}
