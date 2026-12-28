{{-- Partitura's robot, whose eyes are two notes (partitura.web.ap.it), in black and white: a dark tile with a light face, the other way round in dark mode. --}}
<svg {{ $attributes->merge(['viewBox' => '0 0 32 32', 'xmlns' => 'http://www.w3.org/2000/svg', 'aria-hidden' => 'true']) }}>
    <rect width="32" height="32" rx="7" class="fill-zinc-900 dark:fill-white" />
    <g class="fill-white dark:fill-zinc-900">
        <rect x="4.6" y="15.4" width="2.8" height="5.2" rx="1.2" />
        <rect x="24.6" y="15.4" width="2.8" height="5.2" rx="1.2" />
        <rect x="7.4" y="10.8" width="17.2" height="15.2" rx="3.6" />
        <path d="M13.3 11.4V5L21.7 3.5v7.9h-1.35V6.05l-5.7 1.02v4.33z" />
    </g>
    <g class="fill-zinc-900 dark:fill-white">
        <ellipse cx="12.1" cy="17.6" rx="2.45" ry="1.95" transform="rotate(-18 12.1 17.6)" />
        <ellipse cx="19.13" cy="16.6" rx="2.45" ry="1.95" transform="rotate(-18 19.13 16.6)" />
        <path d="M13.3 10.7h1.35v6.9H13.3zM20.35 10.7h1.35v5.9h-1.35z" />
        <rect x="12.4" y="21.9" width="7.2" height="1.6" rx="0.8" />
    </g>
</svg>
