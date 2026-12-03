import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Bell,
    CalendarClock,
    ChevronRight,
    Circle,
    CircleCheck,
    FileText,
    Gift,
    Home,
    IdCard,
    Megaphone,
    MessageSquareWarning,
    PhoneCall,
    Siren,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { ProgramDialog } from '@/components/program-dialog';
import { ScheduleList } from '@/components/program-schedules';
import type { ProgramSchedule } from '@/components/program-schedules';
import { ReadAloudButton } from '@/components/read-aloud-button';
import { ResidencyYears } from '@/components/residency-years';
import { SectorBadge, sectorTagLabel } from '@/components/sector-badges';
import { StatusPill } from '@/components/status-pill';
import type { StatusTone } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useRelativeDate } from '@/hooks/use-relative-date';
import { useTranslation } from '@/hooks/use-translation';
import { formatResidentId } from '@/lib/resident-id';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { AppNotification, ProgramApplication, Resident } from '@/types';

type Completeness = {
    percent: number;
    missing: { field: string; label: string }[];
} | null;
type SectorWithReasons = {
    code: string;
    sector_name: string;
    short_name: string;
    verified: boolean;
    reasons: string[];
};

const APPLICATION_TONE: Record<string, StatusTone> = {
    approved: 'good',
    pending: 'waiting',
    rejected: 'bad',
};

const capitalize = (text: string) =>
    text.charAt(0).toUpperCase() + text.slice(1);

// Philippine time, wherever the page is drawn, so the greeting matches the resident's clock.
const manilaHour = () =>
    Number(
        new Intl.DateTimeFormat('en-US', {
            hour: 'numeric',
            hourCycle: 'h23',
            timeZone: 'Asia/Manila',
        }).format(new Date()),
    );

const greetingKey = () => {
    const hour = manilaHour();

    return hour < 12
        ? 'dashboard.greeting.morning'
        : hour < 18
          ? 'dashboard.greeting.afternoon'
          : 'dashboard.greeting.evening';
};

/** "Tue, Oct 13, 2026" */
const today = () =>
    new Date().toLocaleDateString('en-PH', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'Asia/Manila',
    });

// "Sep 2", or "Sep 2, 2025" outside this year. Fixed zone so the server and the browser agree.
const formatShortDate = (value: string) => {
    const date = new Date(value.length <= 16 ? `${value}+08:00` : value);
    const sameYear = date.getUTCFullYear() === new Date().getUTCFullYear();

    return date.toLocaleDateString('en-PH', {
        month: 'short',
        day: 'numeric',
        year: sameYear ? undefined : 'numeric',
        timeZone: 'Asia/Manila',
    });
};

const FEED_ICON: Record<string, typeof Bell> = {
    program_match: Gift,
    announcement: Megaphone,
    emergency: Siren,
};

type MatchedPrograms = {
    total: number;
    items: {
        id: number;
        title: string;
        agency: string | null;
        slots_left: number | null;
        end_date: string | null;
        sectors: { code: string; name: string }[];
    }[];
};

// Fixed locale and zone so the server and the browser print the same date.
const formatEndDate = (date: string) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-PH', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });

