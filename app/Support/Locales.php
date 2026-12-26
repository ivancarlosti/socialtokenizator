<?php

namespace App\Support;

use App\Models\Setting;

class Locales
{
    public const SESSION_KEY = 'locale';

    /**
     * Locale code => metadata.
     *
     * The seven locales mirror ivancarlosti/sync. Codes use underscores here
     * because they are used as database column suffixes (headline_en_US,
     * description_pt_BR, ...). Hyphenated aliases (en-US, pt-BR, ...) are
     * accepted anywhere a locale is read from user input.
     *
     * @return array<string, array{name:string, flag:string, english:string, rtl:bool}>
     */
    public static function supported(): array
    {
        return [
            'pt_BR' => ['name' => 'Português (Brasil)', 'flag' => 'br', 'english' => 'Brazilian Portuguese', 'rtl' => false],
            'en_US' => ['name' => 'English (US)',        'flag' => 'us', 'english' => 'English (US)',        'rtl' => false],
            'es_MX' => ['name' => 'Español (México)',    'flag' => 'mx', 'english' => 'Spanish (Mexico)',     'rtl' => false],
            'fr_FR' => ['name' => 'Français (France)',   'flag' => 'fr', 'english' => 'French (France)',      'rtl' => false],
            'h_CN'  => ['name' => '中文（简体）',         'flag' => 'cn', 'english' => 'Chinese (Simplified)', 'rtl' => false],
            'hi_IN' => ['name' => 'हिन्दी (भारत)',         'flag' => 'in', 'english' => 'Hindi (India)',        'rtl' => false],
            'ar_SA' => ['name' => 'العربية (السعودية)',   'flag' => 'sa', 'english' => 'Arabic (Saudi Arabia)', 'rtl' => true],
        ];
    }

    /**
     * Canonical locale codes.
     *
     * @return string[]
     */
    public static function codes(): array
    {
        return array_keys(self::supported());
    }

    /**
     * Normalize a locale code from input/URL/settings to the canonical
     * underscore form, or null when it is not supported.
     */
    public static function normalize(?string $locale): ?string
    {
        $locale = trim((string) $locale);
        if ($locale === '') {
            return null;
        }

        $aliases = [
            'zh'         => 'h_CN',
            'zh_cn'      => 'h_CN',
            'zh_hans'    => 'h_CN',
            'zh_hans_cn' => 'h_CN',
            'cn'         => 'h_CN',
            'ar'         => 'ar_SA',
            'fr'         => 'fr_FR',
            'hi'         => 'hi_IN',
            'en'         => 'en_US',
            'es'         => 'es_MX',
            'pt'         => 'pt_BR',
        ];

        $needle = strtolower(str_replace('-', '_', $locale));

        foreach (self::codes() as $code) {
            if (strtolower($code) === $needle) {
                return $code;
            }
        }

        return $aliases[$needle] ?? null;
    }

    public static function isSupported(?string $locale): bool
    {
        return self::normalize($locale) !== null;
    }

    /**
     * Global default locale configured in admin settings.
     */
    public static function default(): string
    {
        try {
            $configured = (string) Setting::get('default_locale', config('app.locale', 'en_US'));
        } catch (\Throwable) {
            $configured = (string) config('app.locale', 'en_US');
        }

        return self::normalize($configured) ?? 'en_US';
    }

    /**
     * Domain => locale mappings configured in admin settings.
     *
     * @return array<int, array{domain:string, locale:string}>
     */
    public static function domainMappings(): array
    {
        try {
            $raw = Setting::get('domain_locales', '');
        } catch (\Throwable) {
            return [];
        }

        if (is_array($raw)) {
            $data = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $data = json_decode($raw, true);
        } else {
            $data = [];
        }

        if (! is_array($data)) {
            return [];
        }

        $mappings = [];

        // Support both [{domain, locale}] and {domain: locale} shapes.
        if (array_is_list($data)) {
            foreach ($data as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $domain = self::normalizeDomain((string) ($row['domain'] ?? $row['host'] ?? ''));
                $locale = self::normalize((string) ($row['locale'] ?? ''));
                if ($domain !== '' && $locale !== null) {
                    $mappings[] = ['domain' => $domain, 'locale' => $locale];
                }
            }
        } else {
            foreach ($data as $domain => $locale) {
                $domain = self::normalizeDomain((string) $domain);
                $locale = self::normalize(is_string($locale) ? $locale : '');
                if ($domain !== '' && $locale !== null) {
                    $mappings[] = ['domain' => $domain, 'locale' => $locale];
                }
            }
        }

        return $mappings;
    }

