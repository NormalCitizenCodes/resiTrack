import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    CalendarClock,
    CheckCheck,
    ClipboardCheck,
    ClipboardList,
    CopyCheck,
    FileText,
    HandHeart,
    Info,
    KeyRound,
    Megaphone,
    MessageSquareWarning,
    Siren,
    UserCheck,
    UserX,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { useIsMobile } from '@/hooks/use-mobile';
import { useRelativeDate } from '@/hooks/use-relative-date';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

const BELL =
    'relative inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground';

/** The two props the dropdown shows. Asking for only these keeps the page it sits on untouched. */
const ONLY = ['recentNotifications', 'unreadNotifications'];

type Tone = 'info' | 'success' | 'warning' | 'danger';

/** The round tile behind each icon. Status tokens only, so both themes stay readable. */
const TONE: Record<Tone, string> = {
    info: 'bg-info/15 text-info-text',
    success: 'bg-success/15 text-success-text',
    warning: 'bg-warning/15 text-warning-text',
    danger: 'bg-destructive/10 text-destructive',
};

/**
 * One icon per kind of notification, the same ones the sidebar uses for that part of the app, so
 * the list can be scanned by shape before any word is read.
 */
const LOOK: Record<string, { icon: LucideIcon; tone: Tone }> = {
    emergency: { icon: Siren, tone: 'danger' },
    announcement: { icon: Megaphone, tone: 'info' },
    program_match: { icon: HandHeart, tone: 'info' },
    program_schedule: { icon: CalendarClock, tone: 'info' },
    duplicate_alert: { icon: CopyCheck, tone: 'warning' },
    profiling_required: { icon: ClipboardList, tone: 'warning' },
    profiling_completed: { icon: ClipboardCheck, tone: 'success' },
    document_request: { icon: FileText, tone: 'info' },
    concern: { icon: MessageSquareWarning, tone: 'warning' },
    account_deletion: { icon: UserX, tone: 'warning' },
    account_reactivation: { icon: UserCheck, tone: 'success' },
    password_recovery: { icon: KeyRound, tone: 'warning' },
    system: { icon: Info, tone: 'info' },
};

const PLAIN_LOOK: { icon: LucideIcon; tone: Tone } = {
    icon: Bell,
    tone: 'info',
};

/** Some saved titles begin with a picture character. The icon tile already does that job here. */
function withoutLeadingEmoji(title: string): string {
    const trimmed = title.replace(
        /^[\p{Extended_Pictographic}\p{Emoji_Modifier}️‍\s]+/u,
        '',
    );

    return trimmed === '' ? title : trimmed;
}

function BellIcon({ unread }: { unread: number }) {
    return (
        <>
            <Bell className="size-5" />
            {unread > 0 && (
                <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-medium text-white">
                    {unread > 9 ? '9+' : unread}
                </span>
            )}
        </>
    );
}

/**
 * The header bell, with an unread count fed by the `unreadNotifications` shared prop.
 *
 * Staff at a computer get a dropdown of the newest few, so a glance does not take them off the
 * record they are working on. Residents, and anyone on a phone or tablet, go to the full page: a
 * small floating list is hard to read and tap at large text sizes, and the page has read-aloud.
 */
export function NotificationBell() {
    const { props } = usePage();
    const unread = props.unreadNotifications ?? 0;
    const isResident = props.auth.user?.role === 'resident';
    const isMobile = useIsMobile();
    const label = `Notifications${unread > 0 ? ` (${unread} unread)` : ''}`;

    useEffect(() => {
        const refreshUnreadCount = window.setInterval(() => {
            router.reload({ only: ['unreadNotifications'] });
        }, 15000);

        return () => window.clearInterval(refreshUnreadCount);
    }, []);

    if (isResident || isMobile) {
        return (
            <Link href="/notifications" className={BELL} aria-label={label}>
                <BellIcon unread={unread} />
            </Link>
        );
    }

    return <NotificationDropdown unread={unread} label={label} />;
}

