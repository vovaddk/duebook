import { createInertiaApp, router } from '@inertiajs/react';
import { AppLayout } from '@/layouts/app-layout';
import { GuestLayout } from '@/layouts/guest-layout';

void createInertiaApp({
    pages: './pages',
    title: (title) => (title === '' ? 'Duebook' : `${title} · Duebook`),
    layout: (name) => {
        if (name.startsWith('auth/')) {
            return GuestLayout;
        }

        return name === 'error' || name.startsWith('public/') ? undefined : AppLayout;
    },
    progress: { color: '#0b5c3b' },
});

let lastPath = window.location.pathname;
let pressed: Element | null = null;

router.on('start', () => {
    pressed = document.activeElement;
});

// Switching the language reloads the same page, which does not count as navigation.
router.on('success', (event) => {
    document.documentElement.lang = event.detail.page.props.locale;

    // A button that was disabled for a moment, or that is gone after its work is done, loses focus.
    setTimeout(() => {
        if (document.activeElement === document.body && pressed instanceof HTMLElement) {
            (pressed.isConnected ? pressed : document.getElementById('content'))?.focus({ preventScroll: true });
        }
    }, 50);
});

router.on('navigate', () => {
    // After moving to another page, keyboard and screen reader users start at its content.
    if (window.location.pathname !== lastPath) {
        lastPath = window.location.pathname;
        document.getElementById('content')?.focus({ preventScroll: true });
    }
});

// When the server refuses a form, go to the first field to fix, or to the message if there is none.
router.on('error', () => {
    setTimeout(() => {
        const scope = document.querySelector('dialog[open]') ?? document;
        scope.querySelector<HTMLElement>('[aria-invalid="true"], [data-rule-error]')?.focus();
    }, 50);
});