/** Real programs the resident can apply to now: the point of the app, so it comes first. */
function ProgramsForYouCard({
    matched,
    onOpen,
}: {
    matched: MatchedPrograms;
    onOpen: (programId: number) => void;
}) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('dashboard.programs.title')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                {matched.items.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('dashboard.programs.empty')}
                    </p>
                )}
                {matched.items.map((program) => (
                    <div
                        key={program.id}
                        className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div className="min-w-0 space-y-1">
                            <button
                                type="button"
                                onClick={() => onOpen(program.id)}
                                className="tap text-left font-semibold hover:underline"
                            >
                                {program.title}
                            </button>
                            <p className="text-sm text-muted-foreground">
                                {[
                                    program.agency,
                                    program.slots_left !== null
                                        ? t('dashboard.programs.slotsLeft', {
                                              count: program.slots_left,
                                          })
                                        : null,
                                    program.end_date
                                        ? t('dashboard.programs.until', {
                                              date: formatEndDate(
                                                  program.end_date,
                                              ),
                                          })
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            {program.sectors.length > 0 && (
                                <div className="flex flex-wrap gap-1.5 pt-0.5">
                                    {program.sectors.map((sector) => (
                                        <SectorBadge
                                            key={sector.code}
                                            code={sector.code}
                                            label={sector.name}
                                        />
                                    ))}
                                </div>
                            )}
                        </div>
                        <Button
                            className="shrink-0"
                            onClick={() => onOpen(program.id)}
                        >
                            {t('dashboard.programs.view')}
                            <ArrowRight className="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                ))}
                {matched.total > matched.items.length && (
                    <Button asChild variant="link" size="sm" className="px-0">
                        <Link href="/programs">
                            {t('dashboard.programs.more', {
                                count: matched.total,
                            })}
                        </Link>
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}

// The profile's parts as a resident thinks of them, each made of the fields it needs.
const PROFILE_PARTS: { key: string; fields: string[] }[] = [
    { key: 'contact', fields: ['contact_number', 'email', 'address'] },
    {
        key: 'work',
        fields: ['occupation', 'employment_status', 'monthly_income'],
    },
    {
        key: 'school',
        fields: ['education_level', 'education_status', 'civil_status'],
    },
];

function ProfileCompletenessCard({
    completeness,
    hasHousehold,
}: {
    completeness: Completeness;
    hasHousehold: boolean;
}) {
    const { t } = useTranslation();

    if (!completeness) {
        return null;
    }

    const { percent, missing } = completeness;
    const missingFields = missing.map((item) => item.field);
    const checklist = [
        { key: 'verified', done: true },
        { key: 'household', done: hasHousehold },
        ...PROFILE_PARTS.map((part) => ({
            key: part.key,
            done: !part.fields.some((field) => missingFields.includes(field)),
        })),
    ];

    return (
        <Card className="@container relative overflow-hidden">
            <ProfileCardArt />
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    {t('dashboard.profile.title')}
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                <div>
                    <div className="mb-1 flex justify-between text-sm">
                        <span className="font-medium">
                            {t('dashboard.profile.percentComplete', {
                                percent,
                            })}
                        </span>
                    </div>
                    <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                        <div
                            className={`h-full rounded-full transition-all ${percent >= 100 ? 'bg-success' : 'bg-primary'}`}
                            style={{ width: `${percent}%` }}
                        />
                    </div>
                </div>
                {missing.length > 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {missing.length > 1
                            ? t('dashboard.profile.addFieldMore', {
                                  field: t(
                                      `field.${missing[0].field}`,
                                  ).toLowerCase(),
                                  count: missing.length - 1,
                              })
                            : t('dashboard.profile.addField', {
                                  field: t(
                                      `field.${missing[0].field}`,
                                  ).toLowerCase(),
                              })}
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('dashboard.profile.complete')}
                    </p>
                )}
                <ul className="relative space-y-1.5 text-sm @[19rem]:pr-24">
                    {checklist.map((item) => (
                        <li key={item.key} className="flex items-center gap-2">
                            {item.done ? (
                                <CircleCheck
                                    className="size-4 shrink-0 text-success-text"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Circle
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            )}
                            <span
                                className={
                                    item.done ? '' : 'text-muted-foreground'
                                }
                            >
                                {t(`dashboard.profile.part.${item.key}`)}
                                <span className="sr-only">
                                    {item.done
                                        ? ` (${t('dashboard.profile.done')})`
                                        : ` (${t('dashboard.profile.todo')})`}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
                <Button asChild size="sm" variant="outline">
                    <Link href="/my-profile">
                        {t('dashboard.profile.update')}
                    </Link>
                </Button>
            </CardContent>
        </Card>
    );
}

/**
 * A faint drawn ID card in the profile card's corner. It only shows when the card is wide
 * enough, and the checklist keeps clear of it, so it never covers anything.
 */
function ProfileCardArt() {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 120 100"
            className="pointer-events-none absolute -right-3 -bottom-2 hidden w-32 opacity-70 @[19rem]:block dark:opacity-30"
        >
            <rect
                x="30"
                y="22"
                width="80"
                height="56"
                rx="8"
                transform="rotate(-8 70 50)"
                fill="var(--color-primary)"
                opacity="0.12"
            />
            <g transform="rotate(6 60 55)">
                <rect
                    x="14"
                    y="28"
                    width="84"
                    height="58"
                    rx="8"
                    fill="var(--color-card)"
                    stroke="var(--color-primary)"
                    strokeOpacity="0.35"
                    strokeWidth="1.5"
                />
                <circle
                    cx="36"
                    cy="50"
                    r="8"
                    fill="var(--color-primary)"
                    opacity="0.35"
                />
                <path
                    d="M24 70 C 26 60, 46 60, 48 70Z"
                    fill="var(--color-primary)"
                    opacity="0.35"
                />
                <rect
                    x="56"
                    y="44"
                    width="32"
                    height="5"
                    rx="2.5"
                    fill="var(--color-primary)"
                    opacity="0.25"
                />
                <rect
                    x="56"
                    y="55"
                    width="24"
                    height="5"
                    rx="2.5"
                    fill="var(--color-primary)"
                    opacity="0.18"
                />
                <rect
                    x="56"
                    y="66"
                    width="28"
                    height="5"
                    rx="2.5"
                    fill="var(--color-primary)"
                    opacity="0.18"
                />
            </g>
        </svg>
    );
}

function SectorsCard({ sectors }: { sectors: SectorWithReasons[] }) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('dashboard.sectors.title')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                {sectors.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('dashboard.sectors.empty')}
                    </p>
                )}
                {sectors.map((sector) => (
                    <div key={sector.code}>
                        <SectorBadge
                            code={sector.code}
                            label={sectorTagLabel(sector, t)}
                            pending={!sector.verified}
                        />
                        {sector.reasons.length > 0 && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                {sector.reasons.join(' · ')}
                            </p>
                        )}
                        <p className="mt-1 text-xs text-muted-foreground">
                            {t(
                                sector.verified
                                    ? 'sectors.verifiedHint'
                                    : 'sectors.pendingHint',
                            )}
                        </p>
                    </div>
                ))}
            </CardContent>
        </Card>
    );
}

/** The newest notifications as short rows. The full messages live on the Notifications page. */
function FeedCard({ feed }: { feed: AppNotification[] }) {
    const { t } = useTranslation();
    const formatDate = useRelativeDate();
    const markRead = (id: number) => {
        router.post(`/notifications/${id}/read`, {}, { preserveScroll: true });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('dashboard.feed.title')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-2">
                {feed.length === 0 && (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                        {t('dashboard.feed.empty')}
                    </p>
                )}
                {feed.map((item) => {
                    const Icon = FEED_ICON[item.type] ?? Bell;

                    return (
                        <div
                            key={item.id}
                            className="flex items-center gap-1 rounded-lg transition-colors hover:bg-accent"
                        >
                            <Link
                                href={item.action_url ?? '/notifications'}
                                onClick={() =>
                                    !item.is_read && markRead(item.id)
                                }
                                className="flex min-w-0 flex-1 items-start gap-3 rounded-lg px-2 py-2.5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <Icon
                                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {/* The date sits under the title, not beside it: on a phone
                                    with large text a full date beside it left the title no
                                    room at all. Up to two lines of title. */}
                                <span className="min-w-0 flex-1">
                                    <span
                                        className={cn(
                                            'line-clamp-2 text-sm leading-snug',
                                            item.is_read
                                                ? 'text-muted-foreground'
                                                : 'font-semibold',
                                        )}
                                    >
                                        {item.title}
                                    </span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                        {formatDate(item.created_at)}
                                    </span>
                                </span>
                                {!item.is_read && (
                                    <span
                                        role="img"
                                        className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                        aria-label={t('dashboard.feed.new')}
                                    />
                                )}
                            </Link>
                            <ReadAloudButton
                                text={[item.title, item.message]
                                    .filter(Boolean)
                                    .join('. ')}
                            />
                        </div>
                    );
                })}
                <Button asChild variant="link" size="sm" className="px-2">
                    <Link href="/notifications">
                        {t('dashboard.feed.viewAll')}
                    </Link>
                </Button>
            </CardContent>
        </Card>
    );
}

/**
 * Where each application stands, good news first. An approved one also shows its next claim
 * date, so the resident can tell what to do without opening it.
 */
function ApplicationsCard({
    applications,
    schedules,
    onOpen,
}: {
    applications: (ProgramApplication & {
        program?: { agency?: { agency_name: string } | null };
    })[];
    schedules: ProgramSchedule[];
    onOpen: (programId: number) => void;
}) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('dashboard.applications.title')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-1">
                {applications.length === 0 && (
                    <p className="py-4 text-sm text-muted-foreground">
                        {t('dashboard.applications.empty')}{' '}
                        <Link
                            href="/programs"
                            className="tap text-primary hover:underline"
                        >
                            {t('dashboard.applications.browse')}
                        </Link>
                        .
                    </p>
                )}
                <div className="divide-y">
                    {applications.map((application) => {
                        const next =
                            application.status === 'approved'
                                ? schedules.find(
                                      (schedule) =>
                                          schedule.program_id ===
                                          application.program_id,
                                  )
                                : undefined;

                        return (
                            <button
                                key={application.id}
                                type="button"
                                onClick={() => onOpen(application.program_id)}
                                className="flex w-full items-center gap-3 rounded-md px-2 py-3 text-left transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span className="min-w-0 flex-1 space-y-0.5">
                                    <span className="flex items-start justify-between gap-3">
                                        <span className="text-sm leading-snug font-medium">
                                            {application.program?.title ??
                                                `Program #${application.program_id}`}
                                        </span>
                                        <StatusPill
                                            tone={
                                                APPLICATION_TONE[
                                                    application.status
                                                ] ?? 'done'
                                            }
                                            className="mt-px"
                                        >
                                            {capitalize(
                                                t(
                                                    `common.${application.status}`,
                                                ) ===
                                                    `common.${application.status}`
                                                    ? application.status
                                                    : t(
                                                          `common.${application.status}`,
                                                      ),
                                            )}
                                        </StatusPill>
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {[
                                            application.program?.agency
                                                ?.agency_name,
                                            application.applied_at
                                                ? t(
                                                      'dashboard.applications.applied',
                                                      {
                                                          date: formatShortDate(
                                                              application.applied_at,
                                                          ),
                                                      },
                                                  )
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                    {next && (
                                        <span className="flex items-center gap-1.5 pt-0.5 text-xs font-medium text-primary">
                                            <CalendarClock
                                                className="size-3.5 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {t('dashboard.applications.next', {
                                                title: next.title,
                                                date: formatShortDate(
                                                    next.starts_at,
                                                ),
                                            })}
                                        </span>
                                    )}
                                </span>
                                <ChevronRight
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </button>
                        );
                    })}
                </div>
                {applications.length > 0 && (
                    <Button asChild variant="link" size="sm" className="px-2">
                        <Link href="/my-applications">
                            {t('dashboard.applications.viewAll')}
                        </Link>
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}

/** Time-critical, so it goes above everything else, and only when there is something. */
function UpcomingSchedulesCard({
    schedules,
}: {
    schedules: ProgramSchedule[];
}) {
    const { t } = useTranslation();

    return (
        <Card className="border-primary/40">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <CalendarClock
                        className="size-5 text-primary"
                        aria-hidden="true"
                    />
                    {t('dashboard.schedules.title')}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ScheduleList schedules={schedules} showProgram />
            </CardContent>
        </Card>
    );
}

/** The barangay services a resident would otherwise walk to the hall for. */
function ServicesCard() {
    const { t } = useTranslation();
    const services = [
        {
            href: '/documents',
            label: t('dashboard.services.documents'),
            hint: t('dashboard.services.documentsHint'),
            icon: FileText,
            tone: 'bg-primary/10 text-primary',
        },
        {
            href: '/concerns',
            label: t('dashboard.services.concerns'),
            hint: t('dashboard.services.concernsHint'),
            icon: MessageSquareWarning,
            tone: 'bg-destructive/10 text-destructive',
        },
        {
            href: '/my-household',
            label: t('dashboard.services.household'),
            hint: t('dashboard.services.householdHint'),
            icon: Home,
            tone: 'bg-success/15 text-success-text',
        },
        {
            href: '/hotlines',
            label: t('dashboard.services.hotlines'),
            hint: t('dashboard.services.hotlinesHint'),
            icon: PhoneCall,
            tone: 'bg-info/15 text-info-text',
        },
    ];

    return (
        <section aria-labelledby="services-title" className="@container">
            <h2 id="services-title" className="sr-only">
                {t('dashboard.services.title')}
            </h2>
            {/* What most visits are for, each with a line saying what it covers. Two by two on
                phones, four across once the row is wide enough. */}
            <div className="grid grid-cols-2 gap-2 sm:gap-3 @4xl:grid-cols-4">
                {services.map((service) => (
                    <Link
                        key={service.href}
                        href={service.href}
                        prefetch
                        className="group flex flex-col gap-2 rounded-xl border bg-card p-3 transition-colors outline-none hover:border-primary/50 hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 @lg:flex-row @lg:items-center @lg:gap-3"
                    >
                        <span
                            className={cn(
                                'flex size-10 shrink-0 items-center justify-center rounded-full',
                                service.tone,
                            )}
                        >
                            <service.icon
                                className="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm leading-tight font-semibold">
                                {service.label}
                            </span>
                            <span className="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                {service.hint}
                            </span>
                        </span>
                        <ChevronRight
                            className="hidden size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 @lg:block"
                            aria-hidden="true"
                        />
                    </Link>
                ))}
            </div>
        </section>
    );
}

/**
 * The resident's status sits in one place at the top: who they are, whether
 * they are verified, and what to do next. The path motif is the logo's own
 * shape, kept faint (brand spec: a subtle accent, never a background on
 * every screen).
 */
function WelcomeBand({
    greeting,
    title,
    subtitle,
    place,
    children,
}: {
    greeting?: string;
    title: string;
    subtitle: string;
    place?: string;
    children: ReactNode;
}) {
    return (
        <section className="relative overflow-hidden rounded-xl bg-brand-navy p-6 text-white sm:p-8">
            {/* The city, the same photo as the landing page, fading into the blue so the text stays easy to read. */}
            <img
                src="/images/landing/cdo-960.webp"
                srcSet="/images/landing/cdo-960.webp 960w, /images/landing/cdo.webp 1672w"
                sizes="(min-width: 1024px) 1024px, 100vw"
                width={960}
                height={540}
                alt=""
                aria-hidden="true"
                decoding="async"
                className="pointer-events-none absolute inset-0 size-full object-cover object-[center_45%]"
            />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute inset-0 bg-gradient-to-r from-brand-navy via-brand-navy/90 to-brand-navy/50 sm:via-brand-navy/75 sm:to-brand-navy/10"
            />
            {place && (
                <p className="absolute top-5 right-6 hidden text-right text-xs leading-relaxed font-medium whitespace-pre-line text-white/90 [text-shadow:0_1px_3px_rgb(0_0_0/0.4)] sm:block">
                    {place}
                </p>
            )}
            <svg
                aria-hidden="true"
                viewBox="0 0 400 200"
                preserveAspectRatio="xMaxYMid slice"
                className="pointer-events-none absolute inset-0 size-full opacity-[0.22]"
            >
                <path
                    d="M120 230 C 200 120, 300 60, 440 40"
                    fill="none"
                    stroke="var(--color-brand-cyan)"
                    strokeWidth="22"
                    strokeLinecap="round"
                />
                <path
                    d="M170 250 C 260 150, 340 100, 460 90"
                    fill="none"
                    stroke="var(--color-brand-green)"
                    strokeWidth="14"
                    strokeLinecap="round"
                />
            </svg>
            <div className="relative space-y-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {greeting && (
                            <span className="block text-lg font-medium text-white/90 sm:text-xl">
                                {greeting}
                            </span>
                        )}
                        {title}
                    </h1>
                    <p className="mt-1 max-w-md text-sm text-white/80">
                        {subtitle}
                    </p>
                </div>
                {children}
            </div>
        </section>
    );
}

