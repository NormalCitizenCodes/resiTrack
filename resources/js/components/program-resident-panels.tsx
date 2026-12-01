import { Link } from '@inertiajs/react';
import { Building2, MapPin } from 'lucide-react';
import { ApplicationActions } from '@/components/application-actions';
import { ScheduleList } from '@/components/program-schedules';
import type { ProgramSchedule } from '@/components/program-schedules';
import { ReadAloudButton } from '@/components/read-aloud-button';
import { SectorBadges } from '@/components/sector-badges';
import { buildSteps, StatusTimeline } from '@/components/status-timeline';
import type { TimelineStep } from '@/components/status-timeline';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useLongDate } from '@/hooks/use-relative-date';
import { useTranslation } from '@/hooks/use-translation';
import type { Program, ProgramApplication } from '@/types';

const STATUS_VARIANT: Record<
    string,
    'secondary' | 'outline' | 'destructive' | 'default'
> = {
    active: 'secondary',
    approved: 'secondary',
    pending: 'default',
    inactive: 'outline',
    rejected: 'destructive',
    removed: 'outline',
    expired: 'destructive',
};

export function StatusBadge({ status }: { status: string }) {
    return (
        <Badge variant={STATUS_VARIANT[status] ?? 'outline'}>
            {status === 'active'
                ? 'Open'
                : status === 'inactive' || status === 'expired'
                  ? 'Closed'
                  : status.charAt(0).toUpperCase() + status.slice(1)}
        </Badge>
    );
}

/** Title, status, who runs it and who it is for. The residents' read-aloud button reads the title and description. */
export function ProgramHeading({
    program,
    isResident,
    as: Heading = 'h1',
}: {
    program: Program;
    isResident: boolean;
    as?: 'h1' | 'h2';
}) {
    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-2">
                <Heading className="text-2xl font-semibold tracking-tight">
                    {program.title}
                </Heading>
                <StatusBadge status={program.status} />
                {isResident && (
                    <ReadAloudButton
                        text={`${program.title}. ${program.description ?? ''}`}
                    />
                )}
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                <span className="flex items-center gap-1">
                    <Building2 className="size-4" />
                    {program.agency?.agency_name ?? 'Partner Agency'}
                </span>
                {program.barangay && (
                    <span className="flex items-center gap-1">
                        <MapPin className="size-4" />
                        {program.barangay.name} only
                    </span>
                )}
            </div>
            <SectorBadges sectors={program.sectors} />
        </div>
    );
}

// "Sep 23, 2026" from "2026-09-23". Fixed zone so the server and the browser print the same date.
const formatDay = (value: string) =>
    new Date(`${value.substring(0, 10)}T00:00:00Z`).toLocaleDateString(
        'en-PH',
        { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' },
    );

/** What the program is, its dates and how many slots are left. */
export function ProgramOverview({ program }: { program: Program }) {
    const { t } = useTranslation();
    // Zero slots means the agency set no limit, not that it is full.
    const unlimited = program.slots_available === 0;
    const remaining = Math.max(
        0,
        program.slots_available - program.slots_filled,
    );
    const start = program.start_date ? formatDay(program.start_date) : null;
    const end = program.end_date ? formatDay(program.end_date) : null;
    const dates =
        start && end
            ? t('programs.dates.range', { start, end })
            : start
              ? t('programs.dates.from', { date: start })
              : end
                ? t('programs.dates.until', { date: end })
                : null;

    return (
        <Card>
            <CardContent className="grid gap-4 md:grid-cols-4">
                <div className="md:col-span-3">
                    {program.description && (
                        <p className="text-sm">{program.description}</p>
                    )}
                    {program.eligibility_criteria && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            <span className="font-medium">
                                {t('programs.eligibility')}:
                            </span>{' '}
                            {program.eligibility_criteria}
                        </p>
                    )}
                    {dates && (
                        <p className="mt-2 text-xs text-muted-foreground">
                            {dates}
                        </p>
                    )}
                </div>
                <div className="rounded-lg border p-3 text-center">
                    <p className="text-2xl font-semibold">
                        {unlimited
                            ? program.slots_filled
                            : `${program.slots_filled}/${program.slots_available}`}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {t('programs.slotsFilled')}
                    </p>
                    <p className="mt-1 text-xs font-medium text-success-text">
                        {unlimited
                            ? t('programs.noLimit')
                            : `${remaining} ${t('programs.slotsOpen')}`}
                    </p>
                </div>
            </CardContent>
        </Card>
    );
}

