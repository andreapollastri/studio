<?php

namespace App\Livewire\Admin;

use App\Audit\Audit;
use App\Models\SsoIdentity;
use App\Models\SsoProvider;
use App\Sso\OidcClient;
use App\Sso\SsoException;
use App\Sso\SsoPresets;
use App\Sso\SsoRoles;
use App\Sso\SsoSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Single sign-on through OpenID Connect providers (Checkin, Entra ID, Google, Okta, Keycloak…):
 * who may come in, how a person becomes an account, and with which role — the claim of the
 * provider mapped onto administrator, PM, developer or client.
 */
#[Layout('layouts::app')]
#[Title('Single sign-on · Administration')]
class SingleSignOn extends Component
{
    /** The provider in the form: its id, or null for a new one. */
    #[Locked]
    public ?int $editing = null;

    /**
     * @var array{name: string, preset: string, issuer: string, client_id: string, client_secret: string, clear_secret: bool, scopes: string, email_claim: string, enabled: bool, trust_email: bool, create_users: bool, allowed_domains: string, default_role: string, role_claim: string, role_map: list<array{value: string, role: string}>, sync_roles: bool, requires_second_factor: bool, logout_at_provider: bool}
     */
    public array $form = [];

    public bool $ssoOnly = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->ssoOnly = SsoSettings::only();
        $this->form = $this->blank();
    }

    public function create(): void
    {
        $this->editing = null;
        $this->form = $this->blank();
        $this->resetValidation();

        Flux::modal('sso-provider-form')->show();
    }

    public function edit(int $id): void
    {
        $provider = SsoProvider::query()->findOrFail($id);

        $this->editing = $provider->id;
        $this->form = [
            'name' => $provider->name,
            'preset' => $provider->preset ?: 'custom',
            'issuer' => $provider->issuer,
            'client_id' => $provider->client_id,
            'client_secret' => '',
            'clear_secret' => false,
            'scopes' => $provider->scopes,
            'email_claim' => $provider->email_claim,
            'enabled' => $provider->enabled,
            'trust_email' => $provider->trust_email,
            'create_users' => $provider->create_users,
            'allowed_domains' => implode(', ', $provider->allowed_domains ?? []),
            'default_role' => (string) $provider->default_role,
            'role_claim' => (string) $provider->role_claim,
            'role_map' => array_values(array_map(fn (array $rule): array => ['value' => (string) ($rule['value'] ?? ''), 'role' => (string) ($rule['role'] ?? '')], $provider->role_map ?? [])),
            'sync_roles' => $provider->sync_roles,
            'requires_second_factor' => $provider->requires_second_factor,
            'logout_at_provider' => $provider->logout_at_provider,
        ];
        $this->resetValidation();

        Flux::modal('sso-provider-form')->show();
    }

    /**
     * A preset fills in what it knows: the address pattern, the scopes and the claim with the roles.
     */
    public function updatedFormPreset(string $preset): void
    {
        $found = collect(SsoPresets::all())->firstWhere('id', $preset);

        if ($found === null) {
            return;
        }

        $this->form['issuer'] = $found['issuer'];
        $this->form['scopes'] = $found['scopes'];
        $this->form['email_claim'] = $found['email_claim'];
        $this->form['role_claim'] = (string) $found['role_claim'];

        if ($this->editing === null && in_array($this->form['name'], ['', ...array_column(SsoPresets::all(), 'name')], true)) {
            $this->form['name'] = $found['name'];
        }
    }

    public function addRule(): void
    {
        $this->form['role_map'][] = ['value' => '', 'role' => SsoRoles::fallback()];
    }

    public function removeRule(int $index): void
    {
        unset($this->form['role_map'][$index]);
        $this->form['role_map'] = array_values($this->form['role_map']);
    }

    public function save(): void
    {
        $data = $this->validated();

        if ($this->editing === null) {
            $provider = new SsoProvider($data);
            $provider->slug = $this->uniqueSlug($data['name']);
            $provider->save();

            Flux::toast(variant: 'success', text: __('Provider added. Register its callback address at the provider, then try it.'));
        } else {
            $provider = SsoProvider::query()->findOrFail($this->editing);

            // An empty secret field keeps the one already saved.
            if (blank($data['client_secret']) && ! $this->form['clear_secret']) {
                unset($data['client_secret']);
            }

            $addressChanged = $provider->issuer !== $data['issuer'];
            $previous = OidcClient::for($provider);
            $provider->fill($data)->save();

            if ($addressChanged) {
                $previous->forget();
            }

            $this->leaveOnlyModeWithoutProviders();

            Flux::toast(variant: 'success', text: __('Provider saved.'));
        }

        Flux::modal('sso-provider-form')->close();
    }

    public function remove(int $id): void
    {
        $provider = SsoProvider::query()->findOrFail($id);

        OidcClient::for($provider)->forget();
        SsoIdentity::query()->where('provider', $provider->slug)->delete();
        $provider->delete();

        $this->leaveOnlyModeWithoutProviders();

        Flux::toast(text: __('Provider removed. People who signed in with it keep their accounts.'));
    }

    /**
     * Reads the provider's configuration and signing keys, without signing anybody in.
     */
    public function test(string $slug): void
    {
        $environment = SsoProvider::fromEnvironment();
        $provider = $environment?->slug === $slug ? $environment : SsoProvider::query()->where('slug', $slug)->firstOrFail();
        $client = OidcClient::for($provider);

        try {
            $client->forget();
            $discovery = $client->discovery(fresh: true);
        } catch (SsoException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __('The provider answers: sign-in at :host.', ['host' => parse_url($discovery->authorizationEndpoint, PHP_URL_HOST)]));
    }

    /**
     * "Single sign-on only": passwords stay for the administrators alone.
     */
    public function updatedSsoOnly(bool $enabled): void
    {
        if ($enabled && SsoProvider::usable()->isEmpty()) {
            $this->ssoOnly = false;
            Flux::toast(variant: 'warning', text: __('Add and enable a provider first.'));

            return;
        }

        SsoSettings::setOnly($enabled);
        Audit::action($enabled ? 'sso.only-enabled' : 'sso.only-disabled');

        Flux::toast(variant: 'success', text: $enabled
            ? __('Single sign-on only: the others sign in with their organisation account, administrators keep their password.')
            : __('Passwords work again for everyone.'));
    }

    public function render(): View
    {
        $environment = SsoProvider::fromEnvironment();
        $people = SsoIdentity::query()->toBase()->selectRaw('provider, COUNT(DISTINCT user_id) AS people')->groupBy('provider')->pluck('people', 'provider');

        return view('livewire.admin.single-sign-on', [
            'providers' => SsoProvider::query()->orderBy('name')->get()
                ->when($environment !== null, fn ($providers) => $providers->prepend($environment)),
            'people' => $people,
            'presets' => SsoPresets::all(),
            'roles' => SsoRoles::labels(),
            'callbackPattern' => str_replace('provider-name', '{name}', route('sso.callback', ['provider' => 'provider-name'])),
        ]);
    }

    /**
     * "Single sign-on only" makes no sense once the last provider is gone or switched off.
     */
    private function leaveOnlyModeWithoutProviders(): void
    {
        if (SsoSettings::only() && SsoProvider::usable()->isEmpty()) {
            SsoSettings::setOnly(false);
            $this->ssoOnly = false;
            Audit::action('sso.only-disabled', null, ['reason' => 'no-provider-left']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(): array
    {
        $roles = SsoRoles::all();

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:120'],
            'form.preset' => ['required', Rule::in(SsoPresets::ids())],
            'form.issuer' => ['required', 'string', 'max:255', 'url:http,https', 'not_regex:/[{}]/'],
            'form.client_id' => ['required', 'string', 'max:255'],
            'form.client_secret' => ['nullable', 'string', 'max:2000'],
            'form.scopes' => ['required', 'string', 'max:255', 'regex:/^[\w:.\/\- ]+$/'],
            'form.email_claim' => ['required', 'string', 'max:64', 'regex:/^[\w:.\/\-]+$/'],
            'form.enabled' => ['boolean'],
            'form.trust_email' => ['boolean'],
            'form.create_users' => ['boolean'],
            'form.allowed_domains' => ['nullable', 'string', 'max:1000'],
            'form.default_role' => ['nullable', 'string', Rule::in($roles)],
            'form.role_claim' => ['nullable', 'string', 'max:120', 'regex:/^[\w:.\/\-]+$/'],
            'form.role_map' => ['array', 'max:50'],
            'form.role_map.*.value' => ['required', 'string', 'max:255'],
            'form.role_map.*.role' => ['required', 'string', Rule::in($roles)],
            'form.sync_roles' => ['boolean'],
            'form.requires_second_factor' => ['boolean'],
            'form.logout_at_provider' => ['boolean'],
        ], [
            'form.issuer.not_regex' => __('Replace the parts in curly brackets with the values of your provider.'),
        ], [
            'form.name' => __('name'),
            'form.issuer' => __('issuer'),
            'form.client_id' => __('client ID'),
            'form.scopes' => __('scopes'),
            'form.email_claim' => __('email claim'),
            'form.role_claim' => __('role claim'),
            'form.role_map.*.value' => __('value'),
        ])['form'];

        $domains = array_values(array_unique(array_filter(array_map(
            fn (string $domain): string => Str::lower(ltrim(trim($domain), '@')),
            preg_split('/[\s,;]+/', (string) ($data['allowed_domains'] ?? '')) ?: [],
        ))));

        foreach ($domains as $domain) {
            if (! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                throw ValidationException::withMessages(['form.allowed_domains' => __(':domain is not a domain name.', ['domain' => $domain])]);
            }
        }

        $data['allowed_domains'] = $domains === [] ? null : $domains;
        $data['role_map'] = blank($data['role_map'] ?? null) ? null : array_values($data['role_map']);
        $data['default_role'] = blank($data['default_role'] ?? null) ? null : $data['default_role'];
        $data['role_claim'] = blank($data['role_claim'] ?? null) ? null : trim($data['role_claim']);
        $data['issuer'] = trim($data['issuer']);

        foreach (['enabled', 'trust_email', 'create_users', 'sync_roles', 'requires_second_factor', 'logout_at_provider'] as $flag) {
            $data[$flag] = (bool) ($data[$flag] ?? false);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function blank(): array
    {
        $checkin = SsoPresets::all()[0];

        return [
            'name' => $checkin['name'],
            'preset' => $checkin['id'],
            'issuer' => $checkin['issuer'],
            'client_id' => '',
            'client_secret' => '',
            'clear_secret' => false,
            'scopes' => $checkin['scopes'],
            'email_claim' => $checkin['email_claim'],
            'enabled' => true,
            'trust_email' => false,
            'create_users' => false,
            'allowed_domains' => '',
            'default_role' => '',
            'role_claim' => (string) $checkin['role_claim'],
            'role_map' => [],
            'sync_roles' => false,
            'requires_second_factor' => false,
            'logout_at_provider' => false,
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'provider', 48, '');
        $taken = array_merge(SsoProvider::query()->pluck('slug')->all(), array_filter([SsoProvider::fromEnvironment()?->slug]));

        $slug = $base;
        for ($suffix = 2; in_array($slug, $taken, true); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