    /**
     * Resolve the default locale for a hostname. Exact matches win over
     * wildcard entries (*.example.com); the most specific wildcard wins.
     */
    public static function defaultForHost(?string $host): string
    {
        $host = self::normalizeHost((string) $host);

        if ($host !== '') {
            $mappings = self::domainMappings();

            // 1. Exact domain match.
            foreach ($mappings as $mapping) {
                if (! str_starts_with($mapping['domain'], '*.') && $mapping['domain'] === $host) {
                    return $mapping['locale'];
                }
            }

            // 2. Wildcard match, preferring the longest suffix.
            $bestLocale = null;
            $bestLength = -1;
            foreach ($mappings as $mapping) {
                if (! str_starts_with($mapping['domain'], '*.')) {
                    continue;
                }
                $suffix = substr($mapping['domain'], 2);
                if ($host !== $suffix && str_ends_with($host, '.'.$suffix) && strlen($suffix) > $bestLength) {
                    $bestLength = strlen($suffix);
                    $bestLocale = $mapping['locale'];
                }
            }
            if ($bestLocale !== null) {
                return $bestLocale;
            }
        }

        return self::default();
    }

    /**
     * Resolve the default locale for the current HTTP request's host.
     */
    public static function defaultForRequest(?\Illuminate\Http\Request $request = null): string
    {
        $request ??= request();

        try {
            $host = $request?->getHost();
        } catch (\Throwable) {
            $host = null;
        }

        return self::defaultForHost($host);
    }

    /**
     * Lowercase a hostname and remove any port number.
     */
    public static function normalizeHost(?string $host): string
    {
        $host = strtolower(trim((string) $host));

        // Tolerate users pasting a full URL into the admin field.
        if (str_contains($host, '://')) {
            $host = (string) parse_url($host, PHP_URL_HOST);
        }

        $host = preg_replace('#/.*$#', '', $host) ?? $host;
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        return rtrim($host, '.');
    }

    /**
     * Normalize a domain mapping key, preserving an optional "*." prefix.
     */
    public static function normalizeDomain(?string $domain): string
    {
        $domain = strtolower(trim((string) $domain));

        if ($domain === '') {
            return '';
        }

        if (str_contains($domain, '://')) {
            $domain = (string) parse_url($domain, PHP_URL_HOST);
            $domain = strtolower($domain);
        }

        $domain = preg_replace('#/.*$#', '', $domain) ?? $domain;

        $wildcard = false;
        if (str_starts_with($domain, '*.')) {
            $wildcard = true;
            $domain = substr($domain, 2);
        }

        $domain = self::normalizeHost($domain);

        if ($domain === '') {
            return '';
        }

        return $wildcard ? '*.' . $domain : $domain;
    }

    /**
     * Validate a domain mapping entry (exact host or *.suffix wildcard).
     */
    public static function isValidDomain(string $domain): bool
    {
        $normalized = self::normalizeDomain($domain);
        if ($normalized === '' || strlen($normalized) > 253) {
            return false;
        }

        return (bool) preg_match(
            '/^(?:\*\.)?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/i',
            $normalized
        );
    }

    public static function flagUrl(string $locale): ?string
    {
        $locale = self::normalize($locale);
        $supported = self::supported();
        if ($locale === null || ! isset($supported[$locale])) {
            return null;
        }
        return 'https://flagcdn.com/w40/'.$supported[$locale]['flag'].'.png';
    }

    public static function englishName(string $locale): string
    {
        $locale = self::normalize($locale) ?? $locale;
        return self::supported()[$locale]['english'] ?? $locale;
    }

    public static function direction(string $locale): string
    {
        $locale = self::normalize($locale) ?? $locale;
        return ! empty(self::supported()[$locale]['rtl']) ? 'rtl' : 'ltr';
    }

    /**
     * Database-safe locale suffix (e.g. en_US, h_CN).
     */
    public static function columnSuffix(string $locale): string
    {
        return self::normalize($locale) ?? str_replace('-', '_', $locale);
    }

    public static function headlineColumn(string $locale): string
    {
        return 'headline_'.self::columnSuffix($locale);
    }

    public static function descriptionColumn(string $locale): string
    {
        return 'description_'.self::columnSuffix($locale);
    }

    public static function categoryNameColumn(string $locale): string
    {
        return 'name_'.self::columnSuffix($locale);
    }

    /**
     * BCP-47-ish tag for HTML lang / OpenGraph locale attributes.
     */
    public static function htmlLang(string $locale): string
    {
        return str_replace('_', '-', self::columnSuffix($locale));
    }

    /**
     * OpenGraph locale uses the underscore form (en_US).
     */
    public static function ogLocale(string $locale): string
    {
        return self::columnSuffix($locale);
    }
}