function NotificationDropdown({
    unread,
    label,
}: {
    unread: number;
    label: string;
}) {
    const { t } = useTranslation();
    const formatDate = useRelativeDate();
    const recent = usePage().props.recentNotifications;
    const [open, setOpen] = useState(false);

    const onOpenChange = (next: boolean) => {
        setOpen(next);

        if (next) {
            router.reload({ only: ONLY });
        }
    };

    const markRead = (id: number, then?: () => void) => {
        router.post(
            `/notifications/${id}/read`,
            {},
            {
                only: ONLY,
                preserveScroll: true,
                preserveState: true,
                onSuccess: then,
            },
        );
    };

    const markAllRead = () => {
        router.post(
            '/notifications/read-all',
            {},
            { only: ONLY, preserveScroll: true, preserveState: true },
        );
    };

    return (
        <DropdownMenu open={open} onOpenChange={onOpenChange}>
            <DropdownMenuTrigger asChild>
                <button type="button" className={BELL} aria-label={label}>
                    <BellIcon unread={unread} />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={8}
                className="w-[26rem] rounded-xl p-0 shadow-lg"
            >
                <div className="flex items-center justify-between gap-2 px-4 pt-3 pb-2">
                    <div className="flex items-baseline gap-2">
                        <p className="text-base font-semibold tracking-tight">
                            {t('notifications.title')}
                        </p>
                        {unread > 0 && (
                            <span className="text-xs font-medium text-muted-foreground">
                                {t('notifications.unread', { count: unread })}
                            </span>
                        )}
                    </div>
                    {/* A menu item, not a plain button, so the arrow keys reach it. */}
                    {unread > 0 && (
                        <DropdownMenuItem
                            className="cursor-pointer px-2 py-1 text-xs font-medium text-primary focus:text-primary"
                            onSelect={(event) => {
                                event.preventDefault();
                                markAllRead();
                            }}
                        >
                            <CheckCheck className="size-3.5 text-current" />
                            {t('notifications.markAllRead')}
                        </DropdownMenuItem>
                    )}
                </div>

                <div className="max-h-[min(27rem,70vh)] [scrollbar-width:thin] space-y-0.5 overflow-y-auto px-2 pb-2">
                    {recent === undefined && (
                        <div className="space-y-4 p-2" aria-hidden="true">
                            {[0, 1, 2].map((row) => (
                                <div key={row} className="flex gap-3">
                                    <Skeleton className="size-9 shrink-0 rounded-full" />
                                    <div className="flex-1 space-y-1.5 pt-0.5">
                                        <Skeleton className="h-4 w-3/4" />
                                        <Skeleton className="h-3 w-full" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    {recent?.length === 0 && (
                        <div className="flex flex-col items-center gap-3 px-3 py-10 text-center text-sm text-muted-foreground">
                            <span className="flex size-11 items-center justify-center rounded-full bg-muted">
                                <Bell className="size-5" />
                            </span>
                            {t('notifications.empty')}
                        </div>
                    )}

                    {recent?.map((notification) => {
                        const url = notification.action_url;
                        const look = LOOK[notification.type] ?? PLAIN_LOOK;
                        const Icon = look.icon;
                        const typeLabel = t(
                            `notifications.type.${notification.type}`,
                        );

                        return (
                            <DropdownMenuItem
                                key={notification.id}
                                className={cn(
                                    'items-start gap-3 rounded-lg px-2 py-2.5',
                                    url ? 'cursor-pointer' : 'cursor-default',
                                    !notification.is_read && 'bg-primary/5',
                                )}
                                onSelect={(event) => {
                                    if (url) {
                                        // Already read: go straight there. Unread: mark it on the way.
                                        if (notification.is_read) {
                                            router.visit(url);
                                        } else {
                                            markRead(notification.id, () =>
                                                router.visit(url),
                                            );
                                        }

                                        return;
                                    }

                                    // Nothing to open, so the list stays up and the item is just marked read.
                                    event.preventDefault();

                                    if (!notification.is_read) {
                                        markRead(notification.id);
                                    }
                                }}
                            >
                                <span
                                    className={cn(
                                        'flex size-9 shrink-0 items-center justify-center rounded-full',
                                        TONE[look.tone],
                                    )}
                                    title={typeLabel}
                                >
                                    <Icon
                                        className="size-[1.125rem] text-current"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="min-w-0 flex-1 space-y-0.5">
                                    <span
                                        className={cn(
                                            'line-clamp-2 text-sm leading-snug',
                                            notification.is_read
                                                ? 'text-foreground/80'
                                                : 'font-semibold',
                                        )}
                                    >
                                        <span className="sr-only">
                                            {!notification.is_read &&
                                                'Unread. '}
                                            {typeLabel}:{' '}
                                        </span>
                                        {withoutLeadingEmoji(
                                            notification.title,
                                        )}
                                    </span>
                                    {notification.message && (
                                        <span className="line-clamp-2 text-xs leading-snug text-muted-foreground">
                                            {notification.message}
                                        </span>
                                    )}
                                    <span
                                        className={cn(
                                            'block pt-0.5 text-xs',
                                            notification.is_read
                                                ? 'text-muted-foreground'
                                                : 'font-medium text-primary',
                                        )}
                                    >
                                        {formatDate(notification.created_at)}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        'mt-3.5 size-2 shrink-0 rounded-full',
                                        notification.is_read
                                            ? 'bg-transparent'
                                            : 'bg-primary',
                                    )}
                                    aria-hidden="true"
                                />
                            </DropdownMenuItem>
                        );
                    })}
                </div>

                <div className="border-t p-1.5">
                    <DropdownMenuItem
                        asChild
                        className="cursor-pointer justify-center rounded-lg py-2 text-sm font-medium text-primary focus:text-primary"
                    >
                        <Link href="/notifications">
                            {t('notifications.seeAll')}
                        </Link>
                    </DropdownMenuItem>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
