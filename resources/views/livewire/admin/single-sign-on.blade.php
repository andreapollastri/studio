<div class="flex h-full w-full flex-1 flex-col gap-6 max-sm:gap-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Single sign-on') }}</flux:heading>
            <flux:text class="mt-1 max-w-3xl">{{ __('People sign in with the account of your organisation through any OpenID Connect provider: Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID, Zitadel. The provider says who they are and, with a role claim, which role they have in Studio.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Add provider') }}</flux:button>
    </div>

    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:switch wire:model.live="ssoOnly" :label="__('Single sign-on only')" :description="__('Everyone signs in through a provider; the password and the passkeys stay for the administrators, behind “Administrator? Sign in with a password” on the sign-in page, in case the provider is down.')" />
    </div>

    @if ($providers->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:icon.building-office-2 class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-2">{{ __('No provider yet') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Add one, register the callback address :pattern at the provider, then try it.', ['pattern' => $callbackPattern]) }}</flux:text>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="table-cards w-full text-sm">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-2 text-start">{{ __('Provider') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('Accounts and roles') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('Callback address') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($providers as $provider)
                        <tr wire:key="sso-{{ $provider->slug }}">
                            <td class="px-4 py-2" data-cell="main">
                                <div class="font-medium">{{ $provider->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $provider->issuer }}</div>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    <flux:badge size="sm" :color="$provider->enabled ? 'green' : 'zinc'">{{ $provider->enabled ? __('enabled') : __('disabled') }}</flux:badge>
                                    @if ($provider->isFromEnvironment())<flux:badge size="sm" color="sky">{{ __('from .env') }}</flux:badge>@endif
                                    @if ($provider->requires_second_factor)<flux:badge size="sm">{{ __('+ second factor of Studio') }}</flux:badge>@endif
                                    @if ($provider->logout_at_provider)<flux:badge size="sm">{{ __('signs out there too') }}</flux:badge>@endif
                                </div>
                            </td>
                            <td class="px-4 py-2 text-xs" data-cell="wide" data-label="{{ __('Accounts and roles') }}">
                                <div>{{ trans_choice(':count person signed in|:count people signed in', (int) ($people[$provider->slug] ?? 0)) }}</div>
                                <div class="text-zinc-500">
                                    {{ $provider->create_users ? __('Creates accounts as :role', ['role' => $roles[$provider->default_role ?: \App\Sso\SsoRoles::fallback()] ?? $provider->default_role]) : __('Only existing accounts') }}
                                    @if (filled($provider->allowed_domains)) · {{ implode(', ', array_map(fn ($domain) => '@'.$domain, $provider->allowed_domains)) }}@endif
                                </div>
                                @if (filled($provider->role_claim) && filled($provider->role_map))
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($provider->role_map as $rule)
                                            <flux:badge size="sm"><span class="font-mono">{{ $provider->role_claim }}={{ $rule['value'] }}</span>&nbsp;→ {{ $roles[$rule['role']] ?? $rule['role'] }}</flux:badge>
                                        @endforeach
                                        @if ($provider->sync_roles)<flux:badge size="sm" color="amber">{{ __('kept in sync') }}</flux:badge>@endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-2 font-mono text-xs break-all" data-cell="wide" data-label="{{ __('Callback address') }}">{{ $provider->callbackUrl() }}</td>
                            <td class="px-4 py-2 text-end whitespace-nowrap" data-cell="actions">
                                <flux:button size="xs" variant="ghost" icon="signal" wire:click="test('{{ $provider->slug }}')" :tooltip="__('Try the provider')" />
                                @unless ($provider->isFromEnvironment())
                                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit({{ $provider->id }})" :tooltip="__('Edit')" />
                                    <flux:button size="xs" variant="ghost" icon="trash" wire:click="remove({{ $provider->id }})"
                                        wire:confirm="{{ __('Remove :name? People who signed in with it keep their accounts.', ['name' => $provider->name]) }}" />
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="max-w-3xl rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
        <flux:heading>{{ __('Roles from the provider') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Name the claim that carries the groups or roles (roles with Checkin, groups with Entra ID, Okta, Keycloak, Authentik, Pocket ID; nested claims with dots, like realm_access.roles), then map each value onto a role of Studio. The first rule that matches wins; without a match a new account gets the default role. With “Keep roles in sync” every sign-in applies the mapping again, except to the last administrator. The roles on each project stay in Projects → Access.') }}</flux:text>
    </div>

    <flux:modal name="sso-provider-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editing ? __('Edit provider') : __('Add provider') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="form.preset" :label="__('Provider')">
                    @foreach ($presets as $preset)
                        <flux:select.option :value="$preset['id']">{{ $preset['name'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.name" :label="__('Name on the sign-in button')" />
            </div>

            <flux:input wire:model="form.issuer" :label="__('Issuer')" :description="__('The address of the provider: Studio reads /.well-known/openid-configuration from it.')" placeholder="https://checkin.example.com" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.client_id" :label="__('Client ID')" autocomplete="off" />
                <flux:input wire:model="form.client_secret" type="password" :label="__('Client secret')" autocomplete="new-password" :placeholder="$editing ? __('Unchanged') : __('Leave empty for a public client (PKCE)')" viewable />
            </div>
            @if ($editing)
                <flux:checkbox wire:model="form.clear_secret" :label="__('Remove the saved secret (public client)')" />
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.scopes" :label="__('Scopes')" />
                <flux:input wire:model="form.email_claim" :label="__('Email claim')" />
            </div>

            <flux:separator />

            <flux:heading>{{ __('Who comes in') }}</flux:heading>
            <div class="grid gap-3">
                <flux:checkbox wire:model="form.enabled" :label="__('Enabled')" />
                <flux:checkbox wire:model="form.create_users" :label="__('Create an account for whoever signs in for the first time')" />
                <flux:checkbox wire:model="form.trust_email" :label="__('Trust the email of the provider even when it is not marked verified')" />
            </div>
            <flux:input wire:model="form.allowed_domains" :label="__('Allowed email domains')" :description="__('Comma separated, like agency.com, client.com. Empty: any domain.')" />

            <flux:separator />

            <flux:heading>{{ __('Role in Studio') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.default_role" :label="__('Default role of new accounts')">
                    <flux:select.option value="">{{ __('Developer (default)') }}</flux:select.option>
                    @foreach ($roles as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.role_claim" :label="__('Role claim')" placeholder="roles" />
            </div>

            <div class="space-y-2">
                @foreach ($form['role_map'] as $index => $rule)
                    <div class="flex items-end gap-2" wire:key="rule-{{ $index }}">
                        <div class="flex-1"><flux:input wire:model="form.role_map.{{ $index }}.value" :label="$loop->first ? __('When the claim contains') : null" placeholder="studio-admins" /></div>
                        <div class="w-48">
                            <flux:select wire:model="form.role_map.{{ $index }}.role" :label="$loop->first ? __('the role is') : null">
                                @foreach ($roles as $value => $label)
                                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button variant="ghost" icon="x-mark" wire:click="removeRule({{ $index }})" />
                    </div>
                @endforeach
                <flux:button size="sm" variant="ghost" icon="plus" wire:click="addRule">{{ __('Add a rule') }}</flux:button>
            </div>
            <flux:checkbox wire:model="form.sync_roles" :label="__('Keep roles in sync at every sign-in')" />

            <flux:separator />

            <div class="grid gap-3">
                <flux:checkbox wire:model="form.requires_second_factor" :label="__('Ask for the second factor of Studio too')" :description="__('Off: the provider answers for it (with Checkin: passkey, app or email code).')" />
                <flux:checkbox wire:model="form.logout_at_provider" :label="__('Sign out at the provider when signing out of Studio')" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
