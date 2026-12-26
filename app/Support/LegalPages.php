<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * The operator details for the Terms of Use and Privacy Policy (config/legal.php).
 *
 * In production the pages are published only when every required value is set, so an
 * unfinished text is never shown. Elsewhere they always open, and a missing value shows
 * which environment variable to set instead of a made-up one.
 */
class LegalPages
{
    /** @var array<string, string> The required config keys and the variables that set them. */
    public const REQUIRED = [
        'operator_name' => 'LEGAL_OPERATOR_NAME',
        'contact_email' => 'LEGAL_CONTACT_EMAIL',
        'effective_date' => 'LEGAL_EFFECTIVE_DATE',
    ];

    public static function available(): bool
    {
        return ! app()->isProduction() || self::missing() === [];
    }

    /**
     * The variables of required values that are empty or invalid.
     *
     * @return list<string>
     */
    public static function missing(): array
    {
        $missing = [];

        foreach (self::REQUIRED as $key => $variable) {
            $valid = match ($key) {
                'contact_email' => filter_var(self::value($key), FILTER_VALIDATE_EMAIL) !== false,
                'effective_date' => self::effectiveDate() !== null,
                default => self::value($key) !== null,
            };

            if (! $valid) {
                $missing[] = $variable;
            }
        }

        return $missing;
    }

    /**
     * @return array{operator_name: ?string, registry_code: ?string, address: ?string, contact_email: ?string, effective_date: ?string}
     */
    public static function details(): array
    {
        $date = self::effectiveDate();

        return [
            'operator_name' => self::value('operator_name'),
            'registry_code' => self::value('registry_code'),
            'address' => self::value('address'),
            'contact_email' => self::value('contact_email'),
            'effective_date' => $date?->format('j F Y'),
        ];
    }

    private static function effectiveDate(): ?CarbonImmutable
    {
        $value = self::value('effective_date');

        if ($value === null) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        // createFromFormat() rolls invalid days over (2026-02-30 → 2 March); reject those.
        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function value(string $key): ?string
    {
        $value = trim((string) config('legal.'.$key));

        return $value === '' ? null : $value;
    }
}
