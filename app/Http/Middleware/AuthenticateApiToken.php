<?php

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function __construct(
        private readonly ApiTokenService $tokenService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        if (! $plainTextToken) {
            return new JsonResponse([
                'message' => 'Требуется токен авторизации.',
            ], 401);
        }

        $apiToken = $this->tokenService->findByPlainText($plainTextToken);

        if (! $apiToken || ! $apiToken->user || ! $apiToken->user->is_active) {
            return new JsonResponse([
                'message' => 'Недействительный токен авторизации.',
            ], 401);
        }

        if ($apiToken->expires_at && $apiToken->expires_at->isPast()) {
            $apiToken->delete();

            return new JsonResponse([
                'message' => 'Срок действия токена истёк.',
            ], 401);
        }

        $apiToken->forceFill([
            'last_used_at' => now(),
        ])->save();

        $request->setUserResolver(fn () => $apiToken->user);
        $request->attributes->set('currentApiToken', $apiToken);

        return $next($request);
    }
}
