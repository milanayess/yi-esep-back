<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ConsumptionService;
use App\Services\ResidentSetupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly ConsumptionService $consumptionService,
        private readonly ResidentSetupService $residentSetupService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $month = $request->query('month');

        $residents = User::query()
            ->where('role', 'resident')
            ->orderByRaw('CASE WHEN is_active = 0 THEN 0 ELSE 1 END')
            ->orderByRaw('CAST(apartment_number AS UNSIGNED), apartment_number')
            ->get()
            ->map(function (User $user) use ($month): array {
                $summary = $this->consumptionService->summaryForUser($user, $month);

                return array_merge($this->userPayload($user), [
                    'month_total' => (float) $summary['totals']['amount'],
                    'month_consumption' => (float) $summary['totals']['consumption'],
                    'resources' => collect($summary['resources'])->map(fn (array $resource): array => [
                        'code' => $resource['code'],
                        'name' => $resource['name'],
                        'consumption' => $resource['consumption'],
                        'amount' => $resource['monthly_cost'],
                        'billing_basis' => $resource['billing_basis'],
                    ])->values()->all(),
                ]);
            })
            ->values();

        $employees = User::query()
            ->where('role', 'employee')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => $this->userPayload($user))
            ->values();

        return response()->json([
            'users' => $residents,
            'residents' => $residents,
            'employees' => $employees,
            'stats' => [
                'residents_count' => $residents->where('is_active', true)->count(),
                'pending_residents_count' => $residents->where('registration_status', 'pending')->count(),
                'employees_count' => $employees->where('is_active', true)->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['nullable', Rule::in(['resident', 'employee'])],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::min(6)],
            'apartment_number' => ['nullable', 'string', 'max:20', 'required_if:role,resident'],
            'account_number' => ['nullable', 'string', 'max:40', 'required_if:role,resident', 'unique:users,account_number'],
            'address' => ['nullable', 'string', 'max:255', 'required_if:role,resident'],
            'floor' => ['nullable', 'integer', 'min:1', 'max:99'],
            'area_m2' => ['nullable', 'numeric', 'min:10', 'max:1000'],
            'residents_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'phone' => ['required', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $role = $validated['role'] ?? 'resident';
        $isActive = (bool) ($validated['is_active'] ?? true);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? $this->technicalEmail($role, $validated['phone'], $validated['account_number'] ?? null),
            'password' => Hash::make($validated['password']),
            'role' => $role,
            'apartment_number' => $role === 'resident' ? ($validated['apartment_number'] ?? null) : null,
            'account_number' => $role === 'resident' ? ($validated['account_number'] ?? null) : $this->employeeAccountNumber(),
            'address' => $role === 'resident' ? ($validated['address'] ?? null) : 'г. Бишкек, управляющая компания',
            'floor' => $role === 'resident' ? ($validated['floor'] ?? null) : null,
            'area_m2' => $role === 'resident' ? ($validated['area_m2'] ?? null) : null,
            'residents_count' => $role === 'resident' ? ($validated['residents_count'] ?? 1) : null,
            'phone' => $validated['phone'] ?? null,
            'is_active' => $isActive,
            'registration_status' => $isActive ? 'approved' : 'pending',
            'receipt_code' => $role === 'resident' ? $this->receiptCodeFor((string) ($validated['account_number'] ?? '')) : null,
            'phone_verified_at' => ! empty($validated['phone']) ? now() : null,
        ]);

        if ($role === 'resident') {
            $this->residentSetupService->createDefaultProfiles($user);
        }

        return response()->json([
            'message' => $role === 'employee' ? 'Сотрудник добавлен.' : 'Жилец добавлен.',
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $user->forceFill([
            'is_active' => (bool) $validated['is_active'],
            'registration_status' => $validated['is_active'] ? 'approved' : ($user->registration_status === 'pending' ? 'pending' : 'blocked'),
        ])->save();

        return response()->json([
            'message' => $validated['is_active'] ? 'Кабинет подтверждён и активирован.' : 'Кабинет заблокирован.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }


    private function employeeAccountNumber(): string
    {
        $nextId = ((int) User::query()->where('role', 'employee')->count()) + 1;

        do {
            $accountNumber = 'EMP-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);
            $nextId++;
        } while (User::query()->where('account_number', $accountNumber)->exists());

        return $accountNumber;
    }

    private function technicalEmail(string $role, string $phone, ?string $accountNumber = null): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: (string) ($accountNumber ?: uniqid('', true));
        $suffix = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '', (string) $accountNumber));
        $suffix = $suffix !== '' ? $suffix : substr($digits, -8);

        return $role . '_' . $suffix . '_' . substr($digits, -8) . '@myresource.local';
    }

    private function receiptCodeFor(string $accountNumber): string
    {
        $digits = preg_replace('/\D+/', '', $accountNumber) ?: '0000';

        return str_pad(substr($digits, -4), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'apartment_number' => $user->apartment_number,
            'account_number' => $user->account_number,
            'address' => $user->address,
            'floor' => $user->floor,
            'area_m2' => $user->area_m2 ? (float) $user->area_m2 : null,
            'residents_count' => $user->residents_count,
            'phone' => $user->phone,
            'is_active' => (bool) $user->is_active,
            'registration_status' => $user->registration_status,
            'receipt_code' => $user->role === 'resident' ? $user->receipt_code : null,
        ];
    }
}
