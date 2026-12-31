<?php

namespace Tests\Unit;

use App\Models\OperatorWorkInterval;
use App\Services\WorkDurationCalculator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

class WorkDurationCalculatorTest extends TestCase
{
    private WorkDurationCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new WorkDurationCalculator;
    }

    public function test_1_interval_07_to_10_equals_10800_seconds(): void
    {
        $range = $this->calculator->buildAbsoluteRange('2026-12-31', '07:00', '10:00');

        $this->assertSame(10800, $range['work_seconds']);
        $this->assertSame(3.0, $this->calculator->secondsToHours($range['work_seconds']));
        $this->assertSame('2026-12-31 07:00:00', $range['start_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 10:00:00', $range['end_at']->format('Y-m-d H:i:s'));
    }

    public function test_2_interval_14_to_15_equals_3600_seconds(): void
    {
        $range = $this->calculator->buildAbsoluteRange('2026-12-31', '14:00', '15:00');

        $this->assertSame(3600, $range['work_seconds']);
        $this->assertSame(1.0, $this->calculator->secondsToHours($range['work_seconds']));
    }

    public function test_3_total_of_two_disjoint_intervals_equals_14400_seconds(): void
    {
        $r1 = $this->calculator->buildAbsoluteRange('2026-12-31', '07:00', '10:00');
        $r2 = $this->calculator->buildAbsoluteRange('2026-12-31', '14:00', '15:00');

        $total = $this->calculator->calculateMergedWorkSeconds([$r1, $r2]);

        $this->assertSame(14400, $total);
        $this->assertSame(4.0, $this->calculator->secondsToHours($total));
    }

    public function test_4_overlapping_intervals_07_10_and_09_11_merge_to_14400_seconds(): void
    {
        $r1 = $this->calculator->buildAbsoluteRange('2026-12-31', '07:00', '10:00');
        $r2 = $this->calculator->buildAbsoluteRange('2026-12-31', '09:00', '11:00');

        $this->assertTrue($this->calculator->hasOverlap($r1['start_at'], $r1['end_at'], $r2['start_at'], $r2['end_at']));

        $merged = $this->calculator->mergeIntervals([$r1, $r2]);
        $this->assertCount(1, $merged);
        $this->assertSame(14400, $merged[0]['work_seconds']);
        $this->assertSame(14400, $this->calculator->calculateMergedWorkSeconds([$r1, $r2]));
    }

    public function test_5_touching_intervals_07_10_and_10_14_merge_to_25200_seconds_without_strict_overlap(): void
    {
        $r1 = $this->calculator->buildAbsoluteRange('2026-12-31', '07:00', '10:00');
        $r2 = $this->calculator->buildAbsoluteRange('2026-12-31', '10:00', '14:00');

        $this->assertFalse($this->calculator->hasOverlap($r1['start_at'], $r1['end_at'], $r2['start_at'], $r2['end_at']));

        $merged = $this->calculator->mergeIntervals([$r1, $r2]);
        $this->assertCount(1, $merged);
        $this->assertSame(25200, $merged[0]['work_seconds']);
        $this->assertSame(7.0, $this->calculator->secondsToHours($merged[0]['work_seconds']));
    }

    public function test_6_cross_midnight_interval_22_to_02_equals_14400_seconds(): void
    {
        $range = $this->calculator->buildAbsoluteRange('2026-12-31', '22:00', '02:00');

        $this->assertSame('2026-12-31 22:00:00', $range['start_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-01 02:00:00', $range['end_at']->format('Y-m-d H:i:s'));
        $this->assertSame(14400, $range['work_seconds']);

        // Overlap with next day 01:00-05:00 must be detected
        $nextDay = $this->calculator->buildAbsoluteRange('2027-01-01', '01:00', '05:00');
        $this->assertTrue($this->calculator->hasOverlap($range['start_at'], $range['end_at'], $nextDay['start_at'], $nextDay['end_at']));
    }

    public function test_7_invalid_or_zero_duration_intervals_throw_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->buildAbsoluteRange('2026-12-31', '08:00', '08:00');
    }

    public function test_7b_invalid_time_format_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->buildAbsoluteRange('2026-12-31', '25:99', '10:00');
    }

    public function test_7c_negative_absolute_duration_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculateIntervalSeconds('2026-12-31 10:00:00', '2026-12-31 09:00:00');
    }

    public function test_8_random_order_intervals_are_sorted_and_merged_accurately(): void
    {
        $i1 = new OperatorWorkInterval([
            'start_at' => '2026-12-31 14:00:00',
            'end_at' => '2026-12-31 15:00:00',
            'work_seconds' => 3600,
        ]);
        $i2 = new OperatorWorkInterval([
            'start_at' => '2026-12-31 09:00:00',
            'end_at' => '2026-12-31 11:00:00',
            'work_seconds' => 7200,
        ]);
        $i3 = new OperatorWorkInterval([
            'start_at' => '2026-12-31 07:00:00',
            'end_at' => '2026-12-31 10:00:00',
            'work_seconds' => 10800,
        ]);

        $merged = $this->calculator->mergeIntervals([$i1, $i2, $i3]);
        $this->assertCount(2, $merged);
        $this->assertSame('2026-12-31 07:00:00', $merged[0]['start_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 11:00:00', $merged[0]['end_at']->format('Y-m-d H:i:s'));
        $this->assertSame(14400, $merged[0]['work_seconds']);

        $this->assertSame('2026-12-31 14:00:00', $merged[1]['start_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 15:00:00', $merged[1]['end_at']->format('Y-m-d H:i:s'));
        $this->assertSame(3600, $merged[1]['work_seconds']);

        $this->assertSame(18000, $this->calculator->calculateMergedWorkSeconds([$i1, $i2, $i3]));
    }

    public function test_9_intervals_on_different_dates_remain_distinct(): void
    {
        $day1 = $this->calculator->buildAbsoluteRange('2026-12-30', '07:00', '10:00');
        $day2 = $this->calculator->buildAbsoluteRange('2026-12-31', '07:00', '10:00');

        $merged = $this->calculator->mergeIntervals([$day1, $day2]);
        $this->assertCount(2, $merged);
        $this->assertSame(21600, $this->calculator->calculateMergedWorkSeconds([$day1, $day2]));
    }

    public function test_10_timezone_behavior_matches_asia_jakarta_config(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', $this->calculator->resolveTimezone());

        // UTC input converted to Asia/Jakarta (+7)
        $utcStart = CarbonImmutable::parse('2026-12-31 00:00:00', 'UTC');
        $utcEnd = CarbonImmutable::parse('2026-12-31 03:00:00', 'UTC');
        $merged = $this->calculator->mergeIntervals([
            ['start_at' => $utcStart, 'end_at' => $utcEnd],
        ]);

        $this->assertSame('Asia/Jakarta', $merged[0]['start_at']->getTimezone()->getName());
        $this->assertSame('2026-12-31 07:00:00', $merged[0]['start_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 10:00:00', $merged[0]['end_at']->format('Y-m-d H:i:s'));
        $this->assertSame(10800, $merged[0]['work_seconds']);
    }
}
