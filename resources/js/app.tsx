import { createInertiaApp } from '@inertiajs/react';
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
    strictMode: true,
    withApp(app, { page }) {
        if (import.meta.env.SSR) {
            setLanguage(page.props.locale);
        }

        return (
            <>
                {app}
                <Toaster />
                <LoadingBar />
            </>
        );
    },
    // Our own (components/loading-bar.tsx).
    progress: false,
});

// This will set light / dark mode on load...
initializeTheme();
