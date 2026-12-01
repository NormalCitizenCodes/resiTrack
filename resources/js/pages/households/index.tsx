import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataPagination } from '@/components/data-pagination';
import { ListFilters, resultCount } from '@/components/list-filters';
import type { FilterDef } from '@/components/list-filters';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import type { Household, Paginated } from '@/types';

type Filters = {
    search?: string;
    barangay_id?: string;
    zone_id?: string;
    wellbeing?: string;
    is_4ps?: string;
    leader?: string;
    members?: string;
};

type Props = {
    households: Paginated<
        Household & {
            residents_count: number;
            zone?: { zone_name: string };
            barangay?: { name: string };
            current_wellbeing?: { level?: { label: string } } | null;
            family_name?: string | null;
            matched_members: string[];
            leader?: { full_name: string } | null;
        }
    >;
    overallTotal: number;
    filters: Filters;
    barangays: { id: number; name: string }[];
    zones: { id: number; zone_name: string }[];
    wellbeingLevels: { id: number; level_code: string; label: string }[];
};

export default function HouseholdsIndex({
    households,
    overallTotal,
    filters,
    barangays,
    zones,
    wellbeingLevels,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const isSuperAdmin = usePage().props.auth.user?.role === 'super_admin';

    // The filters last asked for, so the delayed search never sends back ones that were just changed or cleared.
    const latestFilters = useRef(filters);
    const searchTimer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => {
        latestFilters.current = filters;
    }, [filters]);

    const visit = (next: Filters) => {
        latestFilters.current = next;
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );
        router.get('/households', params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const setFilter = (key: keyof Filters, value: string) => {
        // Send the words typed so far with the new choice instead of waiting for the delayed search.
        clearTimeout(searchTimer.current);
        const next = { ...latestFilters.current, search, [key]: value };

        if (key === 'barangay_id') {
            next.zone_id = '';
        }

        visit(next);
    };

    useEffect(() => {
        searchTimer.current = setTimeout(() => {
            const current = latestFilters.current;

            if (search === (current.search ?? '')) {
                return;
            }

            visit({ ...current, search });
        }, 350);

        return () => clearTimeout(searchTimer.current);
    }, [search]);

    const filtered = Object.values(filters).some(Boolean);

    const filterDefs: FilterDef[] = [
        ...(isSuperAdmin
            ? [
                  {
                      key: 'barangay_id',
                      allLabel: 'All barangays',
                      options: barangays.map((b) => ({
                          value: String(b.id),
                          label: b.name,
                      })),
                      width: 'md:w-44',
                  },
              ]
            : []),
        {
            key: 'zone_id',
            allLabel: 'All puroks',
            options: zones.map((zone) => ({
                value: String(zone.id),
                label: zone.zone_name,
            })),
            width: 'md:w-36',
        },
        {
            key: 'wellbeing',
            allLabel: 'All wellbeing levels',
            options: [
                ...wellbeingLevels.map((level) => ({
                    value: String(level.id),
                    label: level.label,
                })),
                { value: 'none', label: 'Not yet assessed' },
            ],
            width: 'md:w-48',
        },
        {
            key: 'is_4ps',
            allLabel: '4Ps: all',
            options: [
                { value: 'yes', label: '4Ps only' },
                { value: 'no', label: 'Non-4Ps' },
            ],
            width: 'md:w-32',
        },
        {
            key: 'leader',
            allLabel: 'Head: any',
            options: [{ value: 'none', label: 'No head yet' }],
            width: 'md:w-36',
        },
        {
            key: 'members',
            allLabel: 'Family links: any',
            options: [{ value: 'unlinked', label: 'Children not linked yet' }],
            width: 'md:w-52',
        },
    ];

    return (
        <>
            <Head title="Households" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Households (RBI Form A)
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {resultCount(
                                households.total,
                                overallTotal,
                                filtered,
                                'household',
                            )}
                        </p>
                    </div>
                    {isSuperAdmin ? (
                        <Badge variant="outline">Read-only view</Badge>
                    ) : (
                        <Button asChild>
                            <Link href="/households/create">
                                <Plus className="size-4" /> Add Household
                            </Link>
                        </Button>
                    )}
                </div>

                <ListFilters
                    search={search}
                    onSearch={setSearch}
                    searchPlaceholder="Name, number or address…"
                    defs={filterDefs}
                    values={filters}
                    onChange={(key, value) =>
                        setFilter(key as keyof Filters, value)
                    }
                    onClearAll={() => {
                        clearTimeout(searchTimer.current);
                        setSearch('');
                        visit({});
                    }}
                />

                <div className="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Household</TableHead>
                                <TableHead>Head</TableHead>
                                {isSuperAdmin && (
                                    <TableHead>Barangay</TableHead>
                                )}
                                <TableHead>Address</TableHead>
                                <TableHead>Zone / Purok</TableHead>
                                <TableHead>Members</TableHead>
                                <TableHead>Wellbeing</TableHead>
                                <TableHead>4Ps</TableHead>
                                <TableHead className="text-right">
                                    Action
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {households.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={isSuperAdmin ? 9 : 8}
                                        className="py-10 text-center text-muted-foreground"
                                    >
                                        No households found.
                                    </TableCell>
                                </TableRow>
                            )}
                            {households.data.map((household) => (
                                <TableRow key={household.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/households/${household.id}`}
                                            className="tap hover:underline"
                                        >
                                            {household.family_name
                                                ? `${household.family_name} household`
                                                : (household.household_number ??
                                                  `#${household.id}`)}
                                        </Link>
                                        {household.family_name && (
                                            <span className="block text-xs font-normal text-muted-foreground">
                                                {household.household_number ??
                                                    `#${household.id}`}
                                            </span>
                                        )}
                                        {household.matched_members.length >
                                            0 && (
                                            <span className="block text-xs font-normal text-primary">
                                                Includes{' '}
                                                {household.matched_members.join(
                                                    ', ',
                                                )}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {household.leader ? (
                                            household.leader.full_name
                                        ) : (
                                            <span className="text-muted-foreground">
                                                No head yet
                                            </span>
                                        )}
                                    </TableCell>
                                    {isSuperAdmin && (
                                        <TableCell className="text-muted-foreground">
                                            {household.barangay?.name ?? 'None'}
                                        </TableCell>
                                    )}
                                    <TableCell className="max-w-xs truncate text-muted-foreground">
                                        {household.address ?? 'None'}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {household.zone?.zone_name ?? 'None'}
                                    </TableCell>
                                    <TableCell>
                                        {household.residents_count}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {household.current_wellbeing?.level
                                            ?.label ?? 'Not assessed'}
                                    </TableCell>
                                    <TableCell>
                                        {household.is_4ps_beneficiary ? (
                                            <Badge variant="secondary">
                                                4Ps
                                            </Badge>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                No
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link
                                                href={`/households/${household.id}`}
                                            >
                                                View
                                            </Link>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <DataPagination meta={households} />
            </div>
        </>
    );
}

HouseholdsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Households', href: '/households' },
    ],
};
