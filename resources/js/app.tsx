import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AccountLayout from '@/layouts/account-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';
import StaffLayout from '@/layouts/staff-layout';
import { configureEcho } from '@laravel/echo-react';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'public/not-found':
                return null;
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('marketing/'):
            case name.startsWith('sales/'):
            case name.startsWith('owner/'):
            case name.startsWith('accounting/'):
            case name.startsWith('records/'):
            case name.startsWith('operations/'):
            case name.startsWith('installation/'):
            case name.startsWith('supply/'):
            case name.startsWith('project/'):
            case name.startsWith('draftsman/'):
            case name.startsWith('admin/'):
            case name.startsWith('staff/'):
            case name.startsWith('client/'):
                return StaffLayout;
            case name.startsWith('settings/'):
                return AccountLayout;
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
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
