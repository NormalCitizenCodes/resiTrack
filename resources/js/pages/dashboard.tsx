import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Home, Users } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { BarangayHeatmap } from '@/components/barangay-heatmap';
import { AgePyramid, SectorBars } from '@/components/demographic-charts';
import type {
    AgeBracket,
    Compound,
    SectorCount,
} from '@/components/demographic-charts';
import { GettingStarted } from '@/components/getting-started';
import type { Onboarding } from '@/components/getting-started';
import {
    RegistrationBars,
    registrationNote,
} from '@/components/registration-bars';
import type { RegistrationMonth } from '@/components/registration-bars';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Stats = {
    total_residents: number;
    total_households: number;
    pending_duplicates: number;
    registrations: RegistrationMonth[];
    household_facts: {
        average_size: number | null;
        fourps: number;
        no_purok: number;
    };
    age_distribution: AgeBracket[];
    sector_counts: SectorCount[];
    compound: Compound;
};

function StatCard({
    label,
    value,
    icon: Icon,
    href,
    note,
    aside,
}: {
    label: string;
    value: number;
    icon: typeof Users;
    href?: string;
    /** One line under the number. */
    note?: string;
    /** Detail that fills the right side of the card. */
    aside?: ReactNode;
}) {
    const body = (
        <Card
            className={cn(
                'h-full',
                href && 'transition-colors hover:border-primary/50',
            )}
        >
            <CardContent className="flex flex-wrap items-center justify-between gap-x-8 gap-y-4">
                <div className="min-w-0">
                    <p className="flex items-center gap-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        <Icon className="size-4 shrink-0" aria-hidden="true" />
                        {label}
                    </p>
                    <p className="mt-2 text-3xl font-bold tracking-tight tabular-nums">
                        {value.toLocaleString('en-US')}
                    </p>
                    {note && (
                        <p className="mt-1 max-w-64 text-xs text-pretty text-muted-foreground">
                            {note}
                        </p>
                    )}
                </div>
                {aside}
            </CardContent>
        </Card>
    );

    return href ? (
        <Link
            href={href}
            className="rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            {body}
        </Link>
    ) : (
        body
    );
}

type BarangaySummary = {
    id: number;
    name: string;
    residents: number;
    households: number;
    pending_duplicates: number;
    sector_counts: SectorCount[];
};

type AttentionItem = {
    key: string;
    label: string;
    count: number;
    oldest_days: number | null;
    href: string;
};

function oldestWait(days: number): string {
    return days === 0 ? 'today' : days === 1 ? '1 day' : `${days} days`;
}

/** The right-hand side of the Total Households card: the few facts that say how complete the records are. */
function HouseholdFacts({ facts }: { facts: Stats['household_facts'] }) {
    const rows: { value: string; label: string }[] = [];

    if (facts.average_size !== null) {
        rows.push({
            value: facts.average_size.toLocaleString('en-US'),
            label: 'people per household',
        });
    }

    rows.push({
        value: facts.fourps.toLocaleString('en-US'),
        label: facts.fourps === 1 ? '4Ps household' : '4Ps households',
    });

    if (facts.no_purok > 0) {
        rows.push({
            value: facts.no_purok.toLocaleString('en-US'),
            label: 'without a purok recorded',
        });
    }

    return (
        <dl className="w-full max-w-72 space-y-1.5 text-sm">
            {rows.map((row) => (
                <div key={row.label} className="flex items-baseline gap-2">
                    <dt className="w-10 text-right font-semibold tabular-nums">
                        {row.value}
                    </dt>
                    <dd className="text-muted-foreground">{row.label}</dd>
                </div>
            ))}
        </dl>
    );
}

