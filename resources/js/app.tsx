import { createInertiaApp } from '@inertiajs/react';
import { ConfirmHost } from '@/components/confirm-dialog';
import { NetworkGuard } from '@/components/network-guard';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import ProgramsLayout from '@/layouts/programs-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'resiTrack';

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
            case name.startsWith('legal/'):
                return null;
            case name.startsWith('auth/'):
            case name === 'account-reactivation/create':
            case name === 'account-recovery/password':
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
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
                {app}
                <Toaster />
                <NetworkGuard />
                <ConfirmHost />
            </TooltipProvider>
        );
    },
    // The bar across the top while a page loads: brand blue, so it reads as "working" in both themes.
    progress: {
        color: '#1E88E5',
    },
});

// This will set light / dark mode on load...
initializeTheme();
