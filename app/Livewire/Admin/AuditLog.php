<?php

namespace App\Livewire\Admin;

use App\Audit\AuditQuery;
use App\Models\AuditLog as AuditEntry;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Who signed in, who tried and failed, and who changed what. GDPR: entries older than the
 * retention are deleted every night, addresses can be shortened, and an account that is
 * deleted leaves a pseudonym behind.
 */
#[Layout('layouts::app')]
#[Title('Audit log · Administration')]
class AuditLog extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $event = '';

    #[Url(except: '')]
    public string $log = '';

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $ip = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** The entry opened in the side panel. */
    public ?int $open = null;

    public bool $showEntry = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['open', 'showEntry'], true)) {
            $this->resetPage();
        }
    }

    public function show(int $id): void
    {
        $this->open = $id;
        $this->showEntry = true;
    }

    public function clear(): void
    {
        $this->reset(['search', 'event', 'log', 'person', 'ip', 'from', 'to']);
        $this->resetPage();
    }

    public function filterBy(string $field, string $value): void
    {
        if (in_array($field, ['event', 'person', 'ip'], true)) {
            $this->{$field} = $value;
            $this->resetPage();
        }
    }

    /**
     * @return array{search: string, event: ?string, log: ?string, person: ?string, ip: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $date = fn (string $value): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
        $text = fn (string $value, int $max): ?string => trim($value) === '' ? null : mb_substr(trim($value), 0, $max);

        return [
            'search' => (string) $text($this->search, 120),
            'event' => $text($this->event, 80),
            'log' => in_array($this->log, [AuditEntry::ACCESS, AuditEntry::ACTIONS], true) ? $this->log : null,
            'person' => $text($this->person, 64),
            'ip' => $text($this->ip, 45),
            'from' => $date($this->from),
            'to' => $date($this->to),
        ];
    }

    public function render(): View
    {
        $filters = $this->filters();

        return view('livewire.admin.audit-log', [
            'entries' => AuditQuery::query($filters)->paginate(30),
            'opened' => $this->open === null ? null : AuditEntry::query()->find($this->open),
            'people' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'events' => AuditQuery::events(),
            'retentionDays' => (int) config('audit.retention_days'),
            'maskedAddresses' => (bool) config('audit.mask_ip'),
            'exportUrl' => route('admin.audit.export', array_filter($filters)),
            'filtered' => array_filter($filters) !== [],
        ]);
    }
}
