<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/** Z36 (review of Z35 P8): a «Να με θυμάσαι» cookie older than AUTH_REMEMBER_DAYS signs nobody in (RememberLimit) */
final class RememberLimitedUserProvider extends EloquentUserProvider
{
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        $user = parent::retrieveByToken($identifier, $token);
        if ($user instanceof User && RememberLimit::expired($user)) {
            RememberLimit::forget($user);

            return null;
        }

        return $user;
    }
}
