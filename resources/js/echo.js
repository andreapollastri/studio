import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

// The sockets answer at the dashboard's host, and the dashboard can move (studio-domain change,
// studio-domain dashboard): the page says where it is now. The host these assets were built
// with is right only until then; it stays for a page that does not say.
const host = document.querySelector('meta[name="reverb-host"]')?.content || import.meta.env.VITE_REVERB_HOST;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: host,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});
