<?php
/**
 * Shared helpers for the Capacity Planner / Capacity Management module.
 * Safe to include on every page – guarded by function_exists().
 */

if (!defined('WL_HOURS_PER_ATTEMPT')) {
    /** Default estimated effort per assessment attempt (hours). */
    define('WL_HOURS_PER_ATTEMPT', 1.5);
}

if (!defined('WL_DEFAULT_WEEKLY_HOURS')) {
    /** Fallback weekly capacity when an assessor has no explicit setting. */
    define('WL_DEFAULT_WEEKLY_HOURS', 20.0);
}

if (!function_exists('wl_util_band')) {
    /**
     * Map utilisation % into a status band + human label.
     *
     * @return array{0:string,1:string} [band, label]
     */
    function wl_util_band(float $pct): array
    {
        if ($pct >= 100) return ['danger', 'Overloaded'];
        if ($pct >= 80)  return ['warn',   'Near capacity'];
        if ($pct >= 50)  return ['ok',     'Healthy'];
        return ['low', 'Available'];
    }
}

if (!function_exists('wl_format_hours')) {
    function wl_format_hours(?float $h): string
    {
        if ($h === null || $h <= 0) return '—';
        if ($h < 24) return number_format($h, 1) . 'h';
        return number_format($h / 24, 1) . 'd';
    }
}

if (!function_exists('wl_tat_from_row')) {
    /** Convert a raw seconds value to hours (float|null). */
    function wl_tat_from_row($seconds): ?float
    {
        return $seconds === null ? null : round(((float) $seconds) / 3600, 1);
    }
}

if (!function_exists('wl_period_label')) {
    function wl_period_label(int $days): string
    {
        return match ($days) {
            7   => 'Last 7 days',
            30  => 'Last 30 days',
            90  => 'Last 90 days',
            180 => 'Last 6 months',
            default => 'Last ' . $days . ' days',
        };
    }
}