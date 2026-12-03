import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Clock, FileText, PackageCheck, Phone, X } from 'lucide-react';
import { useState } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import InputError from '@/components/input-error';
import { DOCUMENT_TONE, StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useRelativeDate } from '@/hooks/use-relative-date';
import { formatResidentId } from '@/lib/resident-id';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Paginated } from '@/types';

type Request = {
    id: number;
    reference_no: string;
    type: string;
    purpose: string;
    status: string;
    remarks: string | null;
    created_at: string;
    ready_at: string | null;
    released_at: string | null;
    resident: {
        id: number;
        resident_id: string | null;
        first_name: string;
        middle_name: string | null;
        last_name: string;
        suffix: string | null;
        full_name: string;
        contact_number: string | null;
    } | null;
    handled_by: { id: number; name: string } | null;
};

const FILTERS = [
    { key: 'pending', label: 'To prepare' },
    { key: 'ready', label: 'Ready for pickup' },
    { key: 'released', label: 'Released' },
    { key: 'rejected', label: 'Not approved' },
    { key: 'unclaimed', label: 'Not claimed' },
    { key: 'all', label: 'All' },
];

const STATUS_LABEL: Record<string, string> = {
    pending: 'To prepare',
    ready: 'Ready for pickup',
    released: 'Released',
    rejected: 'Not approved',
    unclaimed: 'Not claimed',
};

const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * Whole days a request has waited for its next step: being prepared since it was sent, or
 * waiting at the hall since it was marked ready. Null when nothing is waiting on anyone.
 */
function daysWaiting(request: Request): number | null {
    const since =
        request.status === 'pending'
            ? request.created_at
            : request.status === 'ready'
              ? request.ready_at
              : null;

    return since ? Math.floor((Date.now() - Date.parse(since)) / DAY_MS) : null;
}

