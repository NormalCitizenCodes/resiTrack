import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    CircleStop,
    HandHeart,
    HeartPulse,
    Info,
    Megaphone,
    Pencil,
    Pin,
    PinOff,
    Plus,
    Search,
    Siren,
    Trash2,
    X,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { useEffect, useRef, useState } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import { ReadAloudButton } from '@/components/read-aloud-button';
import { SectorBadges } from '@/components/sector-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useLongDate, useRelativeDate } from '@/hooks/use-relative-date';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Announcement, Paginated } from '@/types';

type Category = 'emergency' | 'program' | 'event' | 'health' | 'general';

// Each type's icon and colors. Emergency is red so it reads as urgent at a glance.
const ANNOUNCEMENT_TYPES: Record<
    Category,
    { icon: ComponentType<{ className?: string }>; tile: string; badge: string }
> = {
    emergency: {
        icon: Siren,
        tile: 'bg-destructive/10 text-destructive',
        badge: 'bg-destructive/10 text-destructive',
    },
    program: {
        icon: HandHeart,
        tile: 'bg-primary/10 text-primary',
        badge: 'bg-primary/10 text-primary',
    },
    event: {
        icon: CalendarDays,
        tile: 'bg-purple-500/10 text-purple-600 dark:text-purple-300',
        badge: 'bg-purple-500/10 text-purple-700 dark:text-purple-300',
    },
    health: {
        icon: HeartPulse,
        tile: 'bg-success/15 text-success-text',
        badge: 'bg-success/15 text-success-text',
    },
    general: {
        icon: Info,
        tile: 'bg-muted text-muted-foreground',
        badge: 'bg-muted text-muted-foreground',
    },
};

const typeOf = (announcement: Announcement): Category =>
    (announcement.category as Category) in ANNOUNCEMENT_TYPES
        ? (announcement.category as Category)
        : 'general';

function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

