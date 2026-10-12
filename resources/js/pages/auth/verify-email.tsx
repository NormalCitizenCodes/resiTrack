import { Head } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { GoogleIcon } from '@/components/google-icon';
import TextLink from '@/components/text-link';
import { logout } from '@/routes';
import { verify as verifyWithGoogle } from '@/routes/auth/google';

/**
 * resiTrack sends no email. A new account is verified by signing in to the Google
 * account of the same address, or by barangay staff at the Barangay Hall.
 */
export default function VerifyEmail({
    email,
    error,
}: {
    email?: string | null;
    error?: string | null;
}) {
    return (
        <>
            <Head title="Verify your account" />

            {error && (
                <p
                    role="alert"
                    className="mb-5 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
                >
                    {error}
                </p>
            )}

            <div className="space-y-5">
                <p className="text-center text-sm text-muted-foreground">
                    Show that{' '}
                    {email ? (
                        <span className="font-medium text-foreground">
                            {email}
                        </span>
                    ) : (
                        'your email'
                    )}{' '}
                    is yours by signing in to Google with that same address. It
                    takes a few seconds.
                </p>

                <a
                    href={verifyWithGoogle().url}
                    className="flex w-full items-center justify-center gap-2.5 rounded-md border border-input bg-background px-4 py-2.5 text-sm font-medium shadow-sm transition-colors hover:bg-accent"
                >
                    <GoogleIcon className="size-4" />
                    Verify with Google
                </a>

                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="h-px flex-1 bg-border" />
                    or
                    <span className="h-px flex-1 bg-border" />
                </div>

                <div className="flex items-start gap-3 rounded-lg border border-border bg-muted/40 p-3 text-sm">
                    <Landmark
                        className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p>
                        <span className="font-medium">
                            No Google account for this address?
                        </span>{' '}
                        <span className="text-muted-foreground">
                            Visit your Barangay Hall with a valid ID and ask a
                            Barangay Health Worker to verify your account.
                        </span>
                    </p>
                </div>

                <TextLink
                    href={logout()}
                    className="mx-auto block text-center text-sm"
                >
                    Log out
                </TextLink>
            </div>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verify your account',
    description: 'One quick step before you can use resiTrack.',
};
