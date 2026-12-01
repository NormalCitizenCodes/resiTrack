import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PasswordChecklist } from '@/components/password-checklist';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/password/choose';

/** The first sign-in of an account whose password an admin chose: nothing else opens until it is replaced. */
export default function ChoosePassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');

    return (
        <>
            <Head title="Choose your password" />
            <Form
                {...store.form()}
                resetOnError={['password', 'password_confirmation']}
                onError={() => {
                    setPassword('');
                    setConfirmation('');
                }}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <div className="grid gap-2">
                            <Label htmlFor="password">New password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoFocus
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                onChange={(e) => setPassword(e.target.value)}
                            />
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Type it again
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                onChange={(e) =>
                                    setConfirmation(e.target.value)
                                }
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>
                        <PasswordChecklist
                            rules={passwordRules}
                            password={password}
                            confirmation={confirmation}
                        />
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Save my password
                        </Button>
                        <Button asChild variant="ghost" className="w-full">
                            <Link href={logout()} as="button">
                                Log out
                            </Link>
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

ChoosePassword.layout = {
    title: 'Choose your password',
    description:
        'An admin set the password you just used. Choose one that only you know to continue.',
};
