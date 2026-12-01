import { Form, Head, Link } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Open to anyone, so it never says whether an account exists: only barangay staff see that. */
export default function CreateReactivation({
    status,
}: {
    status: string | null;
}) {
    return (
        <>
            <Head title="Request Account Reactivation" />
            <div className="flex flex-col gap-6">
                <Card>
                    <CardContent className="space-y-5 p-6">
                        {status ? (
                            <div
                                role="status"
                                className="flex gap-3 rounded-md bg-muted/50 p-4 text-sm"
                            >
                                <CheckCircle2
                                    className="size-5 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <p>{status}</p>
                            </div>
                        ) : (
                            <Form
                                action="/account-reactivation/request"
                                method="post"
                                className="space-y-5"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="identifier">
                                                Registered Email or Resident ID
                                            </Label>
                                            <Input
                                                id="identifier"
                                                name="identifier"
                                                required
                                                maxLength={150}
                                                placeholder="email@example.com or RES0182600045"
                                            />
                                            <InputError
                                                message={errors.identifier}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="reason">
                                                Reason for Reactivation
                                            </Label>
                                            <textarea
                                                id="reason"
                                                name="reason"
                                                required
                                                rows={5}
                                                maxLength={2000}
                                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                                placeholder="Explain why you need your account restored."
                                            />
                                            <InputError
                                                message={errors.reason}
                                            />
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                asChild
                                                type="button"
                                                variant="outline"
                                            >
                                                <Link href="/login">
                                                    Cancel
                                                </Link>
                                            </Button>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                Submit Reactivation Request
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

CreateReactivation.layout = {
    title: 'Request Account Reactivation',
    description:
        'Ask a Barangay Administrator to review your deactivated Resident Account.',
};
