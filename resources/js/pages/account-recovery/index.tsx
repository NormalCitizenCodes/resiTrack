import { Head, router, useForm } from '@inertiajs/react';
import { Check, Clock3, X } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';

type RecoveryRequest = {
    id: number;
    status: 'pending' | 'approved' | 'rejected';
    created_at: string;
    user: { name: string; email: string; role: string };
    resident?: { first_name: string; last_name: string } | null;
    barangay?: { name: string } | null;
};

const ROLE_LABEL: Record<string, string> = {
    resident: 'Resident',
    bhw: 'BHW',
    barangay_admin: 'Barangay Admin',
};

const DASHBOARD_LABEL: Record<string, string> = {
    bhw: 'BHW dashboard',
    barangay_admin: 'Barangay Admin dashboard',
    super_admin: 'Super Admin dashboard',
};

/** Shown inline under a request the moment it's approved, instead of navigating to a separate page. */
function InlineNewPasswordForm({ requestId }: { requestId: number }) {
    const { data, setData, post, processing, errors } = useForm({
        password: '',
        password_confirmation: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/account-recovery/${requestId}/password`);
    };

    return (
        <form
            onSubmit={submit}
            className="mt-4 grid gap-4 border-t pt-4 md:grid-cols-[1fr_1fr_auto] md:items-end"
        >
            <div className="grid gap-2">
                <Label htmlFor="password">New Password</Label>
                <PasswordInput
                    id="password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    autoFocus
                    autoComplete="new-password"
                />
                <InputError message={errors.password} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password_confirmation">Confirm Password</Label>
                <PasswordInput
                    id="password_confirmation"
                    value={data.password_confirmation}
                    onChange={(e) =>
                        setData('password_confirmation', e.target.value)
                    }
                    autoComplete="new-password"
                />
                <InputError message={errors.password_confirmation} />
            </div>
            <Button type="submit" disabled={processing}>
                {processing && <Spinner />}
                Set Password
            </Button>
        </form>
    );
}

export default function AccountRecovery({
    recoveryRequests,
    reviewerRole,
    highlight,
    canSetPassword,
}: {
    recoveryRequests: RecoveryRequest[];
    reviewerRole: string;
    highlight?: number | null;
    canSetPassword: number[];
}) {
    const review = (request: RecoveryRequest, action: 'approve' | 'reject') => {
        router.post(
            `/account-recovery/${request.id}/${action}`,
            {},
            { preserveScroll: true },
        );
    };

    const seesMultipleBarangays = reviewerRole === 'super_admin';

    return (
        <>
            <Head title="Account Recovery Requests" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4">
                <div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-primary uppercase">
                        {DASHBOARD_LABEL[reviewerRole] ?? 'Account recovery'}
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight">
                        Account Recovery Requests
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Verify the person's identity before approving password
                        recovery.
                    </p>
                </div>
                {recoveryRequests.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-14 text-center text-muted-foreground">
                            <Clock3 className="size-8" />
                            <p>No recovery requests yet.</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3">
                        {recoveryRequests.map((request) => (
                            <Card
                                key={request.id}
                                id={`recovery-request-${request.id}`}
                                className={
                                    request.id === highlight
                                        ? 'border-primary ring-2 ring-primary/30'
                                        : undefined
                                }
                            >
                                <CardContent className="flex flex-col gap-4 p-5 md:flex-row md:items-center md:justify-between">
                                    <div className="space-y-1">
                                        <div className="flex items-center gap-2">
                                            <p className="font-semibold">
                                                {request.resident
                                                    ? `${request.resident.first_name} ${request.resident.last_name}`
                                                    : request.user.name}
                                            </p>
                                            <Badge variant="outline">
                                                {ROLE_LABEL[
                                                    request.user.role
                                                ] ?? request.user.role}
                                            </Badge>
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {request.user.email}
                                        </p>
                                        {seesMultipleBarangays &&
                                            request.barangay && (
                                                <p className="text-xs text-muted-foreground">
                                                    {request.barangay.name}
                                                </p>
                                            )}
                                        <p className="text-xs text-muted-foreground">
                                            Requested{' '}
                                            {new Date(
                                                request.created_at,
                                            ).toLocaleString()}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <Badge
                                            variant={
                                                request.status === 'pending'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {request.status}
                                        </Badge>
                                        {request.status === 'pending' && (
                                            <>
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        review(
                                                            request,
                                                            'approve',
                                                        )
                                                    }
                                                >
                                                    <Check className="size-4" />
                                                    Approve Recovery
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        review(
                                                            request,
                                                            'reject',
                                                        )
                                                    }
                                                >
                                                    <X className="size-4" />
                                                    Reject Request
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </CardContent>
                                {request.id === highlight &&
                                    canSetPassword.includes(request.id) &&
                                    request.status === 'approved' && (
                                        <CardContent className="pt-0">
                                            <p className="text-xs text-muted-foreground">
                                                Let{' '}
                                                {request.resident
                                                    ? request.resident
                                                          .first_name
                                                    : request.user.name}{' '}
                                                enter their own new password
                                                below.
                                            </p>
                                            <InlineNewPasswordForm
                                                requestId={request.id}
                                            />
                                        </CardContent>
                                    )}
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

AccountRecovery.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Account Recovery', href: '/account-recovery' },
    ],
};
