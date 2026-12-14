import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthSplitLayout from '@/layouts/auth/AuthSplitLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'api-docs/Index':
                return null;
            case name === 'Welcome' || name === 'PublicTrainerShow':
                return null;
            case name === 'contact/Index':
                return null;
            case name === 'classes/PublicIndex' || name === 'classes/Receipt':
                return null;
            case name.startsWith('membership/'):
                return null;
            case name === 'trainer-packages/Show':
                return null;
            case name.startsWith('book/'):
                return null;
            case name.startsWith('walk-in/'):
                return null;
            case name.startsWith('verify/'):
                return null;
            case name.startsWith('auth/'):
                return name === 'auth/Login' ? AuthSplitLayout : AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
