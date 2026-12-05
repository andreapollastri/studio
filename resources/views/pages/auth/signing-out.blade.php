<x-layouts::auth :title="__('Signing out')">
    @push('head')
        <meta http-equiv="refresh" content="0;url={{ $url }}">
    @endpush

    <div class="flex flex-col gap-6 text-center">
        <x-auth-header :title="__('Signing out')" :description="__('You are signed out of Studio. Signing you out of your organisation account too…')" />

        <flux:button :href="$url" variant="primary" class="w-full">{{ __('Continue') }}</flux:button>
    </div>
</x-layouts::auth>
