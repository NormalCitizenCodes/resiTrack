import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeftRight, Copy, Users } from 'lucide-react';
import { useState } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { DuplicateAlert, Paginated, Resident } from '@/types';

type FieldState = 'same' | 'close' | 'different' | 'blank' | 'not_compared';

type MatchField = {
    field: string;
    state: FieldState;
    similarity: number | null;
    points: number;
    max: number;
};

/** Why the pair was flagged, worked out on the server by DuplicateScore. */
type Match = {
    score: number;
    level: 'same_id' | 'likely' | 'possible' | 'unlikely';
    points: number;
    possible: number;
    fields: MatchField[];
};

type AlertRow = DuplicateAlert & {
    resident_one?: Resident & { barangay?: { name: string } };
    resident_two?: Resident & { barangay?: { name: string } };
    escalated_at: string | null;
    escalation_note: string | null;
    escalator?: { name: string } | null;
    match: Match | null;
};

type Props = {
    alerts: Paginated<AlertRow>;
    counts: {
        pending: number;
        escalated: number;
        resolved: number;
        dismissed: number;
    };
    filters: { status: string };
};

const MATCH_LABEL: Record<string, string> = {
    philsys: 'Identical PhilSys number',
    name_dob: 'Matching name and date of birth',
    name_address: 'Matching name and address',
    cross_barangay_transfer: 'Possible cross-barangay transfer',
};

const FIELD_LABEL: Record<string, string> = {
    first_name: 'First name',
    last_name: 'Last name',
    middle_name: 'Middle name',
    date_of_birth: 'Date of birth',
    sex: 'Sex',
    address: 'Address or household',
    philsys: 'PhilSys number',
};

const STATE_LABEL: Record<FieldState, string> = {
    same: 'Same',
    close: 'Close',
    different: 'Different',
    blank: 'Blank on one record',
    not_compared: 'Not compared',
};

const LEVEL_LABEL: Record<Match['level'], string> = {
    same_id: 'Same PhilSys number',
    likely: 'Likely the same person',
    possible: 'Possibly the same person',
    unlikely: 'Probably two people',
};

const points = (value: number) =>
    Number.isInteger(value) ? value : value.toFixed(1);

/**
 * The arithmetic behind the percentage: one row per field, the points it earned and the total.
 * A field that is blank on either record is left out of the total.
 */
