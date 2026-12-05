{{-- The other half of the door, from 1024px: an abstract composition in Studio's colours, its motto and what it is. --}}
<aside class="door-art" aria-hidden="true">
    <div class="door-figure">
        @include('partials.door-art')
    </div>
    <div class="door-copy">
        <p class="door-eyebrow">{{ __('Your AI agent') }}</p>
        <h2 class="door-motto">{{ __('Your whole studio') }} <span>{{ __('on one server.') }}</span></h2>
        <p class="door-caption">{{ __('Projects, workspaces and your AI agent on your own server, with your team in the loop.') }}</p>
    </div>
</aside>
