import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

if (window.PUSHER_CONFIG && window.PUSHER_CONFIG.key) {
    window.Echo = new Echo({
        broadcaster: 'pusher',
        key: window.PUSHER_CONFIG.key,
        cluster: window.PUSHER_CONFIG.cluster || 'ap1',
        forceTLS: true,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
    });
} else {
    window.Echo = undefined;
}
