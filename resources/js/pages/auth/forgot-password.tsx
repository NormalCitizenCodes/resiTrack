// Components
import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { GoogleIcon } from '@/components/google-icon';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { redirect as googleRedirect } from '@/routes/auth/google';
import { email } from '@/routes/password';

/**
 * Two ways back in, and no email either way: sign in with the Google account of the
 * same address (straight in), or request review (a resident's BHW, a BHW's barangay
 * admin, or a barangay admin's super admin approves it and a new password is set).
 */
export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Password reset" />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-success-text">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <div className="space-y-2">
                    <a
                        href={googleRedirect().url}
                        className="flex w-full items-center justify-center gap-2.5 rounded-md border border-input bg-background px-4 py-2.5 text-sm font-medium shadow-sm transition-colors hover:bg-accent"
                    >
                        <GoogleIcon className="size-4" />
                        Continue with Google
                    </a>
                    <p className="text-center text-xs text-muted-foreground">
                        Use the Google account with the same email as your
                        resiTrack account. You are signed straight in.
                    </p>
                </div>

                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="h-px flex-1 bg-border" />
                    or request review
                    <span className="h-px flex-1 bg-border" />
                </div>

                <Form {...email.form()}>
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Registered email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    autoComplete="off"
                                    placeholder="email@example.com"
                                />

                                <InputError message={errors.email} />
                                <p className="text-xs text-muted-foreground">
                                    Residents: visit the Barangay Hall with a
                                    valid ID once a BHW approves your request.
                                    Barangay staff: your account is reviewed by
                                    whoever is above you (a BHW's by a Barangay
                                    Admin, a Barangay Admin's by the Super
                                    Admin).
                                </p>
                            </div>

                            <div className="my-6 flex items-center justify-start">
                                <Button
                                    className="w-full"
                                    variant="secondary"
                                    disabled={processing}
                                    data-test="email-password-reset-link-button"
                                >
                                    {processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    Request account recovery
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="space-x-1 text-center text-sm text-muted-foreground">
                    <span>Or, return to</span>
                    <TextLink href={login()}>log in</TextLink>
                </div>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Forgot password',
    description:
        'Get back into your account with Google, or by asking whoever reviews recovery requests for you',
};
