import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgeCheck, Search, UserPlus, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEventHandler } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import InputError from '@/components/input-error';
import { ResidentPicker } from '@/components/resident-picker';
import { SectorBadge } from '@/components/sector-badges';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { humanize } from '@/lib/humanize';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Paginated } from '@/types';

type SectorSummary = {
    code: string;
    sector_name: string;
    short_name: string;
    verified_count: number;
    pending_count: number;
};

type Row = {
    id: number;
    full_name: string;
    resident_id: string | null;
    age: number | null;
    sex: string | null;
    household_number: string | null;
    barangay: string | null;
    reasons: string[];
    verified_at: string | null;
    verified_by: string | null;
};

type Status = 'verified' | 'pending';

/** Adds a resident by hand, with the one extra detail a sector needs (pregnancy: the month). */
function AddResidentForm({
    sector,
    onDone,
}: {
    sector: { code: string; short_name: string; how_to_add: string };
    onDone: () => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        resident_id: '',
        expected_month: '',
    });
    const pregnant = sector.code === 'PREGNANT';

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(`/sector-lists/${sector.code.toLowerCase()}/residents`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onDone();
            },
        });
    };

    return (
        <Card>
            <CardContent className="space-y-4 py-5">
                <div>
                    <p className="font-medium">
                        Add a {sector.short_name} Beneficiary
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {sector.how_to_add}
                    </p>
                </div>
                <form
                    onSubmit={submit}
                    className="grid gap-4 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end"
                >
                    <div className="min-w-0">
                        <Label className="mb-1.5 block">Resident</Label>
                        <ResidentPicker
                            value={data.resident_id}
                            initial={[]}
                            onChange={(id) => setData('resident_id', id)}
                            sex={pregnant ? 'female' : undefined}
                            placeholder="Type a name or resident ID"
                            label="Resident to add"
                        />
                        <InputError
                            message={errors.resident_id}
                            className="mt-1"
                        />
                    </div>
                    {pregnant ? (
                        <div>
                            <Label
                                htmlFor="expected_month"
                                className="mb-1.5 block"
                            >
                                Expected month of delivery
                            </Label>
                            <Input
                                id="expected_month"
                                type="month"
                                value={data.expected_month}
                                onChange={(event) =>
                                    setData(
                                        'expected_month',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={errors.expected_month}
                                className="mt-1"
                            />
                        </div>
                    ) : (
                        <div className="hidden md:block" />
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="submit"
                            disabled={processing || data.resident_id === ''}
                        >
                            Add to list
                        </Button>
                        <Button type="button" variant="ghost" onClick={onDone}>
                            Cancel
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

export default function SectorLists({
    sectors,
    sector,
    residents,
    status,
    filters,
    canManage,
}: {
    sectors: SectorSummary[];
    sector: {
        code: string;
        sector_name: string;
        short_name: string;
        description: string | null;
        how_to_add: string;
    };
    residents: Paginated<Row>;
    status: Status;
    filters: { search: string };
    canManage: boolean;
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [adding, setAdding] = useState(false);
    const base = `/sector-lists/${sector.code.toLowerCase()}`;

    const visit = (next: { status?: Status; search?: string }) => {
        const params = Object.fromEntries(
            Object.entries({ status, search: filters.search, ...next }).filter(
                ([key, value]) =>
                    value && !(key === 'status' && value === 'verified'),
            ),
        );
        router.get(base, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // Search as the person types, without a request on every key.
    useEffect(() => {
        const handler = setTimeout(() => {
            if (search !== (filters.search ?? '')) {
                visit({ search });
            }
        }, 350);

        return () => clearTimeout(handler);
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    const verify = (row: Row) => {
        void confirmDialog({
            title: `Verify ${row.full_name}?`,
            description: `Only verify after checking their proof. They become a ${sector.short_name} Beneficiary, and programs and announcements for this sector will include them.`,
            confirmLabel: 'Verify',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `${base}/residents/${row.id}/verify`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    const remove = (row: Row) => {
        void confirmDialog({
            title: `Remove ${row.full_name} from the list?`,
            description:
                'They go back to awaiting verification while they still meet the rules, and stop counting for this sector until someone verifies them again.',
            confirmLabel: 'Remove',
            destructive: true,
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `${base}/residents/${row.id}/unverify`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    const current = sectors.find((item) => item.code === sector.code);
    const showBarangay = residents.data.some((row) => row.barangay);

    return (
        <>
            <Head title={`${sector.short_name} list`} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Sector Lists
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Residents the system found eligible wait here until
                            you verify them. Only verified beneficiaries count
                            for programs, announcements and reports.
                        </p>
                    </div>
                    {canManage && !adding && (
                        <Button onClick={() => setAdding(true)}>
                            <UserPlus className="size-4" /> Add resident
                        </Button>
                    )}
                </div>

                {/* One tab per sector, scrolling sideways on narrow phones. */}
                <nav
                    className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1"
                    aria-label="Sectors"
                >
                    {sectors.map((item) => {
                        const active = item.code === sector.code;

                        return (
                            <Link
                                key={item.code}
                                href={`/sector-lists/${item.code.toLowerCase()}`}
                                preserveScroll
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-medium transition-colors',
                                    active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'bg-card hover:bg-accent',
                                )}
                            >
                                {item.short_name}
                                <span
                                    className={cn(
                                        'rounded-full px-1.5 text-xs',
                                        active
                                            ? 'bg-primary-foreground/10'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {item.verified_count}
                                </span>
                                {item.pending_count > 0 && (
                                    <span
                                        className="rounded-full bg-warning px-1.5 text-xs text-warning-foreground"
                                        title={`${item.pending_count} awaiting verification`}
                                    >
                                        +{item.pending_count}
                                    </span>
                                )}
                            </Link>
                        );
                    })}
                </nav>

                {adding && (
                    <AddResidentForm
                        key={sector.code}
                        sector={sector}
                        onDone={() => setAdding(false)}
                    />
                )}

                <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div
                        className="inline-flex w-fit rounded-lg border p-0.5"
                        role="group"
                        aria-label="Which residents to show"
                    >
                        {(
                            [
                                [
                                    'verified',
                                    `${sector.short_name} Beneficiaries`,
                                    current?.verified_count ?? 0,
                                ],
                                [
                                    'pending',
                                    'Awaiting verification',
                                    current?.pending_count ?? 0,
                                ],
                            ] as const
                        ).map(([value, label, count]) => (
                            <button
                                key={value}
                                type="button"
                                onClick={() => visit({ status: value })}
                                aria-pressed={status === value}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                    status === value
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label} ({count})
                            </button>
                        ))}
                    </div>
                    <div className="relative md:w-72">
                        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Search name or resident ID"
                            aria-label="Search this list"
                            className="pr-8 pl-8"
                        />
                        {search !== '' && (
                            <button
                                type="button"
                                onClick={() => setSearch('')}
                                className="absolute top-1/2 right-1.5 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                                aria-label="Clear search"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </div>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Resident</TableHead>
                                {showBarangay && (
                                    <TableHead>Barangay</TableHead>
                                )}
                                <TableHead>Why eligible</TableHead>
                                <TableHead>
                                    {status === 'verified' ? 'Verified' : 'Tag'}
                                </TableHead>
                                {canManage && (
                                    <TableHead className="text-right">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {residents.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-10 text-center text-muted-foreground"
                                    >
                                        {filters.search
                                            ? 'No one on this list matches that search.'
                                            : status === 'verified'
                                              ? `No ${sector.short_name} Beneficiaries yet.`
                                              : `No one is waiting for ${sector.short_name} verification.`}
                                    </TableCell>
                                </TableRow>
                            )}
                            {residents.data.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell>
                                        <Link
                                            href={`/residents/${row.id}`}
                                            className="tap font-medium hover:underline"
                                        >
                                            {row.full_name}
                                        </Link>
                                        <p className="text-xs text-muted-foreground">
                                            {[
                                                row.resident_id,
                                                row.age !== null
                                                    ? `${row.age} years old`
                                                    : null,
                                                row.sex
                                                    ? humanize(row.sex)
                                                    : null,
                                                row.household_number
                                                    ? `Household ${row.household_number}`
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </TableCell>
                                    {showBarangay && (
                                        <TableCell className="text-muted-foreground">
                                            {row.barangay}
                                        </TableCell>
                                    )}
                                    <TableCell className="max-w-xs text-xs text-muted-foreground">
                                        {row.reasons.join(' · ') ||
                                            'Assigned by the barangay.'}
                                    </TableCell>
                                    <TableCell>
                                        {status === 'verified' ? (
                                            <div className="space-y-0.5">
                                                <SectorBadge
                                                    code={sector.code}
                                                    label={`${sector.short_name} Beneficiary`}
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        row.verified_at,
                                                        row.verified_by,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(', by ')}
                                                </p>
                                            </div>
                                        ) : (
                                            <SectorBadge
                                                code={sector.code}
                                                label={`Eligible ${sector.short_name}`}
                                                pending
                                            />
                                        )}
                                    </TableCell>
                                    {canManage && (
                                        <TableCell className="text-right">
                                            {status === 'verified' ? (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => remove(row)}
                                                >
                                                    Remove
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    onClick={() => verify(row)}
                                                >
                                                    <BadgeCheck className="size-4" />
                                                    Verify
                                                </Button>
                                            )}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <DataPagination meta={residents} />
            </div>
        </>
    );
}

SectorLists.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Sector Lists', href: '/sector-lists' },
    ],
};
