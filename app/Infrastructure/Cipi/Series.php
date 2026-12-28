<?php

namespace App\Infrastructure\Cipi;

/**
 * One figure of an app over time, ready to be drawn as a small line: the points the server
 * recorded ([time, average, highest]), thinned to what a card can show, on a 100 × 100 square
 * whose bottom is zero. A minute the server recorded nothing breaks the line instead of joining it.
 */
final class Series
{
    /** More points than a card has pixels to tell apart only make the page heavier. */
    private const POINTS = 96;

    /** @param  list<array{ts: int, value: float|null, peak: float|null}>  $points */
    private function __construct(private readonly array $points) {}

    public static function from(mixed $points): self
    {
        $read = [];

        foreach (is_array($points) ? $points : [] as $point) {
            if (is_array($point) && is_numeric($point[0] ?? null)) {
                $value = is_numeric($point[1] ?? null) ? (float) $point[1] : null;
                $read[] = ['ts' => (int) $point[0], 'value' => $value, 'peak' => is_numeric($point[2] ?? null) ? (float) $point[2] : $value];
            }
        }

        return new self(self::thinned($read));
    }

    /**
     * Neighbours put together: the average of their averages, the highest of their highest.
     *
     * @param  list<array{ts: int, value: float|null, peak: float|null}>  $points
     * @return list<array{ts: int, value: float|null, peak: float|null}>
     */
    private static function thinned(array $points): array
    {
        if (count($points) <= self::POINTS) {
            return $points;
        }

        $thinned = [];

        foreach (array_chunk($points, max(1, (int) ceil(count($points) / self::POINTS))) as $chunk) {
            $values = array_filter(array_column($chunk, 'value'), fn ($value) => $value !== null);
            $peaks = array_filter(array_column($chunk, 'peak'), fn ($peak) => $peak !== null);
            $thinned[] = [
                'ts' => $chunk[count($chunk) - 1]['ts'],
                'value' => $values === [] ? null : array_sum($values) / count($values),
                'peak' => $peaks === [] ? null : max($peaks),
            ];
        }

        return $thinned;
    }

    public function isEmpty(): bool
    {
        return $this->values() === [];
    }

    /** @return list<float> */
    private function values(): array
    {
        return array_values(array_filter(array_column($this->points, 'value'), fn ($value) => $value !== null));
    }

    /** What it is now: the last minute that was recorded. */
    public function last(): ?float
    {
        $values = $this->values();

        return $values === [] ? null : $values[count($values) - 1];
    }

    public function average(): ?float
    {
        $values = $this->values();

        return $values === [] ? null : array_sum($values) / count($values);
    }

    /** The highest single reading, which an average over minutes would hide. */
    public function peak(): ?float
    {
        $peaks = array_filter(array_column($this->points, 'peak'), fn ($peak) => $peak !== null);

        return $peaks === [] ? null : max($peaks);
    }

    /**
     * Where each recorded point stands on the square, for the line and for what the pointer reads.
     *
     * @return list<array{x: float, y: float, ts: int, value: float, gap: bool}> gap: nothing was recorded right before it
     */
    public function plot(): array
    {
        $values = $this->values();

        if ($values === []) {
            return [];
        }

        $top = max($values) ?: 1.0;
        $first = $this->points[0]['ts'];
        $span = max(1, $this->points[count($this->points) - 1]['ts'] - $first);
        $plot = [];
        $gap = true;

        foreach ($this->points as $point) {
            if ($point['value'] === null) {
                $gap = true;

                continue;
            }

            $plot[] = [
                'x' => round(($point['ts'] - $first) / $span * 100, 2),
                'y' => round(100 - max(0, $point['value']) / $top * 100, 2),
                'ts' => $point['ts'],
                'value' => $point['value'],
                'gap' => $gap,
            ];
            $gap = false;
        }

        return $plot;
    }

    /** The line, as the path of an SVG. */
    public function line(): string
    {
        return implode(' ', array_map(fn (array $point) => ($point['gap'] ? 'M' : 'L').$point['x'].' '.$point['y'], $this->plot()));
    }

    /** The wash under the line, down to zero: one shape for each unbroken stretch. */
    public function area(): string
    {
        $path = [];
        $before = null;

        foreach ($this->plot() as $point) {
            if ($point['gap']) {
                $path[] = ($before === null ? '' : 'L'.$before['x'].' 100 Z ').'M'.$point['x'].' 100';
            }

            $path[] = 'L'.$point['x'].' '.$point['y'];
            $before = $point;
        }

        return $before === null ? '' : implode(' ', $path).' L'.$before['x'].' 100 Z';
    }
}