type Emergency = {
    id: number;
    title: string;
    content: string | null;
    posted_at: string | null;
};

/** An active emergency post from the barangay, in red above everything else. */
function EmergencyAlert({ emergency }: { emergency: Emergency }) {
    const { t } = useTranslation();

    return (
        <section
            role="alert"
            className="flex gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-4 sm:gap-4 sm:p-5"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-destructive text-white">
                <Siren className="size-6" aria-hidden="true" />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-xs font-bold tracking-wider text-destructive uppercase">
                    {t('announcements.type.emergency')}
                </p>
                <h2 className="mt-0.5 text-lg leading-snug font-bold">
                    {emergency.title}
                </h2>
                {emergency.content && (
                    <p className="mt-1 line-clamp-3 text-sm whitespace-pre-line">
                        {emergency.content}
                    </p>
                )}
                <div className="mt-2 flex flex-wrap items-center gap-3">
                    <Link
                        href="/announcements?type=emergency"
                        className="tap text-sm font-semibold text-destructive hover:underline"
                    >
                        {t('dashboard.emergency.open')}
                    </Link>
                    <ReadAloudButton
                        text={[emergency.title, emergency.content]
                            .filter(Boolean)
                            .join('. ')}
                    />
                </div>
            </div>
        </section>
    );
}

