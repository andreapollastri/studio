<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('projects.index') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Studio')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('home')" :current="request()->routeIs('home')" wire:navigate>
                        {{ __('Home') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="folder" :href="route('projects.index')" :current="request()->routeIs('projects.*') || request()->routeIs('studio.*')" wire:navigate>
                        {{ __('Projects') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @php($infrastructure = \App\Infrastructure\Connectors::visibleTo(auth()->user()))
                @if ($infrastructure !== [])
                    <flux:sidebar.group :heading="__('Infrastructure')" class="grid">
                        @foreach ($infrastructure as $connector)
                            <flux:sidebar.item :icon="$connector->icon()" :href="route('infrastructure', $connector->key())" :current="request()->routeIs('infrastructure') && request()->route('connector') === $connector->key()" wire:navigate>
                                {{ $connector->label() }}
                            </flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endif

                <flux:sidebar.group :heading="__('Tools')" class="grid">
                    <flux:sidebar.item icon="code-bracket-square" :href="route('git')" :current="request()->routeIs('git')" wire:navigate>
                        {{ __('Git') }}
                    </flux:sidebar.item>
                    @can('ssh')
                        <flux:sidebar.item icon="command-line" :href="route('ssh')" :current="request()->routeIs('ssh')" wire:navigate>
                            {{ __('SSH terminal') }}
                        </flux:sidebar.item>
                    @endcan
                    @if (auth()->user()->canUseSsh() || \App\Models\DatabaseConnection::query()->visibleTo(auth()->user())->exists())
                        <flux:sidebar.item icon="circle-stack" :href="route('databases')" :current="request()->routeIs('databases*')" wire:navigate>
                            {{ __('Databases') }}
                        </flux:sidebar.item>
                    @endif
                    <flux:sidebar.item icon="key" :href="route('vault')" :current="request()->routeIs('vault')" wire:navigate>
                        {{ __('Password manager') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="cloud" :href="route('drive')" :current="request()->routeIs('drive')" wire:navigate>
                        {{ __('Drive') }}
                    </flux:sidebar.item>
                    @can('admin')
                        <flux:sidebar.item icon="archive-box-arrow-down" :href="route('backups')" :current="request()->routeIs('backups')" wire:navigate>
                            {{ __('Backups') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @if (auth()->user()->isAdmin())
                    <flux:sidebar.group :heading="__('Administration')" class="grid">
                        <flux:sidebar.item icon="rectangle-stack" :href="route('admin.projects')" :current="request()->routeIs('admin.projects')" wire:navigate>
                            {{ __('Projects') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="users" :href="route('admin.users')" :current="request()->routeIs('admin.users')" wire:navigate>
                            {{ __('People') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="puzzle-piece" :href="route('admin.connectors')" :current="request()->routeIs('admin.connectors')" wire:navigate>
                            {{ __('Connectors') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="globe-alt" :href="route('admin.domains')" :current="request()->routeIs('admin.domains')" wire:navigate>
                            {{ __('Domains') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-office-2" :href="route('admin.sso')" :current="request()->routeIs('admin.sso')" wire:navigate>
                            {{ __('Single sign-on') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="document-magnifying-glass" :href="route('admin.audit')" :current="request()->routeIs('admin.audit')" wire:navigate>
                            {{ __('Audit log') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="cpu-chip" :href="route('admin.inference')" :current="request()->routeIs('admin.inference')" wire:navigate>
                            {{ __('Local inference') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="server-stack" :href="route('admin.system')" :current="request()->routeIs('admin.system')" wire:navigate>
                            {{ __('System') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('connections.edit')" icon="user-circle" wire:navigate>
                            {{ __('My accounts') }}
                        </flux:menu.item>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @include('partials.dialog')
        @fluxScripts
    </body>
</html>
