<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ResourceType;
use App\Models\User;
use App\Services\SimulatorService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSimulatorController extends Controller
{
    public function __construct(
        private readonly SimulatorService $simulatorService,
    ) {
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'resource_code' => ['nullable', 'string', 'exists:resource_types,code'],
        ]);

        $from = CarbonImmutable::parse($validated['from']);
        $to = CarbonImmutable::parse($validated['to']);

        $resourceType = null;

        if (! empty($validated['resource_code'])) {
            $resourceType = ResourceType::query()
                ->where('code', $validated['resource_code'])
                ->first();
        }

        $users = User::query()
            ->where('role', 'resident')
            ->when(
                $validated['user_id'] ?? null,
                fn ($query, int $userId) => $query->where('id', $userId),
            )
            ->get();

        $results = $users->map(function (User $user) use ($from, $to, $resourceType): array {
            return $this->simulatorService->generateForUser($user, $from, $to, $resourceType);
        })->values();

        return response()->json([
            'message' => 'Пакетная обработка завершена.',
            'results' => $results,
            'summary' => [
                'users_processed' => $results->count(),
                'records_created' => $results->sum('created'),
            ],
        ]);
    }
}
