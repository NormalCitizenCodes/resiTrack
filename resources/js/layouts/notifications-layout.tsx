import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, LogOut } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { useComfortableScale } from '@/hooks/use-comfortable-scale';
import { LanguageProvider, useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { logout } from '@/routes';
import { show as registrationForm } from '@/routes/registration-form';

/**
 * Notifications sit in the normal app, except for a resident still waiting for approval: every
 * other page is closed to them, so the menu would only lead back to their form.
 */
export default function NotificationsLayout({
    children,
    breadcrumbs = [],
}: {
    children: React.ReactNode;
    breadcrumbs?: { title: string; href: string }[];
}) {
    const { user } = usePage().props.auth;

    if (
        user.role === 'resident' &&
        user.resident_id === null &&
        user.registration_id !== null
    ) {
        return (
            <LanguageProvider>
                <WaitingShell>{children}</WaitingShell>
            </LanguageProvider>
        );
    }

    return <AppLayout breadcrumbs={breadcrumbs}>{children}</AppLayout>;
}

function WaitingShell({ children }: { children: React.ReactNode }) {
    const { t } = useTranslation();
    useComfortableScale();

    return (
        <div className="flex min-h-screen flex-col bg-background bg-page-gradient text-foreground">
            <header className="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-2 p-4">
                <Button asChild variant="ghost" size="sm">
                    <Link href={registrationForm()}>
                        <ArrowLeft className="size-4" />
                        {t('rbi.backToForm')}
                    </Link>
                </Button>
                <div className="flex items-center gap-1">
                    <AppLogoIcon className="size-9 max-sm:hidden" />
                    <LanguageSwitcher />
                    <Button asChild variant="ghost" size="sm">
                        <Link href={logout()} as="button">
                            <LogOut className="size-4" />
                            {t('rbi.logout')}
                        </Link>
                    </Button>
                </div>
            </header>
            <main className="flex-1 pb-16">{children}</main>
        </div>
    );
}
