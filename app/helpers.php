<?php

use App\Services\Settings;
use App\Support\Money;

if (! function_exists('money')) {
    function money(?int $cents, ?string $currency = null): string
    {
        return Money::format($cents, $currency ?? config('store.currency', 'USD'));
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('parse_email_list')) {
    /**
     * Split a list of addresses (comma, semicolon or newline separated) into lowercase,
     * unique entries. Invalid entries are dropped unless $keepInvalid (for validation).
     *
     * @return list<string>
     */
    function parse_email_list(?string $value, bool $keepInvalid = false): array
    {
        return collect(preg_split('/[\s,;]+/', strtolower((string) $value), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($email) => $keepInvalid || filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }
}

if (! function_exists('notification_emails')) {
    /**
     * Staff recipients of website alerts (contact messages, quote requests and responses,
     * registrations, wholesale applications): Admin → Settings → Sales notification emails.
     *
     * @return list<string>
     */
    function notification_emails(): array
    {
        return parse_email_list(setting('sales.notification_email'));
    }
}

if (! function_exists('countries')) {
    /** ISO 3166-1 alpha-2 => name. */
    function countries(): array
    {
        return require resource_path('data/countries.php');
    }
}

if (! function_exists('like_term')) {
    /** Wrap user input for a LIKE query with % and escape its own wildcards. */
    function like_term(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($value)).'%';
    }
}