/** One post: its type, title, a short preview that opens to the full text, and who posted it when. */
function AnnouncementCard({
    announcement,
    canManage,
    isResident,
    onRemove,
    onEnd,
}: {
    announcement: Announcement;
    canManage: boolean;
    /** Only residents keep their own read and pinned marks. */
    isResident: boolean;
    onRemove: (announcement: Announcement) => void;
    onEnd: (announcement: Announcement) => void;
}) {
    const { t } = useTranslation();
    const formatDate = useRelativeDate();
    const formatLongDate = useLongDate();
    const [open, setOpen] = useState(false);
    const type = typeOf(announcement);
    const style = ANNOUNCEMENT_TYPES[type];
    const content = announcement.content ?? '';
    const text = useRef<HTMLParagraphElement>(null);
    // Offer "Read more" only when two lines actually cut the text off at this width.
    const [long, setLong] = useState(false);

    useEffect(() => {
        const element = text.current;

        if (!element || open) {
            return;
        }

        const measure = () =>
            setLong(element.scrollHeight > element.clientHeight + 1);
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => observer.disconnect();
    }, [content, open]);
    const author = announcement.author?.name ?? 'Barangay';
    const emergency = type === 'emergency';
    // A city-wide post shows to barangay admins too, but only the super admin changes it.
    const canEdit = canManage && announcement.can_edit !== false;
    const active = announcement.is_active !== false;
    const unread = isResident && !announcement.is_read;
    const read = isResident && Boolean(announcement.is_read);
    const pinned = isResident && Boolean(announcement.is_pinned);

    // Opening or touching a post counts as reading it. Only the first time is sent.
    const markRead = () => {
        if (!unread) {
            return;
        }

        router.post(
            `/announcements/${announcement.id}/read`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    const togglePin = () => {
        router.post(
            `/announcements/${announcement.id}/pin`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <Card
            onClick={markRead}
            className={cn(
                'gap-0 py-0 transition-colors',
                emergency && 'border-destructive/40 bg-destructive/5',
                // Unread posts stand out; read ones fade back so what is new is easy to find.
                unread &&
                    !emergency &&
                    'border-primary/50 bg-primary/5 ring-1 ring-primary/30',
                read && !emergency && 'bg-muted/40 text-muted-foreground',
                read && emergency && 'bg-transparent',
            )}
            data-read={read ? 'true' : undefined}
        >
            <CardContent
                className={cn('flex gap-4 p-4 sm:p-5', read && 'opacity-70')}
            >
                {/* On a phone the tile took a fifth of the width and broke titles into three
                    lines; the coloured type label beside it already says what kind of post it is. */}
                <span
                    className={cn(
                        'hidden size-12 shrink-0 items-center justify-center rounded-xl sm:flex',
                        style.tile,
                    )}
                    aria-hidden="true"
                >
                    <style.icon className="size-6" />
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <span
                                    className={cn(
                                        'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold',
                                        style.badge,
                                    )}
                                >
                                    {t(`announcements.type.${type}`)}
                                </span>
                                {unread && (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground">
                                        <span
                                            className="size-1.5 rounded-full bg-primary-foreground"
                                            aria-hidden="true"
                                        />
                                        {t('announcements.unread')}
                                    </span>
                                )}
                                {pinned && (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-semibold text-warning-text">
                                        <Pin className="size-3" />
                                        {t('announcements.pinned')}
                                    </span>
                                )}
                                {announcement.barangay_id === null && (
                                    <Badge variant="outline">
                                        {t('announcements.cityWide')}
                                    </Badge>
                                )}
                                {announcement.sectors &&
                                announcement.sectors.length > 0 ? (
                                    <SectorBadges
                                        sectors={announcement.sectors}
                                    />
                                ) : (
                                    <Badge
                                        variant="outline"
                                        className="text-muted-foreground"
                                    >
                                        {t('announcements.allResidents')}
                                    </Badge>
                                )}
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-1">
                            {!canManage && (
                                <ReadAloudButton
                                    text={`${announcement.title}. ${content}`}
                                />
                            )}
                            {isResident && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={(event) => {
                                        // Pinning is not reading: keep the click away from the card.
                                        event.stopPropagation();
                                        togglePin();
                                    }}
                                    aria-pressed={pinned}
                                    aria-label={`${pinned ? t('announcements.unpin') : t('announcements.pin')}: ${announcement.title}`}
                                    title={
                                        pinned
                                            ? t('announcements.unpin')
                                            : t('announcements.pin')
                                    }
                                    className={cn(
                                        pinned && 'text-warning-text',
                                    )}
                                >
                                    {pinned ? (
                                        <PinOff className="size-4" />
                                    ) : (
                                        <Pin className="size-4" />
                                    )}
                                </Button>
                            )}
                            {canEdit && emergency && active && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    onClick={() => onEnd(announcement)}
                                >
                                    <CircleStop className="size-4" />
                                    End now
                                </Button>
                            )}
                            {canEdit && (
                                <>
                                    <Button
                                        asChild
                                        variant="ghost"
                                        size="sm"
                                        aria-label={`Edit ${announcement.title}`}
                                    >
                                        <Link
                                            href={`/announcements/${announcement.id}/edit`}
                                        >
                                            <Pencil className="size-4" />
                                        </Link>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        aria-label={`Delete ${announcement.title}`}
                                        onClick={() => onRemove(announcement)}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                    {/* Below the labels and buttons, so the title has the card's full width. */}
                    <h2 className="mt-1.5 text-base leading-snug font-semibold sm:text-lg">
                        {announcement.title}
                    </h2>
                    <p
                        ref={text}
                        className={cn(
                            'mt-1 text-sm whitespace-pre-line text-muted-foreground',
                            !open && 'line-clamp-2',
                        )}
                    >
                        {content}
                    </p>
                    {(long || open) && (
                        <button
                            type="button"
                            onClick={() => {
                                markRead();
                                setOpen((value) => !value);
                            }}
                            className="mt-1 py-1 text-sm font-medium text-primary hover:underline"
                            aria-expanded={open}
                        >
                            {open
                                ? t('announcements.showLess')
                                : t('announcements.readMore')}
                        </button>
                    )}
                    <div className="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                        <span className="flex size-6 items-center justify-center rounded-full bg-muted text-[10px] font-semibold text-foreground">
                            {initials(author)}
                        </span>
                        <span className="font-medium text-foreground">
                            {author}
                        </span>
                        <span aria-hidden="true">·</span>
                        <span>{formatDate(announcement.posted_at)}</span>
                        {announcement.edited_at && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span
                                    className="italic"
                                    title={formatLongDate(
                                        announcement.edited_at,
                                    )}
                                >
                                    {t('announcements.edited')}
                                </span>
                            </>
                        )}
                        {announcement.expires_at && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>
                                    {t('announcements.expires', {
                                        date: formatLongDate(
                                            announcement.expires_at,
                                        ),
                                    })}
                                </span>
                            </>
                        )}
                        {read && (
                            <span className="ml-auto inline-flex items-center gap-1">
                                <Check className="size-3.5" />
                                {t('announcements.read')}
                            </span>
                        )}
                        {unread && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="ml-auto h-7"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    markRead();
                                }}
                            >
                                <Check className="size-3.5" />
                                {t('announcements.markRead')}
                            </Button>
                        )}
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