export default function ResidentDashboard({
    resident,
    completeness,
    sectors,
    recentApplications,
    matchedPrograms,
    upcomingSchedules = [],
    feed,
    deletionRequest,
    emergencies = [],
}: {
    resident: Resident | null;
    completeness: Completeness;
    sectors: SectorWithReasons[];
    recentApplications: ProgramApplication[];
    matchedPrograms: MatchedPrograms;
    upcomingSchedules?: ProgramSchedule[];
    feed: AppNotification[];
    deletionRequest: {
        status: 'pending' | 'approved' | 'rejected';
        admin_remarks: string | null;
    } | null;
    emergencies?: Emergency[];
}) {
    const { t } = useTranslation();
    const barangay = usePage().props.auth?.barangay?.name;
    const [openId, setOpenId] = useState<number | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    // A program is read in a pop-up so the dashboard stays where it is.
    const openProgram = (programId: number) => {
        setOpenId(programId);
        setDialogOpen(true);
    };

    return (
        <>
            <Head title="Dashboard" />
            <ProgramDialog
                programId={openId}
                open={dialogOpen}
                onOpenChange={setDialogOpen}
            />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                {emergencies.map((emergency) => (
                    <EmergencyAlert key={emergency.id} emergency={emergency} />
                ))}
                <WelcomeBand
                    greeting={resident ? t(greetingKey()) : undefined}
                    title={
                        resident
                            ? `${resident.first_name}! 👋`
                            : t('dashboard.welcomeGeneric')
                    }
                    subtitle={t('dashboard.subtitle')}
                    place={[barangay, today()].filter(Boolean).join('\n')}
                >
                    {resident ? (
                        <div className="space-y-2">
                            <p className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-sm font-semibold text-[#17795a]">
                                    <BadgeCheck
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t('dashboard.verified')}
                                </span>
                                <span className="text-sm">
                                    {t('dashboard.residentId')}:{' '}
                                    <strong>
                                        {formatResidentId(resident.resident_id)}
                                    </strong>
                                </span>
                            </p>
                            <Button
                                asChild
                                size="lg"
                                variant="secondary"
                                className="mt-2 bg-white text-brand-navy hover:bg-white/90"
                            >
                                <Link href="/my-id" prefetch>
                                    <IdCard
                                        className="size-5"
                                        aria-hidden="true"
                                    />{' '}
                                    {t('dashboard.showId')}
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <div className="space-y-2">
                            <p className="max-w-2xl font-medium">
                                {t('common.notLinked')}
                            </p>
                            <p>
                                <span className="inline-flex rounded-full bg-warning px-3 py-1 text-sm font-semibold text-warning-foreground">
                                    {t('dashboard.pendingProfiling')}
                                </span>
                            </p>
                        </div>
                    )}
                </WelcomeBand>

                {resident && (
                    <>
                        {deletionRequest?.status === 'pending' && (
                            <Card className="border-amber-500/40 bg-amber-500/10">
                                <CardContent className="space-y-1 py-4">
                                    <p className="font-medium">
                                        Account Deletion Request Pending
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Your account deletion request is
                                        currently being reviewed by an
                                        administrator.
                                    </p>
                                </CardContent>
                            </Card>
                        )}
                        {deletionRequest?.status === 'rejected' && (
                            <Card className="border-destructive/30 bg-destructive/5">
                                <CardContent className="space-y-1 py-4">
                                    <p className="font-medium">
                                        Account Deletion Request Rejected
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Your account will remain active.
                                        {deletionRequest.admin_remarks
                                            ? ` ${deletionRequest.admin_remarks}`
                                            : ''}
                                    </p>
                                </CardContent>
                            </Card>
                        )}
                        {/* One column on phones, in the order a resident acts: the services they came
                            for, dates not to miss, how their applications stand, programs to apply to,
                            then the rest. On wide screens the profile cards sit in a column on the right. */}
                        <ServicesCard />
                        {upcomingSchedules.length > 0 && (
                            <UpcomingSchedulesCard
                                schedules={upcomingSchedules}
                            />
                        )}
                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            <div className="min-w-0 space-y-4 lg:col-span-2">
                                {/* Shown once there is something to follow; until then Programs for you invites them. */}
                                {recentApplications.length > 0 && (
                                    <ApplicationsCard
                                        applications={recentApplications}
                                        schedules={upcomingSchedules}
                                        onOpen={openProgram}
                                    />
                                )}
                                <ProgramsForYouCard
                                    matched={matchedPrograms}
                                    onOpen={openProgram}
                                />
                                <FeedCard feed={feed} />
                            </div>
                            <div className="min-w-0 space-y-4">
                                <ProfileCompletenessCard
                                    completeness={completeness}
                                    hasHousehold={Boolean(
                                        resident.household_id,
                                    )}
                                />
                                <ResidencyYears resident={resident} />
                                <SectorsCard sectors={sectors} />
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

ResidentDashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
