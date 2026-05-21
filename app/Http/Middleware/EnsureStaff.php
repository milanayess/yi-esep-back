<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, ['admin', 'employee'], true)) {
            return new JsonResponse([
                'message' => 'Доступ разрешён только администратору или сотруднику.',
            ], 403);
        }

        return $next($request);
    }
}