function RequestCard({
    request,
    typeLabel,
    followUpDays,
}: {
    request: Request;
    typeLabel: string;
    followUpDays: number;
}) {
    const waited = daysWaiting(request);
    const overdue = waited !== null && waited >= followUpDays;
    const [rejecting, setRejecting] = useState(false);
    // Marking ready notifies the resident at once, so it is a second step with an optional note
    // (fee, pickup time) instead of a single tap.
    const [readying, setReadying] = useState(false);
    const form = useForm({ action: '', remarks: '' });
    const readyForm = useForm({ action: 'ready', remarks: '' });
    const formatDate = useRelativeDate();

    const markReady = (event: React.FormEvent) => {
        event.preventDefault();
        readyForm.patch(`/document-requests/${request.id}`, {
            preserveScroll: true,
            onSuccess: () => setReadying(false),
        });
    };

    const release = () => {
        void confirmDialog({
            title: 'Mark this certificate as released?',
            description:
                'Only do this once the resident has picked it up. It cannot be undone.',
            confirmLabel: 'Mark released',
        }).then(
            (ok) =>
                ok &&
                router.patch(
                    `/document-requests/${request.id}`,
                    { action: 'released' },
                    { preserveScroll: true },
                ),
        );
    };

    const reject = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, action: 'rejected' }));
        form.patch(`/document-requests/${request.id}`, {
            preserveScroll: true,
            onSuccess: () => setRejecting(false),
        });
    };

    return (
        <Card className="py-0">
            <CardContent className="space-y-3 py-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                        <p className="font-semibold">{typeLabel}</p>
                        <p className="text-sm">
                            {request.resident ? (
                                <Link
                                    href={`/residents/${request.resident.id}`}
                                    className="tap font-medium underline-offset-4 hover:underline"
                                >
                                    {request.resident.full_name}
                                </Link>
                            ) : (
                                'Removed resident'
                            )}
                            {request.resident?.resident_id && (
                                <span className="ml-2 font-mono text-xs text-muted-foreground">
                                    {formatResidentId(
                                        request.resident.resident_id,
                                    )}
                                </span>
                            )}
                        </p>
                    </div>
                    <StatusPill
                        tone={DOCUMENT_TONE[request.status] ?? 'waiting'}
                    >
                        {STATUS_LABEL[request.status] ?? request.status}
                    </StatusPill>
                </div>

                {overdue && (
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-warning/10 px-3 py-2 text-sm">
                        <span className="flex items-center gap-1.5 font-medium">
                            <Clock className="size-4" aria-hidden="true" />
                            {request.status === 'pending'
                                ? `Waiting ${waited} days to be prepared`
                                : `Ready ${waited} days, not picked up yet`}
                        </span>
                        {request.resident?.contact_number && (
                            <a
                                href={`tel:${request.resident.contact_number}`}
                                className="tap flex items-center gap-1.5 font-medium text-primary underline-offset-4 hover:underline"
                            >
                                <Phone className="size-4" aria-hidden="true" />
                                Call {request.resident.contact_number}
                            </a>
                        )}
                    </div>
                )}

                <p className="text-sm">
                    <span className="text-muted-foreground">Purpose:</span>{' '}
                    {request.purpose}
                </p>
                {request.remarks && (
                    <p className="rounded-md bg-muted px-3 py-2 text-sm">
                        {request.remarks}
                    </p>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <p className="mr-auto text-xs text-muted-foreground">
                        <span className="font-mono">
                            {request.reference_no}
                        </span>{' '}
                        · sent {formatDate(request.created_at)}
                        {request.released_at &&
                            ` · released ${formatDate(request.released_at)}`}
                        {request.handled_by &&
                            ` · by ${request.handled_by.name}`}
                    </p>
                    {request.status === 'pending' &&
                        !readying &&
                        !rejecting && (
                            <Button size="sm" onClick={() => setReadying(true)}>
                                <Check className="size-4" /> Mark ready for
                                pickup
                            </Button>
                        )}
                    {(request.status === 'ready' ||
                        request.status === 'unclaimed') &&
                        !rejecting && (
                            <Button size="sm" onClick={release}>
                                <PackageCheck className="size-4" /> Mark
                                released
                            </Button>
                        )}
                    {(request.status === 'pending' ||
                        request.status === 'ready') &&
                        !rejecting &&
                        !readying && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => setRejecting(true)}
                            >
                                <X className="size-4" /> Decline
                            </Button>
                        )}
                </div>

                {readying && (
                    <form
                        onSubmit={markReady}
                        className="space-y-2 rounded-md border p-3"
                    >
                        <label
                            htmlFor={`ready-note-${request.id}`}
                            className="text-sm font-medium"
                        >
                            Note for the resident (optional)
                        </label>
                        <p
                            id={`ready-note-hint-${request.id}`}
                            className="text-xs text-muted-foreground"
                        >
                            For example the fee or when to pick it up. The
                            resident is notified as soon as you confirm.
                        </p>
                        <textarea
                            id={`ready-note-${request.id}`}
                            aria-describedby={`ready-note-hint-${request.id}`}
                            rows={2}
                            maxLength={500}
                            placeholder="e.g. Fee is P50. Pick up after 1 PM."
                            value={readyForm.data.remarks}
                            onChange={(event) =>
                                readyForm.setData('remarks', event.target.value)
                            }
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError message={readyForm.errors.remarks} />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                disabled={readyForm.processing}
                            >
                                <Check className="size-4" /> Mark ready and
                                notify resident
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                    setReadying(false);
                                    readyForm.reset();
                                }}
                            >
                                Not yet
                            </Button>
                        </div>
                    </form>
                )}

                {rejecting && (
                    <form
                        onSubmit={reject}
                        className="space-y-2 rounded-md border p-3"
                    >
                        <label
                            htmlFor={`remarks-${request.id}`}
                            className="text-sm font-medium"
                        >
                            Reason (the resident will see this)
                        </label>
                        <textarea
                            id={`remarks-${request.id}`}
                            rows={2}
                            value={form.data.remarks}
                            onChange={(event) =>
                                form.setData('remarks', event.target.value)
                            }
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError message={form.errors.remarks} />
                        <div className="flex gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                Decline request
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => setRejecting(false)}
                            >
                                Keep it
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

export default function DocumentRequests({
    requests,
    status,
    counts,
    typeLabels,
    followUpDays,
}: {
    requests: Paginated<Request>;
    status: string;
    counts: Record<string, number>;
    typeLabels: Record<string, string>;
    followUpDays: number;
}) {
    return (
        <>
            <Head title="Certificate Requests" />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Certificate Requests
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Residents request certificates online. Prepare and sign
                        the paper, mark it ready so they are notified, and mark
                        it released once picked up.
                    </p>
                </div>

                <nav
                    aria-label="Filter by status"
                    className="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
                >
                    {FILTERS.map((filter) => (
                        <Link
                            key={filter.key}
                            href={`/document-requests?status=${filter.key}`}
                            preserveScroll
                            aria-current={
                                status === filter.key ? 'page' : undefined
                            }
                            className={cn(
                                'flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                status === filter.key
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {filter.label}
                            {filter.key !== 'all' &&
                                (counts[filter.key] ?? 0) > 0 && (
                                    <span className="rounded-full bg-primary/10 px-1.5 text-xs text-primary tabular-nums">
                                        {counts[filter.key]}
                                    </span>
                                )}
                        </Link>
                    ))}
                </nav>

                {requests.data.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {status === 'pending' || status === 'ready'
                            ? 'Oldest first, so whoever has waited longest is served first.'
                            : 'Most recent first.'}
                    </p>
                )}

                {requests.data.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-muted-foreground">
                            <FileText className="size-8" aria-hidden="true" />
                            Nothing here.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-2">
                        {requests.data.map((request) => (
                            <RequestCard
                                key={request.id}
                                request={request}
                                typeLabel={
                                    typeLabels[request.type] ?? request.type
                                }
                                followUpDays={followUpDays}
                            />
                        ))}
                    </div>
                )}

                <DataPagination meta={requests} />
            </div>
        </>
    );
}

DocumentRequests.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Certificate Requests', href: '/document-requests' },
    ],
};
