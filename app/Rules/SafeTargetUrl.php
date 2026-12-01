<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;

/**
 * Rejects link targets that are valid URLs but unsafe to redirect to.
 *
 * The scheme check (http/https only) lives in the `url` rule. This rule covers
 * what that one lets through:
 *
 * - A target on the shortener's own host. A short link pointing at another
 *   short link (or at itself) builds redirect chains and loops, and lets a
 *   deleted or expired destination be hidden behind a fresh code.
 * - Credentials in the authority (`https://bank.example@evil.example/`).
 *   Browsers ignore the part before `@`, so it only serves to make the real
 *   destination look like a different, trusted host.
 */
class SafeTargetUrl implements ValidationRule
{
    public function __construct(private readonly ?Request $request = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $parts = parse_url($value);
        $host = is_array($parts) ? self::normaliseHost($parts['host'] ?? '') : '';

        if ($host === '') {
            $fail('The :attribute must include a host.');

            return;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('The :attribute must not contain a username or password.');

            return;
        }

        if (in_array($host, $this->ownHosts(), true)) {
            $fail('The :attribute must not point at this link shortener.');
        }
    }

    /**
     * @return list<string>
     */
    private function ownHosts(): array
    {
        $hosts = [self::normaliseHost((string) parse_url((string) config('app.url'), PHP_URL_HOST))];

        if ($this->request !== null) {
            $hosts[] = self::normaliseHost($this->request->getHost());
        }

        return array_values(array_filter(array_unique($hosts)));
    }

    /**
     * Lower-cases a host and strips the trailing dot of a fully-qualified name,
     * so `SHORT.example.` and `short.example` compare equal.
     */
    private static function normaliseHost(string $host): string
    {
        return rtrim(strtolower(trim($host, '[]')), '.');
    }
}
