import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarClock,
    Clock,
    MapPin,
    UserRound,
} from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';

// Philippine time, so the server and the browser print the same date.
const part = (value: string, options: Intl.DateTimeFormatOptions) =>
    new Date(`${value}:00+08:00`).toLocaleString('en-PH', {
        ...options,
        timeZone: 'Asia/Manila',
    });

const button =
    'mt-3 flex w-full items-center justify-center gap-1.5 rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground transition-colors outline-none hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-white/50';

/**
 * The one thing worth a resident's attention, at the foot of their sidebar: their next claim
 * or payout date, or else how complete their profile is. Nothing when neither applies.
 * Hidden when the sidebar is folded to icons or the screen is short.
 */
export function ResidentSidebarCard() {
    const { t } = useTranslation();
    const card = usePage().props.sidebarCard;

    if (!card) {
        return null;
    }

    return (
        <div className="mx-2 mb-1 rounded-xl border border-white/15 bg-white/10 p-3 text-white group-data-[collapsible=icon]:hidden [@media(max-height:820px)]:hidden">
            {card.type === 'schedule' ? (
                <>
                    <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-white/80 uppercase">
                        <CalendarClock className="size-4" aria-hidden="true" />
                        {t('sidebar.upcoming')}
                    </p>
                    <div className="mt-2.5 flex gap-3">
                        <div className="flex w-12 shrink-0 flex-col items-center justify-center rounded-lg bg-white/15 py-1.5 leading-none">
                            <span className="text-[10px] font-semibold uppercase">
                                {part(card.starts_at, { month: 'short' })}
                            </span>
                            <span className="mt-0.5 text-xl font-bold">
                                {part(card.starts_at, { day: 'numeric' })}
                            </span>
                            <span className="mt-0.5 text-[10px] uppercase">
                                {part(card.starts_at, { weekday: 'short' })}
                            </span>
                        </div>
                        <div className="min-w-0 text-xs leading-snug">
                            <p className="text-sm font-semibold">
                                {card.title}
                            </p>
                            {card.program && (
                                <p className="line-clamp-2 text-white/75">
                                    {card.program}
                                </p>
                            )}
                            <p className="mt-1 flex items-center gap-1 text-white/85">
                                <Clock
                                    className="size-3 shrink-0"
                                    aria-hidden="true"
                                />
                                {part(card.starts_at, {
                                    hour: 'numeric',
                                    minute: '2-digit',
                                })}
                            </p>
                            <p className="flex items-start gap-1 text-white/85">
                                <MapPin
                                    className="mt-0.5 size-3 shrink-0"
                                    aria-hidden="true"
                                />
                                <span className="line-clamp-2">
                                    {card.location}
                                </span>
                            </p>
                        </div>
                    </div>
                    <Link
                        href={`/programs/${card.program_id}`}
                        className={button}
                    >
                        {t('sidebar.viewDetails')}
                        <ArrowRight className="size-4" aria-hidden="true" />
                    </Link>
                </>
            ) : (
                <>
                    <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-white/80 uppercase">
                        <UserRound className="size-4" aria-hidden="true" />
                        {t('dashboard.profile.title')}
                    </p>
                    <p className="mt-2 text-sm font-semibold">
                        {t('dashboard.profile.percentComplete', {
                            percent: card.percent,
                        })}
                    </p>
                    <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-white/20">
                        <div
                            className="h-full rounded-full bg-brand-green"
                            style={{ width: `${card.percent}%` }}
                        />
                    </div>
                    {card.field && (
                        <p className="mt-2 text-xs text-white/80">
                            {t('dashboard.profile.addField', {
                                field: t(`field.${card.field}`).toLowerCase(),
                            })}
                        </p>
                    )}
                    <Link href="/my-profile" className={button}>
                        {t('dashboard.profile.update')}
                        <ArrowRight className="size-4" aria-hidden="true" />
                    </Link>
                </>
            )}
        </div>
    );
}
