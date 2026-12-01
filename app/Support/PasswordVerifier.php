<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks a login password so that an unknown email costs the same as a wrong
 * password. Skipping the hash for unknown accounts makes those responses
 * measurably faster, which lets anyone enumerate registered emails by timing.
 */
class PasswordVerifier
{
    public static function verify(?User $user, string $password): bool
    {
        $matches = Hash::check($password, $user?->password ?? self::dummyHash());

        return $user !== null && $matches;
    }

    /**
     * A hash of a random secret, made with the current hashing driver and cost
     * so checking against it takes as long as checking a real password. It is
     * cached because PHP statics do not outlive a request: making it on every
     * miss would cost a second hash and leak timing the other way.
     */
    private static function dummyHash(): string
    {
        $driver = (string) config('hashing.driver', 'bcrypt');
        $key = 'auth:timing-dummy-hash:'.$driver.':'.md5((string) json_encode(config('hashing.'.$driver)));

        try {
            return Cache::rememberForever($key, fn () => Hash::make(Str::random(40)));
        } catch (Throwable $e) {
            Log::warning('auth.dummy_hash_cache_failed', ['reason' => $e->getMessage()]);

            return Hash::make(Str::random(40));
        }
    }
}
