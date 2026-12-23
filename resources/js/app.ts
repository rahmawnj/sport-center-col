import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthSplitLayout from '@/layouts/auth/AuthSplitLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const primaryColor = import.meta.env.VITE_PRIMARY_COLOR?.trim();

if (primaryColor && typeof document !== 'undefined') {
    document.documentElement.style.setProperty('--app-primary', primaryColor);
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'api-docs/Index':
                return null;
            case name === 'landing-page/Welcome' || name === 'landing-page/PublicTrainerShow' || name === 'landing-page/Receipt':
                return null;
            case name === 'landing-page/contact/Index':
                return null;
            case name === 'landing-page/classes/PublicIndex' || name === 'landing-page/classes/Receipt':
                return null;
            case name.startsWith('landing-page/membership/'):
                return null;
            case name === 'admin/trainer-packages/Show':
                return null;
            case name.startsWith('landing-page/booking/'):
                return null;
            case name.startsWith('landing-page/walk-in/'):
                return null;
            case name.startsWith('landing-page/verify/'):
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
