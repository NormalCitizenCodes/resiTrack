import { Head } from '@inertiajs/react';
import {
    BadgeCheck,
    ChevronRight,
    Download,
    IdCard,
    Info,
    HandHeart,
    LockKeyhole,
    Printer,
    SunMedium,
    TriangleAlert,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { SectorBadge } from '@/components/sector-badges';
import { Card, CardContent } from '@/components/ui/card';
import { useCalendarDate } from '@/hooks/use-relative-date';
import { useTranslation } from '@/hooks/use-translation';
import { downloadIdCardImage } from '@/lib/id-card-image';
import { formatResidentId } from '@/lib/resident-id';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type IdCardData = {
    full_name: string;
    first_name: string;
    last_name: string;
    resident_id: string;
    barangay: string | null;
    city: string | null;
    date_of_birth: string | null;
    sex: string | null;
    is_active: boolean;
    registered_on: string | null;
    sectors: { code: string; name: string }[];
    qr_svg: string;
};

function Field({
    label,
    value,
    mono = false,
}: {
    label: string;
    value: string;
    mono?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div className="min-w-0">
            <dt className="text-[0.7rem] font-medium tracking-wider text-muted-foreground uppercase">
                {label}
            </dt>
            <dd
                className={
                    mono
                        ? 'truncate font-mono text-sm font-semibold'
                        : 'truncate text-sm font-medium'
                }
            >
                {value || t('option.none')}
            </dd>
        </div>
    );
}

/** One of the actions beside the card: an icon, what it does, and an arrow. */
function ActionButton({
    icon: Icon,
    title,
    hint,
    tone,
    onClick,
    busy = false,
}: {
    icon: ComponentType<{ className?: string }>;
    title: string;
    hint: string;
    tone: string;
    onClick: () => void;
    busy?: boolean;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={busy}
            className="group flex w-full items-center gap-3 rounded-xl border bg-card p-4 text-left transition-colors outline-none hover:border-primary/50 hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
        >
            <span
                className={cn(
                    'flex size-11 shrink-0 items-center justify-center rounded-full',
                    tone,
                )}
            >
                <Icon className="size-5" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">{title}</span>
                <span className="block text-xs text-muted-foreground">
                    {hint}
                </span>
            </span>
            <ChevronRight
                className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                aria-hidden="true"
            />
        </button>
    );
}

/** A short note under the card: an icon, a heading and a line of advice. */
function NoteTile({
    icon: Icon,
    title,
    text,
}: {
    icon: ComponentType<{ className?: string }>;
    title: string;
    text: string;
}) {
    return (
        <div className="flex items-start gap-3 rounded-xl border bg-card p-4">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                <Icon className="size-5" />
            </span>
            <div className="min-w-0">
                <p className="text-sm font-semibold">{title}</p>
                <p className="text-xs leading-relaxed text-muted-foreground">
                    {text}
                </p>
            </div>
        </div>
    );
}

export default function MyId({ card }: { card: IdCardData | null }) {
    const { t } = useTranslation();
    const formatDate = useCalendarDate();
    const [saving, setSaving] = useState(false);

    const saveImage = () => {
        if (!card) {
            return;
        }

        setSaving(true);
        void downloadIdCardImage(
            {
                fullName: card.full_name,
                initials:
                    `${card.first_name.charAt(0)}${card.last_name.charAt(0)}`.toUpperCase(),
                residentId: formatResidentId(card.resident_id),
                place: [card.barangay, card.city].filter(Boolean).join(', '),
                qrSvg: card.qr_svg,
                verified: card.is_active,
                fields: [
                    {
                        label: t('id.residentId'),
                        value: formatResidentId(card.resident_id),
                    },
                    {
                        label: t('id.birthdate'),
                        value: formatDate(card.date_of_birth),
                    },
                    {
                        label: t('id.sex'),
                        value: card.sex ? t(`sex.${card.sex}`) : '',
                    },
                    {
                        label: t('id.since'),
                        value: formatDate(card.registered_on),
                    },
                ],
                labels: {
                    card: t('id.cardLabel'),
                    verified: t('dashboard.verified'),
                    scan: t('id.scanHint'),
                    notOfficial: t('id.notOfficial'),
                },
            },
            `resitrack-id-${card.resident_id}.png`,
        ).finally(() => setSaving(false));
    };

    return (
        <>
            <Head title={t('id.title')} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">
                        {t('id.title')}
                    </h1>
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        {t('id.subtitle')}
                    </p>
                </div>

                {!card && (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center text-muted-foreground">
                            <IdCard className="size-10" aria-hidden="true" />
                            <p className="max-w-sm">{t('id.none')}</p>
                        </CardContent>
                    </Card>
                )}

                {card && (
                    <>
                        {!card.is_active && (
                            <div
                                role="alert"
                                className="flex items-start gap-2 rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm text-warning-text"
                            >
                                <TriangleAlert
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {t('id.inactive')}
                            </div>
                        )}

                        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                            <div className="min-w-0 space-y-3">
                                {/* The card itself: shaped and laid out like a physical ID so staff
                                    recognise it at a glance, but branded resiTrack, never a government seal. */}
                                <article
                                    aria-label={t('id.cardLabel')}
                                    className="id-print overflow-hidden rounded-2xl border bg-card shadow-lg shadow-brand-navy/10"
                                >
                                    <header className="relative flex items-center gap-3 overflow-hidden bg-brand-navy bg-brand-gradient px-5 py-4 text-white">
                                        {/* The brand wave, as on the logo. */}
                                        <svg
                                            aria-hidden="true"
                                            viewBox="0 0 400 80"
                                            preserveAspectRatio="none"
                                            className="pointer-events-none absolute inset-y-0 right-0 h-full w-1/2"
                                        >
                                            <path
                                                d="M120 80 C 220 64, 300 20, 400 14 V80Z"
                                                fill="var(--color-brand-green)"
                                                opacity="0.9"
                                            />
                                            <path
                                                d="M190 80 C 270 70, 330 40, 400 36 V80Z"
                                                fill="var(--color-brand-cyan)"
                                                opacity="0.85"
                                            />
                                        </svg>
                                        <AppLogoIcon className="relative size-10 shrink-0 rounded-md bg-white/95 p-1" />
                                        <div className="relative min-w-0">
                                            <p className="text-xs font-semibold tracking-[0.18em] text-brand-cyan uppercase">
                                                {t('id.cardLabel')}
                                            </p>
                                            <p className="text-sm leading-snug font-semibold">
                                                {[card.barangay, card.city]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </p>
                                        </div>
                                    </header>

                                    <div className="grid gap-5 p-5 sm:grid-cols-[1fr_auto]">
                                        <div className="min-w-0 space-y-4">
                                            <div className="flex items-center gap-3">
                                                <span
                                                    aria-hidden="true"
                                                    className="flex size-14 shrink-0 items-center justify-center rounded-full bg-primary/10 text-lg font-bold text-primary"
                                                >
                                                    {`${card.first_name.charAt(0)}${card.last_name.charAt(0)}`.toUpperCase()}
                                                </span>
                                                <div className="min-w-0">
                                                    <p className="text-lg leading-tight font-bold tracking-tight">
                                                        {card.full_name}
                                                    </p>
                                                    {card.is_active && (
                                                        <span className="mt-1 inline-flex items-center gap-1 rounded-full bg-success/15 px-2 py-0.5 text-xs font-semibold text-success-text">
                                                            <BadgeCheck
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            {t(
                                                                'dashboard.verified',
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <dl className="grid grid-cols-2 gap-x-4 gap-y-3">
                                                <div className="col-span-2">
                                                    <Field
                                                        label={t(
                                                            'id.residentId',
                                                        )}
                                                        value={formatResidentId(
                                                            card.resident_id,
                                                        )}
                                                        mono
                                                    />
                                                </div>
                                                <Field
                                                    label={t('id.birthdate')}
                                                    value={formatDate(
                                                        card.date_of_birth,
                                                    )}
                                                />
                                                <Field
                                                    label={t('id.sex')}
                                                    value={
                                                        card.sex
                                                            ? t(
                                                                  `sex.${card.sex}`,
                                                              )
                                                            : ''
                                                    }
                                                />
                                                <Field
                                                    label={t('id.since')}
                                                    value={formatDate(
                                                        card.registered_on,
                                                    )}
                                                />
                                            </dl>

                                            {card.sectors.length > 0 && (
                                                <div>
                                                    <p className="mb-1.5 text-[0.7rem] font-medium tracking-wider text-muted-foreground uppercase">
                                                        {t('id.qualifiesAs')}
                                                    </p>
                                                    <div className="flex flex-wrap gap-1">
                                                        {card.sectors.map(
                                                            (sector) => (
                                                                <SectorBadge
                                                                    key={
                                                                        sector.code
                                                                    }
                                                                    code={
                                                                        sector.code
                                                                    }
                                                                    label={
                                                                        sector.name
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            )}
                                        </div>

                                        {/* White tile in both themes: scanners read dark-on-light best. */}
                                        <figure className="flex flex-col items-center gap-1.5 justify-self-center sm:border-l sm:pl-5">
                                            <div
                                                className="size-44 rounded-lg border bg-white p-2 [&>svg]:size-full"
                                                role="img"
                                                aria-label={`QR code for ${formatResidentId(card.resident_id)}`}
                                                dangerouslySetInnerHTML={{
                                                    __html: card.qr_svg,
                                                }}
                                            />
                                            <figcaption className="text-xs font-medium text-muted-foreground">
                                                {t('id.scanHint')}
                                            </figcaption>
                                        </figure>
                                    </div>

                                    <footer className="border-t bg-muted/40 px-5 py-2.5 text-center text-xs text-muted-foreground">
                                        {t('id.notOfficial')}
                                    </footer>
                                </article>

                                <p className="flex items-center justify-center gap-2 text-center text-sm text-muted-foreground">
                                    <SunMedium
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {t('id.brightness')}
                                </p>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                                <ActionButton
                                    icon={Download}
                                    title={t('id.save')}
                                    hint={t('id.saveHint')}
                                    tone="bg-primary/10 text-primary"
                                    onClick={saveImage}
                                    busy={saving}
                                />
                                <ActionButton
                                    icon={Printer}
                                    title={t('id.print')}
                                    hint={t('id.printHint')}
                                    tone="bg-success/15 text-success-text"
                                    onClick={() => window.print()}
                                />
                            </div>
                        </div>

                        {/* What the card is, said plainly, then two short notes. */}
                        <div className="flex items-start gap-3 rounded-xl border border-info/30 bg-info/10 p-4">
                            <Info
                                className="mt-0.5 size-5 shrink-0 text-info-text"
                                aria-hidden="true"
                            />
                            <div>
                                <p className="text-sm font-semibold">
                                    {t('id.notOfficialTitle')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {t('id.notOfficialText')}
                                </p>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <NoteTile
                                icon={HandHeart}
                                title={t('id.useTitle')}
                                text={t('id.useText', {
                                    barangay: card.barangay ?? '',
                                })}
                            />
                            <NoteTile
                                icon={LockKeyhole}
                                title={t('id.safeTitle')}
                                text={t('id.safeText')}
                            />
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

MyId.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'My ID', href: '/my-id' },
    ],
};
