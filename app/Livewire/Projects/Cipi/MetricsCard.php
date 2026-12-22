<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use App\Infrastructure\Cipi\Series;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;

/** The app over time: its CPU and memory, the requests, those that failed and how long they took. */
#[Lazy]
class MetricsCard extends Card
{
    public const RANGES = ['1h', '24h', '7d', '30d'];

    public string $range = '24h';

    public function show(string $range): void
    {
        $this->range = in_array($range, self::RANGES, true) ? $range : '24h';
    }

    /** @return array<string, array{label: string, unit: string}> metric of cipi/api => how it reads */
    public static function metrics(): array
    {
        return [
            'req' => ['label' => __('Requests a minute'), 'unit' => ''],
            'http_ms' => ['label' => __('Time to answer'), 'unit' => ' ms'],
            'http_5xx' => ['label' => __('5xx a minute'), 'unit' => ''],
            'cpu' => ['label' => __('CPU'), 'unit' => '%'],
            'mem_mb' => ['label' => __('Memory'), 'unit' => ' MB'],
        ];
    }

    public function render(): View
    {
        $range = in_array($this->range, self::RANGES, true) ? $this->range : '24h';
        $read = $this->load(Feature::Metrics, ['metrics' => implode(',', array_keys(self::metrics())), 'range' => $range], seconds: 60);
        $charts = [];

        foreach (self::metrics() as $name => $metric) {
            $charts[$name] = [...$metric, 'series' => Series::from(data_get($read, 'data.series.'.$name))];
        }

        return view('livewire.projects.cipi.metrics-card', [
            'read' => $read,
            'charts' => $charts,
            'empty' => collect($charts)->every(fn (array $chart) => $chart['series']->isEmpty()),
        ]);
    }
}