function MatchBreakdown({ match }: { match: Match }) {
    const compared = match.fields.filter((field) =>
        ['same', 'close', 'different'].includes(field.state),
    );
    const sameId = match.level === 'same_id';

    return (
        <details className="rounded-lg border bg-muted/30 text-xs">
            <summary className="tap cursor-pointer px-3 py-2 font-medium">
                How this score was worked out
            </summary>
            <div className="space-y-2 px-3 pb-3">
                <table className="w-full">
                    <thead className="sr-only">
                        <tr>
                            <th>Field</th>
                            <th>Result</th>
                            <th>Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        {match.fields.map((field) => {
                            const counted = compared.includes(field);

                            return (
                                <tr
                                    key={field.field}
                                    className="border-b border-border/60 last:border-0"
                                >
                                    <td className="py-1 pr-2 text-muted-foreground">
                                        {FIELD_LABEL[field.field] ??
                                            field.field}
                                    </td>
                                    <td
                                        className={cn(
                                            'py-1 pr-2',
                                            field.state === 'same' &&
                                                'text-success-text',
                                            field.state === 'close' &&
                                                'text-warning-text',
                                            !counted && 'text-muted-foreground',
                                        )}
                                    >
                                        {STATE_LABEL[field.state]}
                                        {field.state === 'close' &&
                                            field.similarity !== null &&
                                            ` (${Math.round(field.similarity * 100)}% alike)`}
                                        {field.field === 'address' &&
                                            field.state === 'not_compared' &&
                                            ', different barangays'}
                                    </td>
                                    <td className="py-1 text-right tabular-nums">
                                        {counted
                                            ? `${points(field.points)} of ${field.max}`
                                            : 'left out'}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
                <p className="text-pretty text-muted-foreground">
                    {sameId
                        ? 'Two records with one PhilSys number are counted as 100%, whatever the other fields say.'
                        : `${points(match.points)} of ${match.possible} points on the ${compared.length} fields compared, which is ${Math.round(match.score * 100)}%. Same gives full points, close gives half, different gives none.`}{' '}
                    A score of 80% or more means likely the same person, 70% to
                    79% means possibly. You make the final call.
                </p>
            </div>
        </details>
    );
}

type Person = Resident & { barangay?: { name: string } };

type Cluster = { alerts: AlertRow[]; people: Person[] };

/**
 * Alerts that share a resident are the same story (A matches B, B matches C),
 * so they are shown together. Groups follow the alerts' own order, and only
 * cover the alerts on the current page.
 */
function clusterAlerts(alerts: AlertRow[]): Cluster[] {
    const parent = new Map<number, number>();
    const find = (id: number): number => {
        const up = parent.get(id) ?? id;

        if (up === id) {
            return id;
        }

        const root = find(up);
        parent.set(id, root);

        return root;
    };

    alerts.forEach((alert) => {
        parent.set(find(alert.resident_id_1), find(alert.resident_id_2));
    });

    const groups = new Map<number, Cluster>();

    alerts.forEach((alert) => {
        const root = find(alert.resident_id_1);
        const group = groups.get(root) ?? { alerts: [], people: [] };

        group.alerts.push(alert);

        [alert.resident_one, alert.resident_two].forEach((person) => {
            if (
                person &&
                !group.people.some((known) => known.id === person.id)
            ) {
                group.people.push(person);
            }
        });

        groups.set(root, group);
    });

    return [...groups.values()];
}

/** Marks a value that differs from the record it is being compared with. */
function Field({
    label,
    value,
    differs,
}: {
    label: string;
    value: string;
    differs: boolean;
}) {
    return (
        <div>
            {label}:{' '}
            <span
                className={cn(
                    differs &&
                        'rounded bg-warning/25 px-1 font-medium text-foreground',
                )}
            >
                {value}
            </span>
        </div>
    );
}

function ResidentCard({
    resident,
    other,
    onKeep,
    canAct,
}: {
    resident?: Person;
    other?: Person;
    onKeep: () => void;
    canAct: boolean;
}) {
    const viewer = usePage().props.auth.user;

    if (!resident) {
        return (
            <div className="flex-1 rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                Record unavailable
            </div>
        );
    }

    const dob = resident.date_of_birth?.substring(0, 10) ?? 'Not recorded';
    const philsys = resident.philsys_card_no ?? 'None';
    const barangay = resident.barangay?.name ?? 'None';
    const nameDiffers = !!other && other.full_name !== resident.full_name;

    // A record from another barangay cannot be opened (the server answers 403), so it is not offered as a link.
    const canOpen =
        viewer?.role === 'super_admin' ||
        (viewer?.barangay_id != null &&
            viewer.barangay_id === resident.barangay_id);

    return (
        <div className="flex-1 rounded-lg border p-3">
            <div className="flex items-center justify-between">
                {canOpen ? (
                    <Link
                        href={`/residents/${resident.id}`}
                        className={cn(
                            'tap font-medium hover:underline',
                            nameDiffers && 'rounded bg-warning/25 px-1',
                        )}
                    >
                        {resident.full_name}
                    </Link>
                ) : (
                    <span
                        className={cn(
                            'font-medium',
                            nameDiffers && 'rounded bg-warning/25 px-1',
                        )}
                        title={`This record belongs to ${barangay}. Only their barangay can open it.`}
                    >
                        {resident.full_name}
                    </span>
                )}
                {!resident.is_active && (
                    <Badge variant="outline">Inactive</Badge>
                )}
            </div>
            <dl className="mt-2 space-y-1 text-xs text-muted-foreground">
                <Field
                    label="DOB"
                    value={dob}
                    differs={
                        !!other &&
                        (other.date_of_birth?.substring(0, 10) ??
                            'Not recorded') !== dob
                    }
                />
                <Field
                    label="PhilSys"
                    value={philsys}
                    differs={
                        !!other && (other.philsys_card_no ?? 'None') !== philsys
                    }
                />
                <Field
                    label="Barangay"
                    value={barangay}
                    differs={
                        !!other && (other.barangay?.name ?? 'None') !== barangay
                    }
                />
            </dl>
            {canAct && (
                <Button
                    variant="outline"
                    size="sm"
                    className="mt-3 w-full"
                    onClick={onKeep}
                >
                    Keep this record
                </Button>
            )}
        </div>
    );
}

export default function DuplicateAlertsIndex({
    alerts,
    counts,
    filters,
}: Props) {
    const viewer = usePage().props.auth.user;
    const role = viewer?.role;

    // Keeping one record deactivates the other, which only the admin of that other record's barangay may do.
    const canKeep = (other?: Person) =>
        role === 'barangay_admin' &&
        other !== undefined &&
        other.barangay_id === viewer?.barangay_id;

    const setStatus = (status: string) => {
        router.get(
            '/duplicate-alerts',
            { status },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resolve = (alert: AlertRow, keepResidentId: number) => {
        void confirmDialog({
            title: 'Keep this record?',
            description: 'The other record will be deactivated as a duplicate.',
            confirmLabel: 'Keep this record',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `/duplicate-alerts/${alert.id}/resolve`,
                    { keep_resident_id: keepResidentId },
                    { preserveScroll: true },
                ),
        );
    };

    const dismiss = (alert: AlertRow) => {
        void confirmDialog({
            title: 'Dismiss this alert?',
            description: 'This says the two records are different people.',
            confirmLabel: 'Dismiss alert',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `/duplicate-alerts/${alert.id}/dismiss`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    const isPending =
        filters.status === 'pending' || filters.status === 'escalated';

    const [escalating, setEscalating] = useState<AlertRow | null>(null);
    const [note, setNote] = useState('');
    const [sending, setSending] = useState(false);

    const openEscalate = (alert: AlertRow) => {
        setNote('');
        setEscalating(alert);
    };

    const sendEscalation = () => {
        if (!escalating) {
            return;
        }

        router.post(
            `/duplicate-alerts/${escalating.id}/escalate`,
            { note: note.trim() || null },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => {
                    setSending(false);
                    setEscalating(null);
                },
            },
        );
    };

    const tabs: { key: string; label: string; count: number }[] = [
        { key: 'pending', label: 'Pending', count: counts.pending },
        { key: 'escalated', label: 'Escalated', count: counts.escalated },
        { key: 'resolved', label: 'Resolved', count: counts.resolved },
        { key: 'dismissed', label: 'Dismissed', count: counts.dismissed },
    ];

    return (
        <>
            <Head title="Duplicate Alerts" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Duplicate &amp; Transfer Alerts
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Review potential duplicate records and cross-barangay
                        transfers detected by the system.
                    </p>
                </div>

                <div className="flex flex-wrap gap-2">
                    {tabs.map((tab) => (
                        <Button
                            key={tab.key}
                            variant={
                                filters.status === tab.key
                                    ? 'default'
                                    : 'outline'
                            }
                            size="sm"
                            onClick={() => setStatus(tab.key)}
                        >
                            {tab.label}
                            <Badge variant="secondary" className="ml-1">
                                {tab.count}
                            </Badge>
                        </Button>
                    ))}
                </div>

                {alerts.data.length === 0 && (
                    <Card>
                        <CardContent className="py-12 text-center text-muted-foreground">
                            No {filters.status} alerts. You are all caught up.
                        </CardContent>
                    </Card>
                )}

                <div className="space-y-4">
                    {clusterAlerts(alerts.data).map((cluster) => (
                        <div
                            key={cluster.alerts[0].id}
                            className={cn(
                                'space-y-3',
                                cluster.alerts.length > 1 &&
                                    'rounded-xl border border-warning/40 bg-warning/5 p-3',
                            )}
                        >
                            {cluster.alerts.length > 1 && (
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 px-1 text-sm">
                                    <span className="flex items-center gap-1.5 font-medium">
                                        <Users
                                            className="size-4 text-amber-500"
                                            aria-hidden="true"
                                        />
                                        {cluster.people.length} records may be
                                        the same person
                                    </span>
                                    <span className="text-muted-foreground">
                                        {cluster.people
                                            .map((person) => person.full_name)
                                            .join(' · ')}
                                    </span>
                                </div>
                            )}
                            {cluster.alerts.map((alert) => {
                                const isTransfer =
                                    alert.match_basis ===
                                    'cross_barangay_transfer';
                                const isEscalated = alert.escalated_at !== null;
                                const canReview =
                                    role !== 'super_admin' &&
                                    !(isEscalated && role === 'bhw');

                                return (
                                    <Card key={alert.id}>
                                        <CardContent className="space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex items-center gap-2 text-sm font-medium">
                                                    {isTransfer ? (
                                                        <ArrowLeftRight className="size-4 text-blue-500" />
                                                    ) : (
                                                        <Copy className="size-4 text-amber-500" />
                                                    )}
                                                    {MATCH_LABEL[
                                                        alert.match_basis
                                                    ] ?? alert.match_basis}
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    {isEscalated &&
                                                        isPending && (
                                                            <Badge variant="outline">
                                                                Escalated to
                                                                admin
                                                            </Badge>
                                                        )}
                                                    <Badge
                                                        variant={
                                                            isTransfer
                                                                ? 'default'
                                                                : 'destructive'
                                                        }
                                                    >
                                                        {Math.round(
                                                            (alert.match
                                                                ?.score ??
                                                                alert.similarity_score) *
                                                                100,
                                                        )}
                                                        % match
                                                    </Badge>
                                                </div>
                                            </div>

                                            {alert.match && (
                                                <p className="text-xs text-muted-foreground">
                                                    {
                                                        LEVEL_LABEL[
                                                            alert.match.level
                                                        ]
                                                    }
                                                    .
                                                </p>
                                            )}

                                            {isEscalated && isPending && (
                                                <p className="text-xs text-muted-foreground">
                                                    Escalated by{' '}
                                                    {alert.escalator?.name ??
                                                        'a BHW'}
                                                    {alert.escalation_note
                                                        ? `: "${alert.escalation_note}"`
                                                        : '.'}
                                                    {role === 'bhw' &&
                                                        ' Waiting for the barangay admin to review.'}
                                                </p>
                                            )}

                                            <div className="flex flex-col gap-3 md:flex-row md:items-stretch">
                                                <ResidentCard
                                                    resident={
                                                        alert.resident_one
                                                    }
                                                    other={alert.resident_two}
                                                    canAct={
                                                        isPending &&
                                                        canReview &&
                                                        canKeep(
                                                            alert.resident_two,
                                                        )
                                                    }
                                                    onKeep={() =>
                                                        resolve(
                                                            alert,
                                                            alert.resident_id_1,
                                                        )
                                                    }
                                                />
                                                <div className="flex items-center justify-center text-xs font-medium text-muted-foreground">
                                                    VS
                                                </div>
                                                <ResidentCard
                                                    resident={
                                                        alert.resident_two
                                                    }
                                                    other={alert.resident_one}
                                                    canAct={
                                                        isPending &&
                                                        canReview &&
                                                        canKeep(
                                                            alert.resident_one,
                                                        )
                                                    }
                                                    onKeep={() =>
                                                        resolve(
                                                            alert,
                                                            alert.resident_id_2,
                                                        )
                                                    }
                                                />
                                            </div>

                                            {alert.match && (
                                                <MatchBreakdown
                                                    match={alert.match}
                                                />
                                            )}

                                            {isPending &&
                                                role === 'bhw' &&
                                                !isEscalated && (
                                                    <p className="text-xs text-muted-foreground">
                                                        Deactivating a duplicate
                                                        record is for the
                                                        barangay admin. Escalate
                                                        it if these are the same
                                                        person.
                                                    </p>
                                                )}

                                            {isPending && canReview && (
                                                <div className="flex flex-wrap justify-end gap-2">
                                                    {(role === 'bhw' ||
                                                        isTransfer) &&
                                                        !isEscalated && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() =>
                                                                    openEscalate(
                                                                        alert,
                                                                    )
                                                                }
                                                            >
                                                                {isTransfer
                                                                    ? 'Ask the other barangay'
                                                                    : 'Escalate to admin'}
                                                            </Button>
                                                        )}
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            dismiss(alert)
                                                        }
                                                    >
                                                        Not a duplicate
                                                    </Button>
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                    ))}
                </div>

                <DataPagination meta={alerts} />
            </div>

            <Dialog
                open={escalating !== null}
                onOpenChange={(open) =>
                    !open && !sending && setEscalating(null)
                }
            >
                <DialogContent
                    bottomSheetOnPhone
                    // On a touch screen, focusing the note box would raise the keyboard in the middle of the slide.
                    onOpenAutoFocus={(event) =>
                        window.matchMedia('(pointer: coarse)').matches &&
                        event.preventDefault()
                    }
                >
                    <DialogHeader>
                        <DialogTitle>
                            {escalating?.match_basis ===
                            'cross_barangay_transfer'
                                ? 'Ask the other barangay to confirm'
                                : 'Escalate to the barangay admin'}
                        </DialogTitle>
                        <DialogDescription>
                            {escalating?.match_basis ===
                            'cross_barangay_transfer'
                                ? 'The admins of both barangays will be notified. Each barangay can deactivate only its own record.'
                                : 'The admin will be notified to review this case.'}{' '}
                            Add anything that helps them decide, such as who you
                            spoke to.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="escalation-note">Note (optional)</Label>
                        <textarea
                            id="escalation-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            maxLength={1000}
                            rows={4}
                            placeholder="For example: the resident says they moved from Barangay 22 last month."
                            className="w-full resize-none rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setEscalating(null)}
                            disabled={sending}
                        >
                            Cancel
                        </Button>
                        <Button onClick={sendEscalation} disabled={sending}>
                            {sending ? 'Sending...' : 'Escalate'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

DuplicateAlertsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Duplicate Alerts', href: '/duplicate-alerts' },
    ],
};
