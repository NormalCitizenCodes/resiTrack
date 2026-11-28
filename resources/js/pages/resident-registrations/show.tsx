import { Head, Link, useForm } from '@inertiajs/react';
import { BadgeCheck, CircleAlert, FileText, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEventHandler, ReactNode } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { SectorBadge } from '@/components/sector-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { VerifyAccountButton } from '@/components/verify-account-button';
import { formatDay, humanize } from '@/lib/humanize';
import { dashboard } from '@/routes';

type Registration = {
    id: number;
    name: string;
    email: string | null;
    created_at: string;
    barangay?: { id: number; name: string } | null;
};

type SubmittedDocument = {
    id: number;
    type: string;
    label: string;
    original_name: string;
    is_image: boolean;
    size: number;
    url: string | null;
};

type PredictedTag = {
    code: string;
    sector_name: string;
    short_name: string;
    has_proof: boolean;
};

type PossibleDuplicate = {
    name: string;
    resident_id: string | null;
    barangay: string | null;
    url: string | null;
    reason: string;
};

type Submission = {
    id: number;
    status: 'pending' | 'returned' | 'approved';
    data: Record<string, string | number | boolean | null>;
    review_note: string | null;
    reviewed_by: string | null;
    submitted_at: string | null;
    documents: SubmittedDocument[];
    tags: PredictedTag[];
    possible_duplicates: PossibleDuplicate[];
};

function Detail({ label, value }: { label: string; value?: ReactNode }) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium break-words">
                {value !== null && value !== undefined && value !== ''
                    ? value
                    : 'None'}
            </dd>
        </div>
    );
}

/** What the resident typed, laid out the way the staff resident form groups it. */
function SubmittedDetails({ data }: { data: Submission['data'] }) {
    const value = (key: string) =>
        data[key] === null || data[key] === undefined
            ? null
            : String(data[key]);
    const yes = (key: string) => Boolean(data[key]);
    const fullName = [
        value('first_name'),
        value('middle_name'),
        value('last_name'),
        value('suffix'),
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <Card>
            <CardHeader>
                <CardTitle>What they filled in</CardTitle>
            </CardHeader>
            <CardContent className="space-y-5">
                <dl className="grid gap-4 sm:grid-cols-2 md:grid-cols-3">
                    <Detail label="Full name" value={fullName} />
                    <Detail
                        label="Date of birth"
                        value={formatDay(value('date_of_birth'))}
                    />
                    <Detail label="Sex" value={humanize(value('sex'))} />
                    <Detail
                        label="Civil status"
                        value={humanize(value('civil_status'))}
                    />
                    <Detail
                        label="Place of birth"
                        value={value('place_of_birth')}
                    />
                    <Detail label="Religion" value={value('religion')} />
                    <Detail label="Citizenship" value={value('citizenship')} />
                    <Detail
                        label="PhilSys number"
                        value={value('philsys_card_no')}
                    />
                </dl>
                <dl className="grid gap-4 border-t pt-4 sm:grid-cols-2 md:grid-cols-3">
                    <div className="sm:col-span-2">
                        <Detail label="Home address" value={value('address')} />
                    </div>
                    <Detail
                        label="Living in the barangay since"
                        value={formatDay(value('residency_start_date'))}
                    />
                    <Detail
                        label="Contact number"
                        value={value('contact_number')}
                    />
                    <Detail label="Occupation" value={value('occupation')} />
                    <Detail
                        label="Employment"
                        value={humanize(value('employment_status'))}
                    />
                    <Detail
                        label="Monthly income"
                        value={
                            value('monthly_income')
                                ? `₱${value('monthly_income')}`
                                : null
                        }
                    />
                    <Detail
                        label="Education"
                        value={humanize(value('education_level'))}
                    />
                    <Detail
                        label="School enrollment"
                        value={humanize(value('education_status'))}
                    />
                </dl>
                <dl className="grid gap-4 border-t pt-4 sm:grid-cols-3">
                    <Detail
                        label="Says they are a PWD"
                        value={yes('is_pwd') ? 'Yes' : 'No'}
                    />
                    <Detail
                        label="Says they are a solo parent"
                        value={yes('is_solo_parent') ? 'Yes' : 'No'}
                    />
                    <Detail
                        label="Says they are pregnant"
                        value={
                            yes('is_pregnant')
                                ? `Yes, due ${value('pregnancy_expected_month') ?? 'month not given'}`
                                : 'No'
                        }
                    />
                </dl>
            </CardContent>
        </Card>
    );
}