/** Where a resident's application stands: sent, being reviewed, then approved or not. */
function ApplicationTimeline({
    application,
}: {
    application: ProgramApplication;
}) {
    const { t } = useTranslation();
    const formatDate = useLongDate();
    const applied = application.applied_at
        ? formatDate(application.applied_at)
        : null;

    const steps: TimelineStep[] =
        application.status === 'rejected' || application.status === 'removed'
            ? [
                  {
                      label: t('programs.step.applied'),
                      date: applied,
                      state: 'done',
                  },
                  { label: t('programs.step.review'), state: 'done' },
                  {
                      label: t(`programs.step.${application.status}`),
                      state: 'stopped',
                  },
              ]
            : buildSteps(
                  [
                      t('programs.step.applied'),
                      t('programs.step.review'),
                      t('programs.step.approved'),
                  ],
                  1,
                  application.status === 'approved',
                  [applied],
              );

    return (
        <div className="space-y-4">
            <StatusTimeline steps={steps} />
            {/* No reason is recorded for a rejection, so point to where to ask and what else is open. */}
            {application.status === 'rejected' && (
                <div className="rounded-lg bg-muted/60 p-3 text-sm">
                    <p>{t('programs.rejectedHelp')}</p>
                    <Link
                        href="/programs"
                        className="tap mt-1 inline-block font-medium text-primary hover:underline"
                    >
                        {t('programs.rejectedBrowse')}
                    </Link>
                </div>
            )}
        </div>
    );
}

/**
 * The resident's own part of a program: their application (or the button to apply), the
 * claim schedule once approved, and any claims already made. Shared by the program page and
 * the pop-up opened from the lists.
 */
export function ResidentProgramPanels({
    program,
    myApplication,
    isEligible,
    closed = false,
    schedules,
    myClaims,
    onApply,
    onChanged,
}: {
    program: Program;
    myApplication?: ProgramApplication | null;
    isEligible?: boolean;
    /** Nobody can apply now: not open, past its dates, or full. */
    closed?: boolean;
    schedules: ProgramSchedule[];
    myClaims: { id: number; claimed_on: string }[];
    onApply: () => void;
    /** Called after the resident edits or cancels their application, so a pop-up can load it again. */
    onChanged?: () => void;
}) {
    const { t } = useTranslation();
    // Zero slots means no limit, so only a capped program can be full.
    const full =
        program.slots_available > 0 &&
        program.slots_filled >= program.slots_available;

    const cannotApply = closed || full || program.status !== 'active';
    const applyAgain =
        myApplication?.status === 'removed' && isEligible && !cannotApply;

    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle>{t('programs.yourApplication')}</CardTitle>
                </CardHeader>
                <CardContent>
                    {myApplication ? (
                        <div className="space-y-4">
                            <ApplicationTimeline application={myApplication} />
                            {myApplication.notes && (
                                <div className="rounded-lg border p-3 text-sm">
                                    <p className="text-xs text-muted-foreground">
                                        {t('programs.yourMessage')}
                                    </p>
                                    <p className="whitespace-pre-line">
                                        {myApplication.notes}
                                    </p>
                                </div>
                            )}
                            {applyAgain && (
                                <Button onClick={onApply}>
                                    {t('programs.applyAgain')}
                                </Button>
                            )}
                            {myApplication.status === 'pending' && (
                                <div className="space-y-2">
                                    <p className="text-xs text-muted-foreground">
                                        {t('programs.changeHint')}
                                    </p>
                                    <ApplicationActions
                                        application={myApplication}
                                        programTitle={program.title}
                                        onChanged={onChanged}
                                    />
                                </div>
                            )}
                        </div>
                    ) : isEligible ? (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm text-muted-foreground">
                                {t('programs.qualify')}
                                {cannotApply && (
                                    <span className="mt-1 block font-medium text-foreground">
                                        {t(
                                            full
                                                ? 'programs.closed.full'
                                                : 'programs.closed.ended',
                                        )}
                                    </span>
                                )}
                            </p>
                            <Button
                                size="lg"
                                onClick={onApply}
                                disabled={cannotApply}
                            >
                                {t('programs.applyNow')}
                            </Button>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {t('programs.notQualify')}
                        </p>
                    )}
                </CardContent>
            </Card>

            {myApplication?.status === 'approved' && (
                <Card className="border-primary/40">
                    <CardHeader>
                        <CardTitle>{t('programs.schedule.title')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {schedules.length > 0 ? (
                            <ScheduleList schedules={schedules} />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('programs.schedule.none')}
                            </p>
                        )}
                    </CardContent>
                </Card>
            )}

            {myClaims.length > 0 && (
                <Card>
                    <CardContent className="space-y-1 text-sm">
                        {myClaims.map((claim) => (
                            <p key={claim.id}>
                                {t('programs.claimedOn', {
                                    date: formatDay(claim.claimed_on),
                                })}
                            </p>
                        ))}
                    </CardContent>
                </Card>
            )}
        </>
    );
}
