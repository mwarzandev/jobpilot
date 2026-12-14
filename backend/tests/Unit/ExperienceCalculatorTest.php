<?php

namespace Tests\Unit;

use App\Services\ExperienceCalculator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExperienceCalculatorTest extends TestCase
{
    private function calc(): ExperienceCalculator
    {
        return new ExperienceCalculator(CarbonImmutable::create(2026, 12, 14));
    }

    public static function periods(): array
    {
        return [
            'month names' => ['Jan 2023 - Dec 2024', 2.0],
            'full month names + en dash' => ['January 2023 – June 2023', 0.5],
            'present' => ['Jan 2026 - Present', 1.0],
            'currently' => ['Jun 2026 – Currently', 0.6],
            'numeric months' => ['03/2020 - 02/2021', 1.0],
            'iso months' => ['2022-05 - 2023-04', 1.0],
            'bare years' => ['2021-2023', 3.0],
            'bare years spaced' => ['2021 - 2022', 2.0],
            'to' => ['Sept 2019 to Aug 2020', 1.0],
            'till date' => ['Dec 2025 till date', 1.1],
            'short year' => ["Jan '24 - Dec '24", 1.0],
            'single month' => ['Mar 2024', 0.1],
        ];
    }

    #[DataProvider('periods')]
    public function test_it_reads_common_period_formats(string $period, float $years): void
    {
        $this->assertSame($years, $this->calc()->totalYears([['period' => $period]]));
    }

    public function test_overlapping_jobs_are_counted_once(): void
    {
        $years = $this->calc()->totalYears([
            ['period' => 'Jan 2022 - Dec 2023'],
            ['period' => 'Jun 2023 - Jun 2024'], // overlaps 7 months
            ['period' => 'Jan 2020 - Dec 2020'], // separate
        ]);

        $this->assertSame(3.5, $years); // 30 months + 12 months = 42 months
    }

    public function test_structured_start_end_fields_win(): void
    {
        $this->assertSame(1.5, $this->calc()->totalYears([
            ['period' => 'garbage', 'start' => '2025-07', 'end' => 'present'],
        ]));
    }

    public function test_future_end_dates_are_capped_at_today(): void
    {
        $this->assertSame(1.0, $this->calc()->totalYears([['period' => 'Jan 2026 - Dec 2030']]));
    }

    public function test_unreadable_history_returns_null(): void
    {
        $this->assertNull($this->calc()->totalYears([]));
        $this->assertNull($this->calc()->totalYears([['period' => 'a while'], ['role' => 'Dev']]));
    }
}
