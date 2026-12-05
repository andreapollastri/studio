{{-- The door: the form on one side, an abstract composition in Studio's colours on the other (from 1024px) — the sign-in of every product of the family looks like this. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        @stack('head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-neutral-950">
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
            <div class="flex min-w-0 flex-col gap-4 p-6 md:p-10">
                <header>
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2 font-semibold tracking-tight text-zinc-900 dark:text-white" wire:navigate>
                        <x-app-logo-icon class="size-7" />
                        {{ config('app.name', 'Studio') }}
                    </a>
                </header>

                <main class="flex flex-1 items-center justify-center">
                    <div class="flex w-full max-w-sm flex-col gap-6">
                        {{ $slot }}
                    </div>
                </main>

                <footer class="text-center text-xs text-zinc-500 dark:text-zinc-400">
                    Studio {{ config('studio.version') }} · {{ __('Claude Code for Laravel teams, on your own server.') }}
                </footer>
            </div>

            @include('partials.door')
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
