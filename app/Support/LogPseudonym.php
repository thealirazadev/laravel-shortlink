<?php

namespace App\Support;

/**
 * Stable, non-reversible stand-ins for personal data in log context. The same
 * input always maps to the same value, so repeated events (for example failed
 * logins against one account) can still be correlated, but logs never hold
 * the raw value. Keyed with the app key, like ClientIp, so a log reader cannot
 * confirm a guessed email by hashing it.
 */
class LogPseudonym
{
    public static function email(string $email): string
    {
        $normalized = mb_strtolower(trim($email));

        return substr(hash_hmac('sha256', 'email:'.$normalized, (string) config('app.key')), 0, 16);
    }
}
