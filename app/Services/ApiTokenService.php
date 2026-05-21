<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\CarbonInterface;

class ApiTokenService
{
    public function issue(User $user, string $name = 'web', ?CarbonInterface $expiresAt = null): string
    {
        $plainTextToken = bin2hex(random_bytes(32));

        ApiToken::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plainTextToken),
            'expires_at' => $expiresAt,
        ]);

        return $plainTextToken;
    }

    public function findByPlainText(string $plainTextToken): ?ApiToken
    {
        return ApiToken::with('user')
            ->where('token_hash', hash('sha256', $plainTextToken))
            ->first();
    }
}