export default function AnnouncementsIndex({
    announcements,
    canManage,
    categories,
    filters,
    barangayName,
}: {
    announcements: Paginated<Announcement>;
    canManage: boolean;
    categories: Category[];
    filters: { type: Category | null; search: string };
    barangayName: string | null;
}) {
    const { t } = useTranslation();
    const isResident = usePage().props.auth.user?.role === 'resident';
    const [search, setSearch] = useState(filters.search ?? '');

    const visit = (next: { type?: string | null; search?: string }) => {
        const params = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get('/announcements', params, {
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

    // Clears an emergency now instead of waiting for its expiry date.
    const end = (announcement: Announcement) => {
        void confirmDialog({
            title: `End "${announcement.title}"?`,
            description:
                "The red alert disappears from every resident's dashboard and moves down the list.",
            confirmLabel: 'End emergency',
        }).then(
            (ok) =>
                ok &&
                router.post(
                    `/announcements/${announcement.id}/end`,
                    {},
                    { preserveScroll: true },
                ),
        );
    };

    const remove = (announcement: Announcement) => {
        void confirmDialog({
            title: `Delete "${announcement.title}"?`,
            confirmLabel: 'Delete',
            destructive: true,
        }).then(
            (ok) =>
                ok &&
                router.delete(`/announcements/${announcement.id}`, {
                    preserveScroll: true,
                }),
        );
    };

    const filtered = Boolean(filters.type || filters.search);

    return (
        <>
            <Head title="Announcements" />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            {canManage
                                ? 'Announcements'
                                : t('announcements.title')}
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            {canManage
                                ? 'Post updates to your residents. An emergency stays at the top while it lasts.'
                                : barangayName
                                  ? t('announcements.subtitleBarangay', {
                                        barangay: barangayName,
                                    })
                                  : t('announcements.subtitleResident')}
                        </p>
                    </div>
                    {canManage && (
                        <Button asChild>
                            <Link href="/announcements/create">
                                <Plus className="size-4" /> New Announcement
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    {/* Type filter: a row that scrolls sideways on narrow phones. */}
                    <div
                        className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 md:mx-0 md:px-0 md:pb-0"
                        role="group"
                        aria-label={t('announcements.filterLabel')}
                    >
                        {[null, ...categories].map((category) => {
                            const active = (filters.type ?? null) === category;

                            return (
                                <button
                                    key={category ?? 'all'}
                                    type="button"
                                    onClick={() => visit({ type: category })}
                                    aria-pressed={active}
                                    className={cn(
                                        'shrink-0 rounded-full border px-3.5 py-1.5 text-sm font-medium transition-colors',
                                        active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-card hover:bg-accent',
                                    )}
                                >
                                    {t(
                                        `announcements.type.${category ?? 'all'}`,
                                    )}
                                </button>
                            );
                        })}
                    </div>
                    <div className="relative md:w-72">
                        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('announcements.search')}
                            aria-label={t('announcements.search')}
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

                {isResident && announcements.data.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('announcements.unreadHint')}
                    </p>
                )}

                {announcements.data.length === 0 && (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-center text-muted-foreground">
                            <Megaphone className="size-8" />
                            {filtered
                                ? t('announcements.noMatch')
                                : canManage
                                  ? 'No announcements yet.'
                                  : t('announcements.empty')}
                        </CardContent>
                    </Card>
                )}

                <div className="space-y-3">
                    {announcements.data.map((announcement) => (
                        <AnnouncementCard
                            key={announcement.id}
                            announcement={announcement}
                            canManage={canManage}
                            isResident={isResident}
                            onRemove={remove}
                            onEnd={end}
                        />
                    ))}
                </div>

                <DataPagination meta={announcements} />
            </div>
        </>
    );
}

AnnouncementsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Announcements', href: '/announcements' },
    ],
};
