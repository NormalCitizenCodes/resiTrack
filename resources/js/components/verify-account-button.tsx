import { router } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import { confirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';

/**
 * Staff verify a self-registered resident's account for someone who cannot use Google.
 * resiTrack sends no email, so this is the fallback (ResidentAccountVerificationController).
 */
export function VerifyAccountButton({
    accountId,
    name,
    size = 'default',
}: {
    accountId: number;
    name: string;
    size?: 'default' | 'sm';
}) {
    const verify = () => {
        void confirmDialog({
            title: `Verify ${name}'s account?`,
            description:
                'Only after you have checked that this is really them, in person with a valid ID or on a call you trust. They can then sign in and use resiTrack.',
            confirmLabel: 'Verify account',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `/resident-accounts/${accountId}/verify-email`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    return (
        <Button type="button" variant="outline" size={size} onClick={verify}>
            <BadgeCheck className="size-4" /> Verify account
        </Button>
    );
}
