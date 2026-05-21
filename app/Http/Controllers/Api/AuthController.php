<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\ResidentSetupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        private readonly ApiTokenService $tokenService,
        private readonly ResidentSetupService $residentSetupService,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', Password::min(6)],
            'apartment_number' => ['required', 'string', 'max:20'],
            'account_number' => ['required', 'string', 'max:40', 'unique:users,account_number'],
            'address' => ['required', 'string', 'max:255'],
            'floor' => ['nullable', 'integer', 'min:1', 'max:99'],
            'area_m2' => ['nullable', 'numeric', 'min:10', 'max:1000'],
            'residents_count' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? $this->technicalEmail('resident', $validated['phone'], $validated['account_number']),
            'password' => Hash::make($validated['password']),
            'role' => 'resident',
            'apartment_number' => $validated['apartment_number'],
            'account_number' => $validated['account_number'],
            'address' => $validated['address'],
            'floor' => $validated['floor'] ?? null,
            'area_m2' => $validated['area_m2'] ?? null,
            'residents_count' => $validated['residents_count'] ?? 1,
            'phone' => $validated['phone'],
            'is_active' => false,
            'registration_status' => 'pending',
            'receipt_code' => $this->receiptCodeFor($validated['account_number']),
            'phone_verified_at' => now(),
        ]);

        $this->residentSetupService->createDefaultProfiles($user);

        return response()->json([
            'message' => 'Заявка на привязку квартиры отправлена администратору. После подтверждения можно войти по телефону и паролю или по номеру лицевого счёта и коду из квитанции.',
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'string', 'max:190'],
            'identifier' => ['nullable', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'login_type' => ['nullable', Rule::in(['email', 'phone', 'account_code'])],
            'role' => ['nullable', Rule::in(['resident', 'employee', 'admin'])],
        ]);

        $identifier = trim((string) ($validated['identifier'] ?? $validated['email'] ?? ''));
        $loginType = $validated['login_type'] ?? 'email';
        $role = $validated['role'] ?? null;

        if ($identifier === '') {
            return response()->json([
                'message' => 'Укажите email, номер телефона или номер лицевого счёта.',
            ], 422);
        }

        $user = $this->findUserForLogin($identifier, $loginType, $role);

        if (! $user) {
            return response()->json([
                'message' => 'Пользователь не найден.',
            ], 401);
        }

        if ($user->registration_status === 'pending' || ! $user->is_active) {
            return response()->json([
                'message' => 'Кабинет ещё не подтверждён администратором или временно заблокирован.',
            ], 403);
        }

        $passwordMatches = $loginType === 'account_code'
            ? hash_equals((string) $user->receipt_code, (string) $validated['password'])
            : Hash::check($validated['password'], $user->password);

        if (! $passwordMatches) {
            return response()->json([
                'message' => 'Неверные данные для входа.',
            ], 401);
        }

        $token = $this->tokenService->issue($user);

        return response()->json([
            'message' => 'Вход выполнен.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function residents(): JsonResponse
    {
        $residents = User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->orderByRaw('CAST(apartment_number AS UNSIGNED), apartment_number')
            ->get(['id', 'name', 'apartment_number', 'account_number', 'address', 'floor', 'area_m2', 'residents_count']);

        return response()->json([
            'residents' => $residents->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'apartment_number' => $user->apartment_number,
                'account_number' => $user->account_number,
                'address' => $user->address,
                'floor' => $user->floor,
                'area_m2' => $user->area_m2 ? (float) $user->area_m2 : null,
                'residents_count' => $user->residents_count,
            ])->values(),
        ]);
    }

    public function residentLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resident_id' => ['required', 'integer'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('id', $validated['resident_id'])
            ->where('role', 'resident')
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Жилец не найден, кабинет отключён или пароль указан неверно.',
            ], 401);
        }

        $token = $this->tokenService->issue($user);

        return response()->json([
            'message' => 'Вход жильца выполнен.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $apiToken = $request->attributes->get('currentApiToken');

        if ($apiToken) {
            $apiToken->delete();
        }

        return response()->json([
            'message' => 'Вы вышли из системы.',
        ]);
    }

    private function findUserForLogin(string $identifier, string $loginType, ?string $role): ?User
    {
        $query = User::query();

        if ($role) {
            $query->where('role', $role);
        }

        if ($loginType === 'account_code') {
            return $query->where('account_number', $identifier)->first();
        }

        if ($loginType === 'phone') {
            $normalized = $this->normalizePhone($identifier);

            return $query->get()->first(
                fn (User $user): bool => $this->normalizePhone((string) $user->phone) === $normalized
            );
        }

        return $query->where('email', $identifier)->first();
    }

    private function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?: $phone;
    }

    private function receiptCodeFor(string $accountNumber): string
    {
        $digits = preg_replace('/\D+/', '', $accountNumber) ?: '0000';

        return str_pad(substr($digits, -4), 4, '0', STR_PAD_LEFT);
    }


    private function technicalEmail(string $role, string $phone, ?string $accountNumber = null): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: (string) ($accountNumber ?: uniqid('', true));
        $suffix = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '', (string) $accountNumber));
        $suffix = $suffix !== '' ? $suffix : substr($digits, -8);

        return $role . '_' . $suffix . '_' . substr($digits, -8) . '@myresource.local';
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
