<?php

namespace App\Inference;

/**
 * The models Studio suggests for the local agent (config/inference.php), read
 * against the hardware of a server: which run wholly on its GPU, which run on
 * its processor alone and how, which do not fit, and the one to start with.
 */
final class ModelCatalog
{
    /** Wholly on the GPU: the fast way. */
    public const GPU = 'gpu';

    /** On the processor alone, at a pace one can work with. */
    public const CPU = 'cpu';

    /** Partly on the GPU, the rest on the processor: it works, slower. */
    public const SPLIT = 'split';

    /** Enough memory, but a turn takes minutes. */
    public const SLOW = 'slow';

    /** It does not fit, or is not worth the wait. */
    public const NO = 'no';

    /** What the hardware is not known for (a local installation, a helper that did not answer). */
    public const UNKNOWN = 'unknown';

    /**
     * @return list<array{id: string, rank: int, name: string, by: string, license: string|null, tier: string, download_gb: float, context: int, ram_gb: int, vram_gb: int, cpu: string, for: string}>
     */
    public static function all(): array
    {
        $models = [];

        foreach ((array) config('inference.catalog', []) as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null)) {
                continue;
            }

            $models[] = [
                'id' => $model['id'],
                'rank' => (int) ($model['rank'] ?? 0),
                'name' => (string) ($model['name'] ?? $model['id']),
                'by' => (string) ($model['by'] ?? ''),
                'license' => is_string($model['license'] ?? null) ? $model['license'] : null,
                'tier' => (string) ($model['tier'] ?? ''),
                'download_gb' => (float) ($model['download_gb'] ?? 0),
                'context' => (int) ($model['context'] ?? 0),
                'ram_gb' => (int) ($model['ram_gb'] ?? 0),
                'vram_gb' => (int) ($model['vram_gb'] ?? 0),
                'cpu' => (string) ($model['cpu'] ?? 'no'),
                'for' => (string) ($model['for'] ?? ''),
            ];
        }

        return $models;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id): ?array
    {
        foreach (self::all() as $model) {
            if ($model['id'] === $id) {
                return $model;
            }
        }

        return null;
    }

    /**
     * The small models the editor completes code with.
     *
     * @return list<array{id: string, name: string, by: string, license: string|null, download_gb: float, ram_gb: int, for: string}>
     */
    public static function completions(): array
    {
        $models = [];

        foreach ((array) config('inference.completion', []) as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null)) {
                continue;
            }

            $models[] = [
                'id' => $model['id'],
                'name' => (string) ($model['name'] ?? $model['id']),
                'by' => (string) ($model['by'] ?? ''),
                'license' => is_string($model['license'] ?? null) ? $model['license'] : null,
                'download_gb' => (float) ($model['download_gb'] ?? 0),
                'ram_gb' => (int) ($model['ram_gb'] ?? 0),
                'for' => (string) ($model['for'] ?? ''),
            ];
        }

        return $models;
    }

    /** @return array<string, mixed>|null */
    public static function completion(string $id): ?array
    {
        foreach (self::completions() as $model) {
            if ($model['id'] === $id) {
                return $model;
            }
        }

        return null;
    }

    /**
     * How a model of the catalog runs on this hardware. A "32 GB" server reports a little
     * less than 32, and a "24 GB" card a few megabytes under: a tenth of slack on memory.
     *
     * @param  array<string, mixed>  $model
     * @return self::GPU|self::CPU|self::SPLIT|self::SLOW|self::NO|self::UNKNOWN
     */
    public static function fit(array $model, Hardware $hardware): string
    {
        if (! $hardware->known()) {
            return self::UNKNOWN;
        }

        $ram = $hardware->ramMb / 1024;
        $vram = array_sum(array_column($hardware->gpus, 'vram_mb')) / 1024;
        $needsRam = (float) $model['ram_gb'] * 0.9;
        $needsVram = (float) $model['vram_gb'] * 0.9;

        if ($vram >= $needsVram) {
            return self::GPU;
        }

        if ($ram >= $needsRam) {
            return match (true) {
                $vram >= 6 => self::SPLIT,
                $model['cpu'] === 'good' => self::CPU,
                $model['cpu'] === 'slow' => self::SLOW,
                default => self::NO,
            };
        }

        // the GPU and the memory together hold it, even if neither does alone
        return $vram >= 6 && $ram + $vram >= $needsRam ? self::SPLIT : self::NO;
    }

    /** What the page says next to a model, for each way it can run. */
    public static function fitLabel(string $fit): string
    {
        return match ($fit) {
            self::GPU => __('Runs on the GPU'),
            self::CPU => __('Runs on the CPU, slowly'),
            self::SPLIT => __('GPU and CPU together: slower'),
            self::SLOW => __('Fits, but slow without a GPU'),
            self::NO => __('Not for this server'),
            default => __('Hardware not known'),
        };
    }

    /**
     * The model to start with on this hardware: the most capable that runs on the GPU, else
     * the most capable that runs well on the processor, else one the two share. Null on a
     * server too small for any of them (or whose hardware is not known).
     *
     * @return array<string, mixed>|null
     */
    public static function recommended(Hardware $hardware): ?array
    {
        foreach ([self::GPU, self::CPU, self::SPLIT] as $wanted) {
            $best = null;

            // the catalogue goes from the smallest to the largest: the last that fits is the most capable
            foreach (self::all() as $model) {
                if (self::fit($model, $hardware) === $wanted && ($best === null || self::rank($model) >= self::rank($best))) {
                    $best = $model;
                }
            }

            if ($best !== null) {
                return $best;
            }
        }

        return null;
    }

    /**
     * The model the editor completes code with on this hardware, installed along with the
     * first one: the small one wherever it has room next to a conversation's model. A server
     * with less memory than that keeps it for the conversations (an administrator can still
     * add it by hand).
     *
     * @return array{id: string, name: string, by: string, license: string|null, download_gb: float, ram_gb: int, for: string}|null
     */
    public static function recommendedCompletion(Hardware $hardware): ?array
    {
        if (! $hardware->known() || (! $hardware->hasGpu() && $hardware->ramMb / 1024 < 16 * 0.9)) {
            return null;
        }

        return self::completions()[0] ?? null;
    }

    /**
     * The catalogue's own order of preference inside a tier, where the list order alone
     * would pick the last one: the general model of a size before its alternatives.
     *
     * @param  array<string, mixed>  $model
     */
    private static function rank(array $model): int
    {
        $tiers = array_keys((array) config('inference.tiers', []));
        $tier = array_search($model['tier'], $tiers, true);

        return ($tier === false ? 0 : $tier * 100) + (int) ($model['rank'] ?? 0);
    }

    /** "64k", "128k", "1M", for a context in tokens. */
    public static function contextLabel(int $tokens): string
    {
        return $tokens >= 1_000_000 ? round($tokens / 1_048_576).'M' : round($tokens / 1024).'k';
    }
}
