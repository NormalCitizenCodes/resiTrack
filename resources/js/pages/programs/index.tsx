import { Head, Link, router } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    MapPin,
    Plus,
    Search,
    Sparkles,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { DataPagination } from '@/components/data-pagination';
import { ProgramDialog } from '@/components/program-dialog';
import { SectorBadges } from '@/components/sector-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatDay } from '@/lib/humanize';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Paginated, Program, Role, VulnerabilitySector } from '@/types';

const STATUS_VARIANT: Record<string, 'secondary' | 'outline' | 'destructive'> =
    {
        active: 'secondary',
        inactive: 'outline',
        expired: 'destructive',
    };

export default function ProgramsIndex({
    programs,
    canManage,
    viewerRole,
    sectors,
    filters,
}: {
    programs: Paginated<Program>;
    canManage: boolean;
    viewerRole?: Role | null;
    sectors: VulnerabilitySector[];
    filters: { search?: string; sector?: string };
}) {
    const { t } = useTranslation();
    const isResident = viewerRole === 'resident';
    const [search, setSearch] = useState(filters.search ?? '');
    const [openId, setOpenId] = useState<number | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    // Residents read a program in a pop-up; staff and agencies keep the full page.
    const show = (programId: number) => {
        setOpenId(programId);
        setDialogOpen(true);
    };
    const applyFilter = (key: 'search' | 'sector', value: string) => {
        router.get(
            '/programs',
            { ...filters, [key]: value || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Programs" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            {canManage
                                ? 'My Programs'
                                : isResident
                                  ? t('programs.available')
                                  : 'Available Programs'}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isResident
                                ? t('programs.subtitle')
                                : 'Government social services delivered through partner agencies.'}
                        </p>
                    </div>
                    {canManage && (
                        <Button asChild>
                            <Link href="/programs/create">
                                <Plus className="size-4" /> New Program
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-2">
                    <div className="relative min-w-[220px] flex-1">
                        <Search className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            onKeyDown={(event) =>
                                event.key === 'Enter' &&
                                applyFilter('search', search)
                            }
                            aria-label={t('programs.search')}
                            placeholder={t('programs.search')}
                            className="pl-8"
                        />
                    </div>
                    <Select
                        value={filters.sector || 'all'}
                        onValueChange={(value) =>
                            applyFilter('sector', value === 'all' ? '' : value)
                        }
                    >
                        <SelectTrigger
                            className="w-[220px]"
                            aria-label={t('programs.allSectors')}
                        >
                            <SelectValue
                                placeholder={t('programs.allSectors')}
                            />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                {t('programs.allSectors')}
                            </SelectItem>
                            {sectors.map((sector) => (
                                <SelectItem key={sector.id} value={sector.code}>
                                    {sector.sector_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {programs.data.length === 0 && (
                    <Card>
                        <CardContent className="py-12 text-center text-muted-foreground">
                            {canManage
                                ? 'You have not posted any programs yet.'
                                : isResident
                                  ? t('programs.emptyResident')
                                  : 'No active programs available right now.'}
                        </CardContent>
                    </Card>
                )}

                {isResident && programs.data.some((p) => p.is_eligible) && (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Sparkles className="size-4 text-primary" />
                        {t('programs.eligibleHint')}
                    </p>
                )}

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {programs.data.map((program) => {
                        const remaining = Math.max(
                            0,
                            program.slots_available - program.slots_filled,
                        );
                        // Only a program the resident can still act on is highlighted: one they already applied to is marked separately.
                        const applied = Boolean(program.my_application_status);
                        const mayQualify =
                            isResident &&
                            Boolean(program.is_eligible) &&
                            !applied;

                        return (
                            <Card
                                key={program.id}
                                className={cn(
                                    'flex flex-col',
                                    mayQualify &&
                                        'border-2 border-primary bg-primary/5 shadow-md',
                                )}
                            >
                                <CardHeader>
                                    <div className="flex items-start justify-between gap-2">
                                        {isResident ? (
                                            <button
                                                type="button"
                                                onClick={() => show(program.id)}
                                                className="tap text-left font-semibold hover:underline"
                                            >
                                                {program.title}
                                            </button>
                                        ) : (
                                            <Link
                                                href={`/programs/${program.id}`}
                                                className="tap font-semibold hover:underline"
                                            >
                                                {program.title}
                                            </Link>
                                        )}
                                        <Badge
                                            variant={
                                                STATUS_VARIANT[
                                                    program.status
                                                ] ?? 'outline'
                                            }
                                        >
                                            {program.status === 'active'
                                                ? t('programs.open')
                                                : t('programs.closed')}
                                        </Badge>
                                    </div>
                                    {mayQualify && (
                                        <span className="inline-flex w-fit items-center gap-1 rounded-full bg-primary px-2.5 py-0.5 text-xs font-semibold text-primary-foreground">
                                            <Sparkles className="size-3.5" />
                                            {t('programs.mayQualify')}
                                        </span>
                                    )}
                                    {isResident && applied && (
                                        <span className="inline-flex w-fit items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground">
                                            <CheckCircle2 className="size-3.5" />
                                            {t('programs.applied')}
                                        </span>
                                    )}
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                        <span className="flex items-center gap-1">
                                            <Building2 className="size-3.5" />
                                            {program.agency?.agency_type ??
                                                program.agency?.agency_name ??
                                                'Agency'}
                                        </span>
                                        {program.barangay && (
                                            <span className="flex items-center gap-1">
                                                <MapPin className="size-3.5" />
                                                {program.barangay.name} only
                                            </span>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="flex flex-1 flex-col gap-3">
                                    {program.description && (
                                        <p className="line-clamp-2 text-sm text-muted-foreground">
                                            {program.description}
                                        </p>
                                    )}
                                    <SectorBadges sectors={program.sectors} />
                                    <p className="text-xs text-muted-foreground">
                                        {t('programs.deadline', {
                                            date:
                                                formatDay(program.end_date) ??
                                                t('programs.notSpecified'),
                                        })}
                                    </p>
                                    <div className="mt-auto flex items-center justify-between text-sm">
                                        {/* Zero slots means the agency set no limit. */}
                                        {program.slots_available === 0 ? (
                                            <span className="flex items-center gap-1 text-muted-foreground">
                                                <Users className="size-4" />
                                                {t('programs.noLimit')}
                                            </span>
                                        ) : isResident ? (
                                            // A resident only needs to know how many are left;
                                            // "0/25 slots (25 open)" made them work it out.
                                            <span className="flex items-center gap-1 text-muted-foreground">
                                                <Users className="size-4" />
                                                {remaining}{' '}
                                                {t('programs.slots')}{' '}
                                                {t('programs.slotsOpen')}
                                            </span>
                                        ) : (
                                            <span className="flex items-center gap-1 text-muted-foreground">
                                                <Users className="size-4" />
                                                {program.slots_filled}/
                                                {program.slots_available} slots
                                                <span className="text-xs">
                                                    ({remaining} open)
                                                </span>
                                            </span>
                                        )}
                                        {canManage &&
                                            (program.pending_applications_count ??
                                                0) > 0 && (
                                                <Badge variant="destructive">
                                                    {
                                                        program.pending_applications_count
                                                    }{' '}
                                                    pending
                                                </Badge>
                                            )}
                                    </div>
                                    {isResident ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => show(program.id)}
                                        >
                                            {t('programs.viewDetails')}
                                        </Button>
                                    ) : (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link
                                                href={`/programs/${program.id}`}
                                            >
                                                View details
                                            </Link>
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                <DataPagination meta={programs} />
                {isResident && (
                    <ProgramDialog
                        programId={openId}
                        open={dialogOpen}
                        onOpenChange={setDialogOpen}
                    />
                )}
            </div>
        </>
    );
}

ProgramsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Programs', href: '/programs' },
    ],
};