/** What is waiting on this staff member. Empty counts stay quiet; anything waiting is loud. */
function NeedsAttention({ items }: { items: AttentionItem[] }) {
    const waiting = items.reduce((sum, item) => sum + item.count, 0);

    return (
        <section aria-labelledby="needs-attention" className="space-y-2">
            <div className="flex items-baseline justify-between gap-2">
                <h2
                    id="needs-attention"
                    className="text-sm font-semibold tracking-tight"
                >
                    Needs attention
                </h2>
                {waiting === 0 && (
                    <span className="flex items-center gap-1.5 text-sm text-success-text">
                        <CheckCircle2 className="size-4" aria-hidden="true" />
                        You are all caught up
                    </span>
                )}
            </div>
            <div className="grid grid-cols-[repeat(auto-fit,minmax(15rem,1fr))] gap-3">
                {items.map((item) => (
                    <Link
                        key={item.key}
                        href={item.href}
                        className={cn(
                            'group flex items-center justify-between gap-3 rounded-lg border p-4 transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                            item.count > 0
                                ? 'border-warning/50 bg-warning/10 hover:bg-warning/15'
                                : 'bg-card hover:border-primary/50',
                        )}
                    >
                        <div>
                            <p
                                className={cn(
                                    'text-3xl font-bold tracking-tight tabular-nums',
                                    item.count === 0 && 'text-muted-foreground',
                                )}
                            >
                                {item.count.toLocaleString()}
                            </p>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {item.label}
                            </p>
                        </div>
                        {item.oldest_days !== null && (
                            <p className="ml-auto shrink-0 text-right text-xs leading-tight whitespace-nowrap text-muted-foreground">
                                Oldest waiting
                                <span className="mt-0.5 block text-sm font-semibold text-warning-text">
                                    {oldestWait(item.oldest_days)}
                                </span>
                            </p>
                        )}
                        <ArrowRight
                            className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                ))}
            </div>
        </section>
    );
}

/* Placeholders shown while the counts and charts load, shaped like what replaces them. */

function AttentionSkeleton() {
    return (
        <section aria-busy="true" className="skeleton-appear space-y-2">
            <h2 className="text-sm font-semibold tracking-tight">
                Needs attention
            </h2>
            <div className="grid grid-cols-[repeat(auto-fit,minmax(15rem,1fr))] gap-3">
                {[0, 1, 2, 3].map((i) => (
                    <div key={i} className="rounded-lg border bg-card p-4">
                        <Skeleton className="h-8 w-12" />
                        <Skeleton className="mt-2 h-3.5 w-40" />
                    </div>
                ))}
            </div>
        </section>
    );
}

