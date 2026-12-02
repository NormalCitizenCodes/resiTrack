import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import { ListFilters, resultCount } from '@/components/list-filters';
import type { FilterDef } from '@/components/list-filters';
import { SectorBadges } from '@/components/sector-badges';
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
import { humanize } from '@/lib/humanize';
import { formatResidentId } from '@/lib/resident-id';
import { dashboard } from '@/routes';
import type { Paginated, Resident, VulnerabilitySector } from '@/types';

type Filters = {
    search?: string;
    sector?: string;
    status?: string;
    household?: string;
    family?: string;
    barangay_id?: string;
    zone_id?: string;
    sex?: string;
    age?: string;
};

type Props = {
    residents: Paginated<Resident>;
    overallTotal: number;
    sectors: VulnerabilitySector[];
    filters: Filters;
    barangays: { id: number; name: string }[];
    zones: { id: number; zone_name: string }[];
};

export default function ResidentsIndex({
    residents,
    overallTotal,
    sectors,
    filters,
    barangays,
    zones,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const role = usePage().props.auth.user.role;
    const isSuperAdmin = role === 'super_admin';

    // The filters last asked for, so the delayed search never sends back ones that were just changed or cleared.
    const latestFilters = useRef(filters);
    const searchTimer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => {
        latestFilters.current = filters;
    }, [filters]);

    const visit = (next: Filters) => {
        latestFilters.current = next;
        router.get('/residents', cleanQuery(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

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
        ...(zones.length > 0
            ? [
                  {
                      key: 'zone_id',
                      allLabel: 'All puroks',
                      options: zones.map((zone) => ({
                          value: String(zone.id),
                          label: zone.zone_name,
                      })),
                      width: 'md:w-36',
                  },
              ]
            : []),
        {
            key: 'sex',
            allLabel: 'Any sex',
            options: [
                { value: 'female', label: 'Female' },
                { value: 'male', label: 'Male' },
            ],
            width: 'md:w-32',
        },
        {
            key: 'age',
            allLabel: 'Any age',
            options: [
                { value: '0_5', label: 'Age 0 to 5' },
                { value: '6_17', label: 'Age 6 to 17' },
                { value: '18_59', label: 'Age 18 to 59' },
                { value: '60_up', label: 'Age 60 and up' },
            ],
            width: 'md:w-36',
        },
        {
            key: 'sector',
            allLabel: 'All sectors',
            options: sectors.map((s) => ({
                value: s.code,
                label: s.sector_name,
            })),
            width: 'md:w-44',
        },
        {
            key: 'status',
            allLabel: 'All records',
            options: [
                { value: 'active', label: 'Active' },
                { value: 'inactive', label: 'Inactive' },
                { value: 'flagged', label: 'Duplicate-flagged' },
            ],
            width: 'md:w-40',
            chipPrefix: 'Status: ',
        },
        {
            key: 'household',
            allLabel: 'Any household',
            options: [{ value: 'none', label: 'No household yet' }],
            width: 'md:w-44',
        },
        // From the mother, father and guardian links on each person's form.
        {
            key: 'family',
            allLabel: 'Any family',
            options: [
                { value: 'unlinked', label: 'Children not linked yet' },
                {
                    value: 'young_children',
                    label: 'Parents of children 0 to 5',
                },
                {
                    value: 'school_children',
                    label: 'Parents of children 6 to 17',
                },
                { value: 'guardian_care', label: 'Raised by a guardian' },
                { value: 'guardians', label: 'Guardians' },
            ],
            width: 'md:w-56',
        },
    ];

    const filtered = Object.values(filters).some(Boolean);

    const restore = (resident: Resident) => {
        void confirmDialog({
            title: `Restore ${resident.full_name}?`,
            description: 'The record becomes active again.',
            confirmLabel: 'Restore',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `/residents/${resident.id}/toggle`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    // Debounced search so we don't fire a request on every keystroke.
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

    return (
        <>
            <Head title="Residents" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Resident Records
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {resultCount(
                                residents.total,
                                overallTotal,
                                filtered,
                                'resident',
                            )}
                        </p>
                    </div>
                    {isSuperAdmin ? (
                        <Badge variant="outline">Read-only view</Badge>
                    ) : (
                        <Button asChild>
                            <Link href="/residents/create">
                                <Plus className="size-4" /> Add Resident
                            </Link>
                        </Button>
                    )}
                </div>

                <ListFilters
                    search={search}
                    onSearch={setSearch}
                    searchPlaceholder="Name or ID number…"
                    defs={filterDefs}
                    values={filters}
                    onChange={(key, value) => {
                        // Send the words typed so far with the new choice instead of waiting for the delayed search.
                        clearTimeout(searchTimer.current);
                        visit({
                            ...latestFilters.current,
                            search,
                            [key]: value,
                            // Puroks belong to one barangay.
                            ...(key === 'barangay_id' ? { zone_id: '' } : {}),
                        });
                    }}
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
                                <TableHead>Name</TableHead>
                                <TableHead>Age / Sex</TableHead>
                                {isSuperAdmin && (
                                    <TableHead>Barangay</TableHead>
                                )}
                                <TableHead>Household</TableHead>
                                <TableHead>Vulnerability Sectors</TableHead>
                                <TableHead className="w-10">
                                    <span className="sr-only">Open record</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {residents.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={isSuperAdmin ? 6 : 5}
                                        className="py-10 text-center text-muted-foreground"
                                    >
                                        No residents found.
                                    </TableCell>
                                </TableRow>
                            )}
                            {residents.data.map((resident) => (
                                <TableRow
                                    key={resident.id}
                                    className="cursor-pointer"
                                    onClick={() =>
                                        router.visit(
                                            `/residents/${resident.id}`,
                                        )
                                    }
                                >
                                    <TableCell className="font-medium">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={`/residents/${resident.id}`}
                                                className="tap hover:underline"
                                                onClick={(event) =>
                                                    event.stopPropagation()
                                                }
                                            >
                                                {resident.full_name}
                                            </Link>
                                            {resident.is_duplicate_flagged && (
                                                <Badge variant="destructive">
                                                    Flagged
                                                </Badge>
                                            )}
                                            {!resident.is_active && (
                                                <Badge variant="outline">
                                                    Inactive
                                                </Badge>
                                            )}
                                        </div>
                                        {(resident.resident_id ||
                                            resident.contact_number) && (
                                            <span className="block text-xs text-muted-foreground">
                                                {[
                                                    formatResidentId(
                                                        resident.resident_id,
                                                    ),
                                                    resident.contact_number,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        )}
                                        {resident.philsys_card_no && (
                                            <span className="block text-xs text-muted-foreground">
                                                PhilSys:{' '}
                                                {resident.philsys_card_no}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {resident.age ?? 'Unknown'}
                                        <span className="text-muted-foreground">
                                            {' '}
                                            /{' '}
                                            {humanize(resident.sex) ??
                                                'Unknown'}
                                        </span>
                                    </TableCell>
                                    {isSuperAdmin && (
                                        <TableCell className="text-muted-foreground">
                                            {resident.barangay?.name ?? 'None'}
                                        </TableCell>
                                    )}
                                    <TableCell className="text-muted-foreground">
                                        {resident.household?.household_number ??
                                            'None'}
                                    </TableCell>
                                    <TableCell>
                                        <SectorBadges
                                            sectors={resident.sectors}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {!resident.is_active &&
                                        role === 'barangay_admin' ? (
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    restore(resident);
                                                }}
                                            >
                                                Activate / Restore
                                            </Button>
                                        ) : (
                                            <ChevronRight
                                                className="ml-auto size-4 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </TableCell>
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

function cleanQuery(
    query: Record<string, string | undefined>,
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(query).filter(
            ([, value]) => value !== undefined && value !== '',
        ),
    ) as Record<string, string>;
}

ResidentsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Residents', href: '/residents' },
    ],
};
