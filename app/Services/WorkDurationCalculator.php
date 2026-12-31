<?php

namespace App\Services;

use App\Models\OperatorWorkInterval;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Throwable;

class WorkDurationCalculator
{
    /**
     * Resolve application timezone (defaults to Asia/Jakarta via config/app.php).
     */
    public function resolveTimezone(?string $timezone = null): string
    {
        $tz = $timezone ?? (string) config('app.timezone', 'Asia/Jakarta');

        return trim($tz) !== '' ? $tz : 'Asia/Jakarta';
    }

    /**
     * Build absolute start_at/end_at timestamps from a production date and HH:MM(:SS) strings.
     * Supports cross-midnight shifts where end_time < start_time.
     *
     * @return array{start_at: CarbonImmutable, end_at: CarbonImmutable, work_seconds: int}
     */
    public function buildAbsoluteRange(
        string $productionDate,
        string $timeStart,
        string $timeEnd,
        ?string $timezone = null
    ): array {
        $tz = $this->resolveTimezone($timezone);
        $cleanDate = trim($productionDate);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate)) {
            throw new InvalidArgumentException("Format tanggal produksi tidak valid: {$productionDate}");
        }

        $normStart = $this->normalizeTimeString($timeStart);
        $normEnd = $this->normalizeTimeString($timeEnd);

        $startAt = $this->parseDateTime("{$cleanDate} {$normStart}", $tz);
        $endAt = $this->parseDateTime("{$cleanDate} {$normEnd}", $tz);

        if ($endAt->lt($startAt)) {
            $endAt = $endAt->addDay();
        }

        $seconds = $this->calculateIntervalSeconds($startAt, $endAt, $tz);

        return [
            'start_at' => $startAt,
            'end_at' => $endAt,
            'work_seconds' => $seconds,
        ];
    }

    /**
     * Calculate duration in seconds between two absolute datetimes.
     */
    public function calculateIntervalSeconds(
        CarbonInterface|string $startAt,
        CarbonInterface|string $endAt,
        ?string $timezone = null
    ): int {
        $tz = $this->resolveTimezone($timezone);
        $start = $this->toCarbonImmutable($startAt, $tz);
        $end = $this->toCarbonImmutable($endAt, $tz);

        $seconds = (int) ($end->getTimestamp() - $start->getTimestamp());
        if ($seconds <= 0) {
            throw new InvalidArgumentException('Durasi interval kerja harus lebih dari 0 detik.');
        }

        return $seconds;
    }

    /**
     * Sort and merge overlapping or touching absolute intervals.
     *
     * @param  iterable<int, OperatorWorkInterval|array{start_at: CarbonInterface|string, end_at: CarbonInterface|string}>  $intervals
     * @return array<int, array{start_at: CarbonImmutable, end_at: CarbonImmutable, work_seconds: int}>
     */
    public function mergeIntervals(iterable $intervals, ?string $timezone = null): array
    {
        $tz = $this->resolveTimezone($timezone);
        $normalized = [];

        foreach ($intervals as $item) {
            if ($item instanceof OperatorWorkInterval) {
                $rawStart = $item->start_at;
                $rawEnd = $item->end_at;
            } elseif (is_array($item) && array_key_exists('start_at', $item) && array_key_exists('end_at', $item)) {
                $rawStart = $item['start_at'];
                $rawEnd = $item['end_at'];
            } else {
                throw new InvalidArgumentException('Item interval harus berupa OperatorWorkInterval atau array dengan key start_at dan end_at.');
            }

            if ($rawStart === null || $rawEnd === null) {
                throw new InvalidArgumentException('start_at dan end_at interval tidak boleh kosong.');
            }

            $start = $this->toCarbonImmutable($rawStart, $tz);
            $end = $this->toCarbonImmutable($rawEnd, $tz);

            if ($end->lte($start)) {
                throw new InvalidArgumentException('Durasi interval kerja harus lebih dari 0 detik.');
            }

            $normalized[] = [
                'start_at' => $start,
                'end_at' => $end,
            ];
        }

        if (empty($normalized)) {
            return [];
        }

        usort(
            $normalized,
            fn (array $a, array $b): int => $a['start_at']->getTimestamp() <=> $b['start_at']->getTimestamp()
        );

        $merged = [$normalized[0]];
        $count = count($normalized);

        for ($i = 1; $i < $count; $i++) {
            $lastIdx = count($merged) - 1;
            $current = $normalized[$i];

            // Touching (<=) and overlapping (<) intervals are merged
            if ($current['start_at']->getTimestamp() <= $merged[$lastIdx]['end_at']->getTimestamp()) {
                if ($current['end_at']->getTimestamp() > $merged[$lastIdx]['end_at']->getTimestamp()) {
                    $merged[$lastIdx]['end_at'] = $current['end_at'];
                }
            } else {
                $merged[] = $current;
            }
        }

        return array_map(function (array $range): array {
            $seconds = (int) ($range['end_at']->getTimestamp() - $range['start_at']->getTimestamp());

            return [
                'start_at' => $range['start_at'],
                'end_at' => $range['end_at'],
                'work_seconds' => $seconds,
            ];
        }, $merged);
    }

    /**
     * Calculate total merged active work seconds across intervals.
     *
     * @param  iterable<int, OperatorWorkInterval|array{start_at: CarbonInterface|string, end_at: CarbonInterface|string}>  $intervals
     */
    public function calculateMergedWorkSeconds(iterable $intervals, ?string $timezone = null): int
    {
        $merged = $this->mergeIntervals($intervals, $timezone);

        $total = 0;
        foreach ($merged as $range) {
            $total += $range['work_seconds'];
        }

        return $total;
    }

    /**
     * Convert work_seconds to decimal work hours rounded to 2 decimal places.
     */
    public function secondsToHours(int $workSeconds): float
    {
        return round(max(0, $workSeconds) / 3600, 2);
    }

    /**
     * Check whether two absolute intervals strictly overlap (touching endpoints do not overlap).
     */
    public function hasOverlap(
        CarbonInterface|string $startA,
        CarbonInterface|string $endA,
        CarbonInterface|string $startB,
        CarbonInterface|string $endB,
        ?string $timezone = null
    ): bool {
        $tz = $this->resolveTimezone($timezone);

        $aStart = $this->toCarbonImmutable($startA, $tz)->getTimestamp();
        $aEnd = $this->toCarbonImmutable($endA, $tz)->getTimestamp();
        $bStart = $this->toCarbonImmutable($startB, $tz)->getTimestamp();
        $bEnd = $this->toCarbonImmutable($endB, $tz)->getTimestamp();

        if ($aEnd <= $aStart || $bEnd <= $bStart) {
            throw new InvalidArgumentException('Durasi interval kerja harus lebih dari 0 detik.');
        }

        return $aStart < $bEnd && $bStart < $aEnd;
    }

    protected function normalizeTimeString(string $time): string
    {
        $trimmed = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            $s = isset($m[3]) ? (int) $m[3] : 0;

            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $i, $s);
            }
        }

        throw new InvalidArgumentException("Format waktu tidak valid: {$time}");
    }

    protected function toCarbonImmutable(CarbonInterface|string $value, string $timezone): CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->setTimezone($timezone);
        }

        return $this->parseDateTime((string) $value, $timezone);
    }

    protected function parseDateTime(string $value, string $timezone): CarbonImmutable
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Waktu interval tidak boleh kosong.');
        }

        try {
            return CarbonImmutable::parse($trimmed, $timezone)->setTimezone($timezone);
        } catch (Throwable $e) {
            throw new InvalidArgumentException("Format datetime tidak valid: {$value}", 0, $e);
        }
    }
}
