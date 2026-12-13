<?php

namespace App\Inference;

/**
 * What this server has to run a model with, as the root helper found it: the
 * processor, the memory, the GPUs with their own memory, and the free space
 * where the models are kept.
 */
final readonly class Hardware
{
    /**
     * @param  list<array{name: string, vram_mb: int}>  $gpus
     */
    public function __construct(
        public ?string $cpu = null,
        public int $threads = 0,
        public int $ramMb = 0,
        public array $gpus = [],
        public ?int $diskFreeMb = null,
    ) {}

    /** @param  array<string, mixed>|null  $data */
    public static function from(?array $data): self
    {
        $data ??= [];
        $gpus = [];

        foreach ((array) ($data['gpus'] ?? []) as $gpu) {
            if (is_array($gpu) && is_numeric($gpu['vram_mb'] ?? null) && (int) $gpu['vram_mb'] > 0) {
                $gpus[] = ['name' => trim((string) ($gpu['name'] ?? 'GPU')) ?: 'GPU', 'vram_mb' => (int) $gpu['vram_mb']];
            }
        }

        return new self(
            cpu: is_string($data['cpu'] ?? null) && trim($data['cpu']) !== '' ? trim($data['cpu']) : null,
            threads: max(0, (int) ($data['threads'] ?? 0)),
            ramMb: max(0, (int) ($data['ram_mb'] ?? 0)),
            gpus: $gpus,
            diskFreeMb: is_numeric($data['disk_free_mb'] ?? null) ? (int) $data['disk_free_mb'] : null,
        );
    }

    public function known(): bool
    {
        return $this->ramMb > 0;
    }

    public function ramGb(): float
    {
        return round($this->ramMb / 1024, 1);
    }

    /** The memory of every GPU together: the runtime spreads a model over them. */
    public function vramGb(): float
    {
        return round(array_sum(array_column($this->gpus, 'vram_mb')) / 1024, 1);
    }

    public function hasGpu(): bool
    {
        return $this->gpus !== [];
    }

    /** "8 threads · 31 GB RAM · NVIDIA RTX 4090 (24 GB)", or without the last when there is no GPU. */
    public function summary(): string
    {
        if (! $this->known()) {
            return __('not known');
        }

        $parts = [
            trans_choice(':count thread|:count threads', $this->threads, ['count' => $this->threads]),
            __(':gb GB RAM', ['gb' => (int) round($this->ramMb / 1024)]),
        ];

        foreach ($this->gpus as $gpu) {
            $parts[] = $gpu['name'].' ('.__(':gb GB', ['gb' => (int) round($gpu['vram_mb'] / 1024)]).')';
        }

        if (! $this->hasGpu()) {
            $parts[] = __('no GPU');
        }

        return implode(' · ', $parts);
    }
}