function StatCardsSkeleton() {
    return (
        <div
            aria-busy="true"
            className="skeleton-appear grid gap-4 md:grid-cols-2"
        >
            {/* Residents: the count, a note and six monthly bars. */}
            <Card className="h-full">
                <CardContent>
                    <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        Total Residents
                    </p>
                    <Skeleton className="mt-3 h-8 w-20" />
                    <Skeleton className="mt-2 h-3 w-56" />
                    <div className="mt-6 flex h-16 items-end gap-5 pl-2">
                        {[25, 25, 35, 55, 62, 35].map((h, i) => (
                            <Skeleton
                                key={i}
                                className="w-6"
                                style={{ height: `${h}%` }}
                            />
                        ))}
                    </div>
                </CardContent>
            </Card>
            {/* Households: the count beside a few short facts. */}
            <Card className="h-full">
                <CardContent className="flex flex-wrap items-start justify-between gap-x-8 gap-y-4">
                    <div>
                        <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                            Total Households
                        </p>
                        <Skeleton className="mt-3 h-8 w-20" />
                    </div>
                    <div className="w-full max-w-72 space-y-2.5">
                        <Skeleton className="h-3.5 w-44" />
                        <Skeleton className="h-3.5 w-36" />
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}

function ChartsSkeleton() {
    return (
        <div
            aria-busy="true"
            className="skeleton-appear grid gap-4 md:grid-cols-2"
        >
            {['Age and Sex', 'Vulnerable Sectors'].map((title) => (
                <Card key={title}>
                    <CardHeader>
                        <CardTitle>{title}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {[85, 70, 95, 60, 45].map((w, i) => (
                            <div key={i} className="flex items-center gap-3">
                                <Skeleton className="h-3 w-14 shrink-0" />
                                <Skeleton
                                    className="h-4"
                                    style={{ width: `${w}%` }}
                                />
                            </div>
                        ))}
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}

function BarangaysSkeleton() {
    return (
        <Card aria-busy="true" className="skeleton-appear">
            <CardHeader>
                <CardTitle className="text-base">By Barangay</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 lg:grid-cols-[3fr_2fr]">
                <Skeleton className="h-80 w-full rounded-lg" />
                <div className="space-y-2.5">
                    {[0, 1, 2, 3, 4, 5, 6].map((i) => (
                        <Skeleton key={i} className="h-7 w-full" />
                    ))}
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard({
    stats,
    scope,
    barangays,
    attention,
    onboarding = null,
}: {
    /** Arrives just after the page (deferred); undefined while loading. */
    stats?: Stats;
    scope: string;
    /** Deferred for the city-wide view; an empty list when not shown. */
    barangays?: BarangaySummary[];
    /** Deferred for barangay staff; an empty list for everyone else. */
    attention?: AttentionItem[];
    onboarding?: Onboarding | null;
}) {
    const role = usePage().props.auth?.user?.role;
    const [highlightId, setHighlightId] = useState<number | null>(null);
    const isStaff =
        role === 'super_admin' || role === 'barangay_admin' || role === 'bhw';

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {scope} Overview
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Resident profiling summary for data-driven social
                        service distribution.
                    </p>
                </div>

                {onboarding && <GettingStarted onboarding={onboarding} />}

                {attention === undefined ? (
                    <AttentionSkeleton />
                ) : (
                    attention.length > 0 && <NeedsAttention items={attention} />
                )}

                {!stats ? (
                    <StatCardsSkeleton />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        <StatCard
                            label="Total Residents"
                            value={stats.total_residents}
                            icon={Users}
                            href={isStaff ? '/residents' : undefined}
                            note={registrationNote(stats.registrations)}
                            aside={
                                <RegistrationBars
                                    months={stats.registrations}
                                />
                            }
                        />
                        <StatCard
                            label="Total Households"
                            value={stats.total_households}
                            icon={Home}
                            href={isStaff ? '/households' : undefined}
                            aside={
                                <HouseholdFacts facts={stats.household_facts} />
                            }
                        />
                    </div>
                )}

                {barangays === undefined && <BarangaysSkeleton />}

                {barangays !== undefined && barangays.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                By Barangay
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <BarangayHeatmap
                                barangays={barangays}
                                highlightId={highlightId}
                                onHighlight={setHighlightId}
                                onSelect={
                                    isStaff
                                        ? (id) =>
                                              router.get('/residents', {
                                                  barangay_id: id,
                                              })
                                        : undefined
                                }
                                aside={
                                    <div className="overflow-x-auto rounded-lg border">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="text-left text-xs text-muted-foreground">
                                                    <th className="px-3 py-2 font-medium">
                                                        Barangay
                                                    </th>
                                                    <th className="px-2 py-2 text-right font-medium">
                                                        Residents
                                                    </th>
                                                    <th className="px-2 py-2 text-right font-medium">
                                                        Households
                                                    </th>
                                                    <th className="px-3 py-2 text-right font-medium">
                                                        Alerts
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {barangays.map((barangay) => (
                                                    <tr
                                                        key={barangay.id}
                                                        className={cn(
                                                            'border-t transition-colors',
                                                            highlightId ===
                                                                barangay.id &&
                                                                'bg-muted',
                                                        )}
                                                        onMouseEnter={() =>
                                                            setHighlightId(
                                                                barangay.id,
                                                            )
                                                        }
                                                        onMouseLeave={() =>
                                                            setHighlightId(null)
                                                        }
                                                    >
                                                        <td className="px-3 py-2 font-medium whitespace-nowrap">
                                                            {isStaff ? (
                                                                <Link
                                                                    href={`/residents?barangay_id=${barangay.id}`}
                                                                    className="tap hover:underline"
                                                                >
                                                                    {
                                                                        barangay.name
                                                                    }
                                                                </Link>
                                                            ) : (
                                                                barangay.name
                                                            )}
                                                        </td>
                                                        <td className="px-2 py-2 text-right tabular-nums">
                                                            {barangay.residents.toLocaleString()}
                                                        </td>
                                                        <td className="px-2 py-2 text-right tabular-nums">
                                                            {barangay.households.toLocaleString()}
                                                        </td>
                                                        <td className="px-3 py-2 text-right tabular-nums">
                                                            {barangay.pending_duplicates.toLocaleString()}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                }
                            />
                        </CardContent>
                    </Card>
                )}

                {!stats ? (
                    <ChartsSkeleton />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Age and Sex</CardTitle>
                            </CardHeader>
                            <CardContent className="flex-1">
                                <AgePyramid brackets={stats.age_distribution} />
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Vulnerable Sectors</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <SectorBars
                                    sectors={stats.sector_counts}
                                    totalResidents={stats.total_residents}
                                    compound={stats.compound}
                                />
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
