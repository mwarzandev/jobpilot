<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Works out total years of experience from the work history in code, instead of
 * trusting the number the AI made up (it often says 1.5 when the dates say 2.8).
 *
 * - Understands "Jan 2022 - Present", "2021 – 2023", "03/2020 to 06/2021",
 *   "June 2019 - Aug 2020", "2022-05 - now" and the AI's own start/end fields.
 * - Overlapping jobs are merged, so two jobs at the same time are not counted twice.
 * - Returns null when no period could be read, so the caller can fall back.
 */
class ExperienceCalculator
{
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    private const PRESENT = ['present', 'current', 'currently', 'now', 'today', 'ongoing', 'till date', 'to date', 'date'];

    public function __construct(private ?CarbonImmutable $today = null)
    {
        $this->today ??= CarbonImmutable::now();
    }

    /**
     * @param  array<int, array{period?: ?string, start?: ?string, end?: ?string}>  $experience
     */
    public function totalYears(array $experience): ?float
    {
        $ranges = [];

        foreach ($experience as $item) {
            $range = $this->range($item);
            if ($range) {
                $ranges[] = $range;
            }
        }

        if (! $ranges) {
            return null;
        }

        return round($this->mergedMonths($ranges) / 12, 1);
    }

    /**
     * Month index range [start, end] (inclusive, as year*12+month) for one job, or null.
     *
     * @return array{0:int,1:int}|null
     */
    public function range(array $item): ?array
    {
        $start = $this->parseDate($item['start'] ?? null);
        $end = $this->parseDate($item['end'] ?? null, isEnd: true);

        if ($start === null && ! empty($item['period'])) {
            [$startText, $endText] = $this->splitPeriod($item['period']);
            $start = $this->parseDate($startText);
            $end = $endText === null ? $start : $this->parseDate($endText, isEnd: true);
        }

        if ($start === null) {
            return null;
        }

        $end ??= $this->monthIndex($this->today->year, $this->today->month);
        $end = min($end, $this->monthIndex($this->today->year, $this->today->month));

        return $end >= $start ? [$start, $end] : null;
    }

    /** "Jan 2022 - Present" -> ["Jan 2022", "Present"] */
    private function splitPeriod(string $period): array
    {
        $period = trim(preg_replace('/\s+/u', ' ', $period));

        // Split on " - ", "–", "—", " to ", " until ". A plain "-" only when surrounded by
        // spaces, so "2022-05" (ISO month) is not split by mistake.
        $parts = preg_split('/\s*(?:–|—|\s-\s|\bto\b|\buntil\b|\btill\b)\s*/iu', $period, 2);

        if (count($parts) < 2) {
            // "2021-2023" (two bare years joined by a dash)
            if (preg_match('/^(\d{4})\s*-\s*(\d{4})$/', $period, $m)) {
                return [$m[1], $m[2]];
            }

            return [$period, null];
        }

        return [trim($parts[0]), trim($parts[1])];
    }

    /** Returns year*12 + month, or null when the text is not a date. */
    private function parseDate(?string $text, bool $isEnd = false): ?int
    {
        if ($text === null) {
            return null;
        }

        $text = strtolower(trim($text, " \t\n\r\0\x0B.,()"));

        if ($text === '') {
            return null;
        }

        foreach (self::PRESENT as $word) {
            if ($text === $word || str_contains($text, $word)) {
                return $this->monthIndex($this->today->year, $this->today->month);
            }
        }

        // "2022-05" or "2022/05"
        if (preg_match('/\b(\d{4})[-\/](\d{1,2})\b/', $text, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $this->monthIndex((int) $m[1], (int) $m[2]);
        }

        // "05/2022" or "5-2022"
        if (preg_match('/\b(\d{1,2})[-\/](\d{4})\b/', $text, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return $this->monthIndex((int) $m[2], (int) $m[1]);
        }

        // "Jan 2022", "January 2022", "Sept. 2021", "jan'22"
        if (preg_match('/\b([a-z]{3})[a-z]*\.?\s*[\'’]?\s*(\d{4}|\d{2})\b/', $text, $m) && isset(self::MONTHS[$m[1]])) {
            return $this->monthIndex($this->fullYear($m[2]), self::MONTHS[$m[1]]);
        }

        // Bare year: a start year means January, an end year means December.
        if (preg_match('/\b(19|20)(\d{2})\b/', $text, $m)) {
            return $this->monthIndex((int) ($m[1].$m[2]), $isEnd ? 12 : 1);
        }

        return null;
    }

    private function fullYear(string $year): int
    {
        return strlen($year) === 2 ? 2000 + (int) $year : (int) $year;
    }

    private function monthIndex(int $year, int $month): int
    {
        return $year * 12 + ($month - 1);
    }

    /** Total months covered by the ranges, counting overlapping months once. */
    private function mergedMonths(array $ranges): int
    {
        usort($ranges, fn ($a, $b) => $a[0] <=> $b[0]);

        $total = 0;
        [$curStart, $curEnd] = $ranges[0];

        foreach (array_slice($ranges, 1) as [$start, $end]) {
            if ($start <= $curEnd + 1) {
                $curEnd = max($curEnd, $end);
            } else {
                $total += $curEnd - $curStart + 1;
                [$curStart, $curEnd] = [$start, $end];
            }
        }

        return $total + ($curEnd - $curStart + 1);
    }
}
