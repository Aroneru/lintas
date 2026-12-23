import { createInertiaApp } from '@inertiajs/react';
import { StrictMode, startTransition } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { LoadingBar } from '@/components/loading-bar';
import { Toaster } from '@/components/toaster';
import { initializeTheme } from '@/hooks/use-appearance';
import { setLanguage } from '@/i18n/server';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Lintas';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome' || name === 'error':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    setup({ el, App, props }) {
        // The server draws pages for many people, so the language is set right
        // before each one.
        if (import.meta.env.SSR) {
            setLanguage(props.initialPage.props.locale);
        }

        const app = (
            <>
                <StrictMode>
                    <App {...props} />
                </StrictMode>
                <Toaster />
                <LoadingBar />
            </>
        );

        if (!el) {
            return app;
        }

        if (el.hasAttribute('data-server-rendered')) {
            // React takes over the drawn page in small steps, so that a slow
            // phone still reacts to taps meanwhile.
            startTransition(() => {
                hydrateRoot(el, app);
            });
        } else {
            createRoot(el).render(app);
        }
    },
    // Our own (components/loading-bar.tsx).
    progress: false,
});

// This will set light / dark mode on load...
initializeTheme();
