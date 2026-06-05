<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Helper;

/**
 * Parses and formats time estimates in human-readable format.
 *
 * Supported input formats: "3w", "4d", "5h", "30m", "4d 5h 30m", "2w 3d".
 * Internally stored as total minutes.
 *
 * @package Clesson\TicketSystem
 * @subpackage Helper
 */
class TimeEstimateHelper
{
    /**
     * Minutes per hour.
     */
    private const MINUTES_PER_HOUR = 60;

    /**
     * Hours per working day.
     */
    private const HOURS_PER_DAY = 8;

    /**
     * Days per working week.
     */
    private const DAYS_PER_WEEK = 5;

    /**
     * Parses a human-readable time estimate string into total minutes.
     *
     * @param string $input e.g. "4d 5h 30m", "2w", "60m"
     * @return int Total minutes, or 0 if unparseable
     */
    public static function parseToMinutes(string $input): int
    {
        $input = trim($input);

        if ($input === '') {
            return 0;
        }

        $totalMinutes = 0;
        $pattern = '/(\d+)\s*(w|d|h|m)/i';

        if (preg_match_all($pattern, $input, $matches, PREG_SET_ORDER) === 0) {
            return 0;
        }

        foreach ($matches as $match) {
            $value = (int) $match[1];
            $unit = strtolower($match[2]);

            $totalMinutes += match ($unit) {
                'w' => $value * self::DAYS_PER_WEEK * self::HOURS_PER_DAY * self::MINUTES_PER_HOUR,
                'd' => $value * self::HOURS_PER_DAY * self::MINUTES_PER_HOUR,
                'h' => $value * self::MINUTES_PER_HOUR,
                'm' => $value,
                default => 0,
            };
        }

        return $totalMinutes;
    }

    /**
     * Formats total minutes into a human-readable string.
     *
     * @param int $minutes Total minutes
     * @return string e.g. "1w 2d 3h 30m"
     */
    public static function formatFromMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $parts = [];
        $minutesPerWeek = self::DAYS_PER_WEEK * self::HOURS_PER_DAY * self::MINUTES_PER_HOUR;
        $minutesPerDay = self::HOURS_PER_DAY * self::MINUTES_PER_HOUR;

        $weeks = intdiv($minutes, $minutesPerWeek);
        $minutes -= $weeks * $minutesPerWeek;

        $days = intdiv($minutes, $minutesPerDay);
        $minutes -= $days * $minutesPerDay;

        $hours = intdiv($minutes, self::MINUTES_PER_HOUR);
        $minutes -= $hours * self::MINUTES_PER_HOUR;

        if ($weeks > 0) {
            $parts[] = $weeks . 'w';
        }
        if ($days > 0) {
            $parts[] = $days . 'd';
        }
        if ($hours > 0) {
            $parts[] = $hours . 'h';
        }
        if ($minutes > 0) {
            $parts[] = $minutes . 'm';
        }

        return implode(' ', $parts);
    }

    /**
     * Renders an HTML progress bar comparing estimated vs. logged time.
     *
     * If estimated >= logged, the bar is green (within budget).
     * If logged > estimated, the bar is red (over budget).
     * The wider value defines 100% width.
     *
     * @param int $estimateMinutes Total estimated minutes
     * @param int $loggedMinutes Total logged minutes
     * @return string HTML fragment
     */
    public static function renderProgressBar(int $estimateMinutes, int $loggedMinutes): string
    {
        if ($estimateMinutes <= 0 && $loggedMinutes <= 0) {
            return '';
        }

        $maxMinutes = max($estimateMinutes, $loggedMinutes);
        $loggedPercent = $maxMinutes > 0 ? (int) round(($loggedMinutes / $maxMinutes) * 100) : 0;
        $isOverBudget = $estimateMinutes > 0 && $loggedMinutes > $estimateMinutes;
        $color = $isOverBudget ? '#e53935' : '#4caf50';

        $estimateLabel = self::formatFromMinutes($estimateMinutes) ?: '0m';
        $loggedLabel = self::formatFromMinutes($loggedMinutes) ?: '0m';

        return '<div style="width:100%;background:#eee;border-radius:3px;height:18px;position:relative;overflow:hidden;">'
            . '<div style="width:' . $loggedPercent . '%;background:' . $color . ';height:100%;border-radius:3px;"></div>'
            . '</div>'
            . '<div style="font-size:0.8em;margin-top:2px;color:#666;">'
            . htmlspecialchars($loggedLabel, ENT_QUOTES, 'UTF-8')
            . ' / '
            . htmlspecialchars($estimateLabel, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }
}