function Documents({ documents }: { documents: SubmittedDocument[] }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Supporting documents</CardTitle>
            </CardHeader>
            <CardContent>
                {documents.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No documents were attached.
                    </p>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {documents.map((document) => (
                            <div
                                key={document.id}
                                className="overflow-hidden rounded-lg border"
                            >
                                {document.is_image && document.url ? (
                                    <a
                                        href={document.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="block bg-muted"
                                    >
                                        <img
                                            src={document.url}
                                            alt={`${document.label}: ${document.original_name}`}
                                            loading="lazy"
                                            className="h-48 w-full object-contain"
                                        />
                                    </a>
                                ) : (
                                    <div className="flex h-24 items-center justify-center bg-muted text-muted-foreground">
                                        <FileText className="size-8" />
                                    </div>
                                )}
                                <div className="flex items-center justify-between gap-2 p-3 text-sm">
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {document.label}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {document.original_name}
                                        </p>
                                    </div>
                                    {document.url && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={document.url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                Open
                                            </a>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
                <p className="mt-3 text-xs text-muted-foreground">
                    These are IDs. Every time a document is opened it is
                    recorded in the Activity Log.
                </p>
            </CardContent>
        </Card>
    );
}

/** Approve (verifying the tags whose proof was checked) or send back with a note. */
function ReviewActions({
    registration,
    submission,
}: {
    registration: Registration;
    submission: Submission;
}) {
    const [returning, setReturning] = useState(false);
    const approval = useForm<{ verify_sectors: string[] }>({
        verify_sectors: [],
    });
    const sendBack = useForm({ note: '' });

    const toggle = (code: string, checked: boolean) =>
        approval.setData(
            'verify_sectors',
            checked
                ? [...approval.data.verify_sectors, code]
                : approval.data.verify_sectors.filter((item) => item !== code),
        );

    const approve = () => {
        void confirmDialog({
            title: `Approve ${registration.name}'s registration?`,
            description:
                'This creates their resident record and Resident ID from the form, and verifies their account so they can use resiTrack.',
            confirmLabel: 'Approve',
        }).then(
            (ok) =>
                ok &&
                approval.post(
                    `/resident-registrations/${registration.id}/approve`,
                ),
        );
    };

    const submitReturn: FormEventHandler = (event) => {
        event.preventDefault();
        sendBack.post(`/resident-registrations/${registration.id}/return`);
    };

    return (
        <Card className="border-primary/40">
            <CardHeader>
                <CardTitle>Your decision</CardTitle>
            </CardHeader>
            <CardContent className="space-y-5">
                <div className="space-y-2">
                    <p className="text-sm font-medium">
                        Sectors this form qualifies for
                    </p>
                    {submission.tags.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            None. They will not be tagged in any vulnerable
                            sector.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm text-muted-foreground">
                                Each starts as eligible. Tick the ones whose
                                proof you checked to make them a beneficiary
                                now; the rest wait on the Sector Lists.
                            </p>
                            {submission.tags.map((tag) => (
                                <div
                                    key={tag.code}
                                    className="flex items-center gap-3"
                                >
                                    <Checkbox
                                        id={`verify-${tag.code}`}
                                        checked={approval.data.verify_sectors.includes(
                                            tag.code,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggle(tag.code, checked === true)
                                        }
                                    />
                                    <Label
                                        htmlFor={`verify-${tag.code}`}
                                        className="flex flex-wrap items-center gap-2"
                                    >
                                        Verify now:
                                        <SectorBadge
                                            code={tag.code}
                                            label={`${tag.short_name} Beneficiary`}
                                        />
                                        <span
                                            className={
                                                tag.has_proof
                                                    ? 'text-xs text-success-text'
                                                    : 'text-xs text-warning-text'
                                            }
                                        >
                                            {tag.has_proof
                                                ? 'proof attached'
                                                : 'no proof attached'}
                                        </span>
                                    </Label>
                                </div>
                            ))}
                        </>
                    )}
                </div>

                <div className="flex flex-wrap gap-2 border-t pt-4">
                    <Button onClick={approve} disabled={approval.processing}>
                        <BadgeCheck className="size-4" /> Approve registration
                    </Button>
                    {!returning && (
                        <Button
                            variant="outline"
                            onClick={() => setReturning(true)}
                        >
                            <Undo2 className="size-4" /> Send back for changes
                        </Button>
                    )}
                </div>

                {returning && (
                    <form onSubmit={submitReturn} className="space-y-2">
                        <Label htmlFor="note">What should they fix?</Label>
                        <textarea
                            id="note"
                            value={sendBack.data.note}
                            onChange={(event) =>
                                sendBack.setData('note', event.target.value)
                            }
                            rows={3}
                            maxLength={1000}
                            placeholder="For example: The ID photo is blurry. Please take a clearer photo of the front."
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError message={sendBack.errors.note} />
                        <div className="flex gap-2">
                            <Button
                                type="submit"
                                disabled={sendBack.processing}
                            >
                                Send back
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setReturning(false)}
                            >
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

export default function ResidentRegistrationShow({
    registration,
    emailVerified,
    canVerify,
    submission,
}: {
    registration: Registration;
    emailVerified: boolean;
    canVerify: boolean;
    submission: Submission | null;
}) {
    return (
        <>
            <Head title={registration.name} />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            {registration.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {submission?.status === 'pending'
                                ? `Sent their registration form on ${submission.submitted_at}. Check it against the documents, then decide.`
                                : submission?.status === 'returned'
                                  ? 'Sent back for changes. Waiting for the resident to send it again.'
                                  : 'Has not sent their registration form yet.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        <Badge variant="outline">Pending Profiling</Badge>
                        {!emailVerified && (
                            <Badge variant="secondary">Not verified</Badge>
                        )}
                    </div>
                </div>

                {submission && submission.possible_duplicates.length > 0 && (
                    <Card className="border-warning/50 bg-warning/5 py-0">
                        <CardContent className="space-y-2 p-4 text-sm">
                            <p className="flex items-center gap-2 font-medium">
                                <CircleAlert className="size-4 text-warning-text" />
                                This person may already have a resident record
                            </p>
                            <ul className="space-y-1">
                                {submission.possible_duplicates.map((match) => (
                                    <li
                                        key={`${match.name}-${match.resident_id}`}
                                    >
                                        {match.url ? (
                                            <Link
                                                href={match.url}
                                                className="font-medium hover:underline"
                                            >
                                                {match.name}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">
                                                {match.name}
                                            </span>
                                        )}{' '}
                                        <span className="text-muted-foreground">
                                            {[
                                                match.resident_id,
                                                match.barangay,
                                                match.reason,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-muted-foreground">
                                If it is the same person, send the form back and
                                ask them to visit, or link the account when
                                profiling in person, instead of approving a
                                second record.
                            </p>
                        </CardContent>
                    </Card>
                )}

                {submission?.status === 'returned' &&
                    submission.review_note && (
                        <Card className="py-0">
                            <CardContent className="p-4 text-sm">
                                <span className="font-medium">
                                    Your note
                                    {submission.reviewed_by
                                        ? ` (${submission.reviewed_by})`
                                        : ''}
                                    :
                                </span>{' '}
                                {submission.review_note}
                            </CardContent>
                        </Card>
                    )}

                {submission && <SubmittedDetails data={submission.data} />}
                {submission && <Documents documents={submission.documents} />}
                {submission?.status === 'pending' && canVerify && (
                    <ReviewActions
                        registration={registration}
                        submission={submission}
                    />
                )}

                {!emailVerified && !submission && (
                    <Card className="border-warning/40 bg-warning/5">
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 py-4 text-sm">
                            <p className="max-w-lg">
                                <span className="font-medium">
                                    This account is not verified yet.
                                </span>{' '}
                                Approving their registration form verifies it.
                                {canVerify &&
                                    ' If they need it verified before that, verify it here once you have checked who they are.'}
                            </p>
                            {canVerify && (
                                <VerifyAccountButton
                                    accountId={registration.id}
                                    name={registration.name}
                                />
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Account details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4 md:grid-cols-2">
                            <Detail
                                label="Account name"
                                value={registration.name}
                            />
                            <Detail label="Email" value={registration.email} />
                            <Detail
                                label="Barangay"
                                value={registration.barangay?.name}
                            />
                            <Detail
                                label="Account created"
                                value={formatDay(registration.created_at)}
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="space-y-3 py-6 text-sm">
                        <p>
                            {submission
                                ? 'If they cannot finish online, you can still profile them in person at the Barangay Hall.'
                                : 'They can fill in the form online. If they cannot, profile them in person after checking who they are.'}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/resident-registrations">
                                    Back to pending accounts
                                </Link>
                            </Button>
                            {canVerify && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={`/residents/create?linked_user=${registration.id}`}
                                    >
                                        Profile in person instead
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ResidentRegistrationShow.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pending Resident Accounts', href: '/resident-registrations' },
        { title: 'View', href: '#' },
    ],
};
