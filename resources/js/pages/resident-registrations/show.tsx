import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgeCheck, CircleAlert, FileText, Undo2, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEventHandler, ReactNode } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { HouseholdPicker } from '@/components/household-picker';
import type { HouseholdOption } from '@/components/household-picker';
import InputError from '@/components/input-error';
import { ResidentPicker } from '@/components/resident-picker';
import type { PersonOption } from '@/components/resident-picker';
import { SectorBadge } from '@/components/sector-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { VerifyAccountButton } from '@/components/verify-account-button';
import { formatDay, humanize } from '@/lib/humanize';
import { cn } from '@/lib/utils';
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

type HouseholdMatch = HouseholdOption & {
    head: string | null;
    clue: 'number' | 'head' | 'address';
};

/** The barangay's own records the answers point at. Only sent to staff who can act on them. */
type Matches = {
    households: HouseholdMatch[];
    other_forms: { name: string | null; url: string; reason: string }[];
    mother: PersonOption[];
    father: PersonOption[];
    guardian: PersonOption[];
};

type Submission = {
    id: number;
    status: 'pending' | 'returned' | 'approved' | 'rejected';
    data: Record<string, string | number | boolean | null>;
    review_note: string | null;
    reviewed_by: string | null;
    submitted_at: string | null;
    documents: SubmittedDocument[];
    tags: PredictedTag[];
    possible_duplicates: PossibleDuplicate[];
    /** The address they gave, when it is in a different barangay than the one they signed up with. */
    other_barangay: string | null;
    zone: string | null;
    matches: Matches | null;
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
function SubmittedDetails({ submission }: { submission: Submission }) {
    const { data } = submission;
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
                                ? `₱${Number(value('monthly_income')).toLocaleString('en-US')}`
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
                <dl className="grid gap-4 border-t pt-4 sm:grid-cols-2 md:grid-cols-3">
                    <Detail
                        label="Previous address"
                        value={value('previous_address')}
                    />
                    <Detail label="Mother" value={value('mother_name')} />
                    <Detail label="Father" value={value('father_name')} />
                    <Detail label="Guardian" value={value('guardian_name')} />
                    <Detail
                        label="Household already registered?"
                        value={
                            {
                                registered: 'Yes',
                                new: 'No, a new household',
                                unsure: 'Not sure',
                            }[value('household_status') ?? '']
                        }
                    />
                    <Detail
                        label="Household number they gave"
                        value={value('household_number')}
                    />
                    <Detail
                        label="Household head"
                        value={
                            yes('is_household_head')
                                ? 'Says they are the head'
                                : value('household_head_name')
                        }
                    />
                    <Detail
                        label="Relationship to the head"
                        value={humanize(value('household_relationship'))}
                    />
                    {value('household_status') === 'new' && (
                        <>
                            <Detail label="Purok" value={submission.zone} />
                            <Detail
                                label="People living there"
                                value={value('household_member_count')}
                            />
                        </>
                    )}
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

const CLUES: Record<HouseholdMatch['clue'], string> = {
    number: 'Same household number',
    head: 'Has a member with the name they gave',
    address: 'Same address',
};

type ApprovalForm = {
    verify_sectors: string[];
    seen_in_person: string[];
    different_person: boolean;
    household_action: 'none' | 'existing' | 'create';
    household_id: string;
    new_household_number: string;
    set_household_head: boolean;
    mother_resident_id: string;
    father_resident_id: string;
    guardian_resident_id: string;
};

/**
 * What the reviewer starts from. A number that points at exactly one household is picked already;
 * anything less certain is left for them to choose, so no one is added to a family by guesswork.
 */
function startingChoice(
    submission: Submission,
): Pick<ApprovalForm, 'household_action' | 'household_id'> {
    const byNumber = (submission.matches?.households ?? []).filter(
        (match) => match.clue === 'number',
    );

    return byNumber.length === 1
        ? { household_action: 'existing', household_id: String(byNumber[0].id) }
        : { household_action: 'none', household_id: '' };
}

/** Matching what the resident wrote about their household and family to the barangay's records. */
function MatchRecords({
    submission,
    data,
    errors,
    change,
}: {
    submission: Submission;
    data: ApprovalForm;
    errors: Partial<Record<string, string>>;
    change: (fields: Partial<ApprovalForm>) => void;
}) {
    const { matches } = submission;
    const answer = (key: string) => String(submission.data[key] ?? '').trim();
    const number = answer('household_number');
    const byNumber = matches?.households.filter(
        (match) => match.clue === 'number',
    );
    const saysHead = Boolean(submission.data.is_household_head);

    return (
        <>
            <div className="space-y-3">
                <p className="text-sm font-medium">Household</p>

                {number !== '' && byNumber?.length === 0 && (
                    <p className="text-sm text-warning-text">
                        No household in this barangay has the number {number}.
                    </p>
                )}
                {byNumber && byNumber.length > 1 && (
                    <p className="text-sm text-warning-text">
                        More than one household has the number {number}. Check
                        which one is theirs.
                    </p>
                )}
                {matches && matches.other_forms.length > 0 && (
                    <div className="rounded-lg border border-warning/50 bg-warning/5 p-3 text-sm">
                        <p className="font-medium">
                            Other forms waiting that may be the same household
                        </p>
                        <ul>
                            {matches.other_forms.map((form) => (
                                <li key={form.url}>
                                    <Link
                                        href={form.url}
                                        className="tap font-medium hover:underline"
                                    >
                                        {form.name}
                                    </Link>{' '}
                                    <span className="text-muted-foreground">
                                        ({form.reason})
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-muted-foreground">
                            Create the household once, then add the others to
                            it.
                        </p>
                    </div>
                )}

                <fieldset className="space-y-2">
                    <legend className="sr-only">
                        Household to add them to
                    </legend>
                    {(
                        [
                            ['existing', 'Add to a registered household'],
                            ['create', 'Create a new household'],
                            ['none', 'No household for now'],
                        ] as const
                    ).map(([action, label]) => (
                        <label
                            key={action}
                            className="flex items-center gap-2.5 py-0.5 text-sm"
                        >
                            <input
                                type="radio"
                                name="household_action"
                                value={action}
                                checked={data.household_action === action}
                                onChange={() =>
                                    change({
                                        household_action: action,
                                        set_household_head:
                                            action === 'create' && saysHead,
                                    })
                                }
                                className="size-4 accent-primary"
                            />
                            {label}
                        </label>
                    ))}
                </fieldset>

                {data.household_action === 'existing' && (
                    <div className="space-y-2">
                        {matches?.households.map((match) => (
                            <button
                                key={match.id}
                                type="button"
                                onClick={() =>
                                    change({ household_id: String(match.id) })
                                }
                                aria-pressed={
                                    data.household_id === String(match.id)
                                }
                                className={cn(
                                    'block w-full rounded-lg border px-3 py-2 text-left text-sm transition-colors',
                                    data.household_id === String(match.id)
                                        ? 'border-primary bg-primary/5'
                                        : 'hover:bg-accent',
                                )}
                            >
                                <span className="font-medium">
                                    {match.family_name
                                        ? `${match.family_name} household`
                                        : `Household #${match.id}`}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {[
                                        CLUES[match.clue],
                                        match.household_number,
                                        match.address,
                                        match.head
                                            ? `Head: ${match.head}`
                                            : 'No head recorded',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </button>
                        ))}
                        <HouseholdPicker
                            value={data.household_id}
                            initial={matches?.households ?? []}
                            onChange={(id) => change({ household_id: id })}
                        />
                        <InputError message={errors.household_id} />
                    </div>
                )}

                {data.household_action === 'create' && (
                    <div className="max-w-xs">
                        <Label
                            htmlFor="new_household_number"
                            className="mb-1.5 block"
                        >
                            Household number (optional)
                        </Label>
                        <Input
                            id="new_household_number"
                            value={data.new_household_number}
                            maxLength={50}
                            onChange={(event) =>
                                change({
                                    new_household_number: event.target.value,
                                })
                            }
                        />
                        <InputError message={errors.new_household_number} />
                        <p className="mt-1 text-xs text-muted-foreground">
                            Uses the address above. House details and 4Ps are
                            added on the household page.
                        </p>
                    </div>
                )}

                {data.household_action !== 'none' && (
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox
                            className="mt-0.5"
                            checked={data.set_household_head}
                            onCheckedChange={(checked) =>
                                change({ set_household_head: checked === true })
                            }
                        />
                        <span>
                            Make them the household head
                            <span className="block text-xs text-muted-foreground">
                                Only if the family chose them. They must be 18
                                or older. It replaces a head already recorded.
                            </span>
                        </span>
                    </label>
                )}
                {errors.set_household_head && (
                    <InputError message={errors.set_household_head} />
                )}
            </div>

            <div className="space-y-3 border-t pt-4">
                <p className="text-sm font-medium">Family</p>
                <div className="grid gap-4 md:grid-cols-3">
                    {(
                        [
                            ['mother', 'Mother', 'female'],
                            ['father', 'Father', 'male'],
                            ['guardian', 'Guardian', undefined],
                        ] as const
                    ).map(([who, label, sex]) => {
                        const field = `${who}_resident_id` as const;
                        const wrote = answer(`${who}_name`);

                        return (
                            <div key={who} className="min-w-0">
                                <Label className="mb-1.5 block">{label}</Label>
                                <ResidentPicker
                                    label={label}
                                    value={data[field]}
                                    initial={matches?.[who] ?? []}
                                    onChange={(id) => change({ [field]: id })}
                                    householdId={data.household_id}
                                    sex={sex}
                                    placeholder="Search by name or resident ID"
                                />
                                <InputError
                                    message={errors[field]}
                                    className="mt-1"
                                />
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {wrote
                                        ? `They wrote: ${wrote}`
                                        : 'They left this empty.'}
                                    {wrote !== '' &&
                                        matches?.[who].length === 0 &&
                                        ' No one by that name is registered.'}
                                </p>
                                {data[field] === '' &&
                                    matches?.[who].map((person) => (
                                        <Button
                                            key={person.id}
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="mt-1 h-auto w-full justify-start py-1 text-left whitespace-normal"
                                            onClick={() =>
                                                change({
                                                    [field]: String(person.id),
                                                })
                                            }
                                        >
                                            <span>
                                                {person.name}
                                                <span className="block text-xs text-muted-foreground">
                                                    {person.detail}
                                                </span>
                                            </span>
                                        </Button>
                                    ))}
                            </div>
                        );
                    })}
                </div>
            </div>
        </>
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
    const approval = useForm<ApprovalForm>({
        verify_sectors: [],
        seen_in_person: [],
        different_person: false,
        ...startingChoice(submission),
        new_household_number: '',
        set_household_head: false,
        mother_resident_id: '',
        father_resident_id: '',
        guardian_resident_id: '',
    });
    const sendBack = useForm({ note: '' });
    const [rejecting, setRejecting] = useState(false);

    const toggleIn =
        (list: 'verify_sectors' | 'seen_in_person') =>
        (code: string, checked: boolean) =>
            approval.setData((current) => ({
                ...current,
                [list]: checked
                    ? [...current[list], code]
                    : current[list].filter((item) => item !== code),
            }));
    const toggle = toggleIn('verify_sectors');
    const toggleSeen = toggleIn('seen_in_person');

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
        sendBack.post(
            `/resident-registrations/${registration.id}/${rejecting ? 'reject' : 'return'}`,
        );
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
                                <div key={tag.code} className="space-y-1.5">
                                    <div className="flex items-center gap-3">
                                        <Checkbox
                                            id={`verify-${tag.code}`}
                                            checked={approval.data.verify_sectors.includes(
                                                tag.code,
                                            )}
                                            onCheckedChange={(checked) =>
                                                toggle(
                                                    tag.code,
                                                    checked === true,
                                                )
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
                                    {!tag.has_proof &&
                                        approval.data.verify_sectors.includes(
                                            tag.code,
                                        ) && (
                                            <label className="flex items-center gap-2 pl-7 text-sm">
                                                <Checkbox
                                                    checked={approval.data.seen_in_person.includes(
                                                        tag.code,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggleSeen(
                                                            tag.code,
                                                            checked === true,
                                                        )
                                                    }
                                                />
                                                I saw the proof in person
                                                (recorded in the Activity Log)
                                            </label>
                                        )}
                                </div>
                            ))}
                            <InputError
                                message={approval.errors.verify_sectors}
                            />
                        </>
                    )}
                </div>

                <div className="space-y-4 border-t pt-4">
                    <MatchRecords
                        submission={submission}
                        data={approval.data}
                        errors={
                            approval.errors as Partial<Record<string, string>>
                        }
                        change={(fields) =>
                            approval.setData((current) => ({
                                ...current,
                                ...fields,
                            }))
                        }
                    />
                </div>

                {submission.possible_duplicates.length > 0 && (
                    <div className="space-y-1 border-t pt-4">
                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={approval.data.different_person}
                                onCheckedChange={(checked) =>
                                    approval.setData(
                                        'different_person',
                                        checked === true,
                                    )
                                }
                            />
                            <span>
                                I checked: this is a different person from the
                                record shown above
                            </span>
                        </label>
                        <InputError
                            message={approval.errors.different_person}
                        />
                    </div>
                )}

                <div className="flex flex-wrap gap-2 border-t pt-4">
                    <Button onClick={approve} disabled={approval.processing}>
                        <BadgeCheck className="size-4" /> Approve registration
                    </Button>
                    {!returning && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                setRejecting(false);
                                setReturning(true);
                            }}
                        >
                            <Undo2 className="size-4" /> Send back for changes
                        </Button>
                    )}
                    {!returning && (
                        <Button
                            variant="ghost"
                            className="text-destructive"
                            onClick={() => {
                                setRejecting(true);
                                setReturning(true);
                            }}
                        >
                            <X className="size-4" /> Do not accept
                        </Button>
                    )}
                </div>

                {returning && (
                    <form onSubmit={submitReturn} className="space-y-2">
                        <Label htmlFor="note">
                            {rejecting
                                ? 'Why is this not accepted? The resident will see this.'
                                : 'What should they fix?'}
                        </Label>
                        <textarea
                            id="note"
                            value={sendBack.data.note}
                            onChange={(event) =>
                                sendBack.setData('note', event.target.value)
                            }
                            rows={3}
                            maxLength={1000}
                            placeholder={
                                rejecting
                                    ? 'For example: The address is in another barangay. Please sign up there.'
                                    : 'For example: The ID photo is blurry. Please take a clearer photo of the front.'
                            }
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError message={sendBack.errors.note} />
                        <div className="flex gap-2">
                            <Button
                                type="submit"
                                disabled={sendBack.processing}
                            >
                                {rejecting ? 'Do not accept' : 'Send back'}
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
                                  : submission?.status === 'rejected'
                                    ? 'Not accepted. They cannot send it again unless you open it or profile them in person.'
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
                                                className="tap font-medium hover:underline"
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

                {submission?.other_barangay && (
                    <Card className="border-warning/50 bg-warning/5 py-0">
                        <CardContent className="space-y-1 p-4 text-sm">
                            <p className="flex items-center gap-2 font-medium">
                                <CircleAlert className="size-4 text-warning-text" />
                                The address they gave is in another barangay
                            </p>
                            <p className="text-muted-foreground">
                                {submission.other_barangay}
                            </p>
                        </CardContent>
                    </Card>
                )}

                {(submission?.status === 'returned' ||
                    submission?.status === 'rejected') &&
                    submission.review_note && (
                        <Card className="py-0">
                            <CardContent className="p-4 text-sm">
                                <span className="font-medium">
                                    Note
                                    {submission.reviewed_by
                                        ? ` (${submission.reviewed_by})`
                                        : ''}
                                    :
                                </span>{' '}
                                {submission.review_note}
                            </CardContent>
                        </Card>
                    )}

                {submission && <SubmittedDetails submission={submission} />}
                {submission && <Documents documents={submission.documents} />}
                {submission?.status === 'pending' && canVerify && (
                    <ReviewActions
                        registration={registration}
                        submission={submission}
                    />
                )}

                {submission?.status === 'rejected' && canVerify && (
                    <Button
                        variant="outline"
                        className="w-fit"
                        onClick={() =>
                            router.post(
                                `/resident-registrations/${registration.id}/return`,
                                {
                                    note: 'Your barangay opened your form again. Please check it and send it once more.',
                                },
                            )
                        }
                    >
                        <Undo2 className="size-4" /> Let them send it again
                    </Button>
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
