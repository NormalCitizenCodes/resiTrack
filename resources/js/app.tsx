import { createInertiaApp, router } from '@inertiajs/react';
import { ConfirmHost } from '@/components/confirm-dialog';
import { NetworkGuard } from '@/components/network-guard';
import { SkipLink } from '@/components/skip-link';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { clearAllDrafts } from '@/hooks/use-form-draft';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import NotificationsLayout from '@/layouts/notifications-layout';
import ProgramsLayout from '@/layouts/programs-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'resiTrack';

// Signing out, from whichever button, removes every form draft kept on this device, so the next
// person on a shared phone or desk computer finds none of it (hooks/use-form-draft).
router.on('before', (event) => {
    if (event.detail.visit.url.pathname === '/logout') {
        clearAllDrafts();
    }
});

// After a form comes back with errors, take the person to the first field that has one: on a long
// form it can be far above the button, and a screen reader would otherwise stay silent.
router.on('error', () => {
    setTimeout(() => {
        const first = document.querySelector<HTMLElement>(
            '[aria-invalid="true"]',
        );

        first?.focus({ preventScroll: true });
        first?.scrollIntoView({ block: 'center' });
    }, 60);
});

createInertiaApp({
    title: (title) => (title ? `${title} | ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // No app shell. The registration form brings its own: until staff approve it, the
            // rest of the app is closed to that account.
            case name === 'welcome':
            case name === 'error':
            case name === 'reports/print':
            case name === 'registration-form':
            case name === 'sus/form':
            case name === 'sus/thanks':
            case name.startsWith('legal/'):
                return null;
            case name.startsWith('auth/'):
            case name === 'account-reactivation/create':
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name === 'notifications/index':
                return NotificationsLayout;
            case name === 'programs/index' || name === 'programs/show':
                return ProgramsLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                <SkipLink />
                {app}
                <Toaster />
                <NetworkGuard />
                <ConfirmHost />
            </TooltipProvider>
        );
    },
    // The bar across the top while a page loads: brand blue, so it reads as "working" in both themes.
    progress: {
        color: '#1259AD',
    },
});

// This will set light / dark mode on load...
initializeTheme();
