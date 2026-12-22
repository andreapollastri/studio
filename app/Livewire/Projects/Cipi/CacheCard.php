<?php

namespace App\Livewire\Projects\Cipi;

use App\Infrastructure\Cipi\Feature;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Lazy;

/** The pages nginx keeps, and for a WordPress what it keeps of its database in memory. */
#[Lazy]
class CacheCard extends Card
{
    public string $ttl = '';

    public string $size = '';

    public string $storage = 'disk';

    public bool $clearOnDeploy = true;

    public string $exclude = '';

    public string $purge = '';

    public bool $editing = false;

    protected function allowed(): bool
    {
        return $this->can('cache') || $this->can('cache-clear');
    }

    public function edit(): void
    {
        $cache = $this->load(Feature::PageCache)['data'] ?? [];
        $this->ttl = (string) ($cache['ttl'] ?? '10m');
        $this->size = (string) ($cache['size'] ?? '256m');
        $this->storage = ($cache['storage'] ?? null) === 'memory' ? 'memory' : 'disk';
        $this->clearOnDeploy = (bool) ($cache['clear_on_deploy'] ?? true);
        $this->exclude = implode("\n", array_filter((array) ($cache['exclude'] ?? []), 'is_string'));
        $this->editing = true;
    }

    public function save(): void
    {
        abort_unless($this->can('cache'), 403);

        $this->validate([
            'ttl' => ['required', 'regex:/^\d+[smhd]$/'],
            'size' => ['required', 'regex:/^\d+[mg]$/i'],
            'storage' => [Rule::in(['disk', 'memory'])],
            'exclude' => ['nullable', 'string', 'max:10000'],
        ]);

        $saved = $this->change('cache', fn () => $this->app()->change(Feature::PageCache, 'PUT', '', [
            'enabled' => true, 'ttl' => $this->ttl, 'size' => $this->size, 'storage' => $this->storage,
            'clear_on_deploy' => $this->clearOnDeploy, 'exclude' => self::paths($this->exclude),
        ]), __('Page cache on.'), ['ttl' => $this->ttl, 'size' => $this->size, 'storage' => $this->storage]);
        $this->editing = $saved === null;
    }

    public function off(): void
    {
        $this->change('cache', fn () => $this->app()->change(Feature::PageCache, 'PUT', '', ['enabled' => false]), __('Page cache off.'), ['enabled' => false]);
        $this->editing = false;
    }

    public function clear(): void
    {
        $this->change('cache-clear', fn () => $this->app()->change(Feature::PageCache, 'POST', '/clear'), __('Emptied: the next visits make the pages again.'));
    }

    /** Only some pages: the rest stays fast. */
    public function purgePaths(): void
    {
        abort_unless($this->can('cache-clear'), 403);

        $this->resetErrorBag('purge');
        $paths = self::paths($this->purge);

        if ($paths === []) {
            $this->addError('purge', __('Write at least one path, such as /blog.'));

            return;
        }

        $answer = $this->change('cache-clear', fn () => $this->app()->change(Feature::PageCache, 'POST', '/purge', ['paths' => array_slice($paths, 0, 500)]), '', ['paths' => count($paths)]);

        if ($answer !== null) {
            $this->reset('purge');
            Flux::toast(variant: 'success', text: trans_choice(':count page deleted: the next visit makes it again.|:count pages deleted: the next visits make them again.', (int) data_get($answer, 'data.purged', 0)));
        }
    }

    public function objectCache(bool $on): void
    {
        $this->change('cache', fn () => $this->app()->change(Feature::ObjectCache, 'PUT', '', ['enabled' => $on]), $on ? __('Object cache on.') : __('Object cache off.'), ['object' => $on]);
    }

    public function flushObjects(): void
    {
        $this->change('cache-clear', fn () => $this->app()->change(Feature::ObjectCache, 'POST', '/flush'), __('Object cache emptied.'), ['object' => true]);
    }

    /** @return list<string> one path per line, each from the root of the site */
    private static function paths(string $text): array
    {
        return array_values(array_unique(array_map(fn (string $path) => str_starts_with($path, '/') ? $path : '/'.$path, array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])))));
    }

    public function render(): View
    {
        return view('livewire.projects.cipi.cache-card', [
            'page' => $this->load(Feature::PageCache),
            'object' => $this->load(Feature::ObjectCache),
        ]);
    }
}
