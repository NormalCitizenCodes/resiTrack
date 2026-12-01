import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Ambulance,
    Building2,
    ChevronRight,
    Flame,
    House,
    Info,
    LifeBuoy,
    MessageSquareWarning,
    Phone,
    PhoneCall,
    Plus,
    Shield,
    Siren,
    Trash2,
    Waves,
} from 'lucide-react';
import type {
    ComponentType,
    FormEventHandler,
    ReactNode,
    SVGProps,
} from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Hotline = { id?: number; name: string; number: string; category: string };

const ICONS: Record<string, ComponentType<SVGProps<SVGSVGElement>>> = {
    emergency: Siren,
    police: Shield,
    fire: Flame,
    medical: Ambulance,
    disaster: Waves,
    barangay: House,
    other: Phone,
};

// One color per kind of number, so the urgent ones stand out at a glance.
const TONES: Record<string, string> = {
    emergency: 'bg-destructive/10 text-destructive',
    police: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-300',
    fire: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
    medical: 'bg-primary/10 text-primary',
    disaster: 'bg-cyan-500/10 text-cyan-700 dark:text-cyan-300',
    barangay: 'bg-success/15 text-success-text',
    other: 'bg-muted text-muted-foreground',
};

/** A group of numbers: an icon, a heading and a line saying what they are for. */
function Section({
    icon: Icon,
    title,
    description,
    children,
}: {
    icon: ComponentType<{ className?: string }>;
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-start gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <Icon className="size-5" />
                </span>
                <div className="min-w-0">
                    <CardTitle className="text-lg">{title}</CardTitle>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {description}
                    </p>
                </div>
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

/**
 * Which number to call, for someone in a hurry. Built from the numbers on this page, so a
 * number staff change here changes here too. Fire and police show once the barangay or
 * city has added one.
 */
function HelpPanel({
    hotlines,
    isResident,
}: {
    hotlines: Hotline[];
    isResident: boolean;
}) {
    const { t } = useTranslation();
    const first = (category: string) =>
        hotlines.find((hotline) => hotline.category === category);
    const rows = (['emergency', 'medical', 'fire', 'police'] as const)
        .map((category) => ({ category, hotline: first(category) }))
        .filter((row) => row.hotline !== undefined) as {
        category: string;
        hotline: Hotline;
    }[];

    return (
        <Card className="border-primary/30">
            <CardHeader className="flex flex-row items-start gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <LifeBuoy className="size-5" />
                </span>
                <div className="min-w-0">
                    <CardTitle className="text-lg">
                        {t('hotlines.help.title')}
                    </CardTitle>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('hotlines.help.text')}
                    </p>
                </div>
            </CardHeader>
            <CardContent className="space-y-3">
                <ul className="divide-y">
                    {rows.map(({ category, hotline }) => {
                        const Icon = ICONS[category] ?? Phone;

                        // One row per alternate number, so each row dials exactly one number.
                        return numberParts(hotline.number).map((part) => (
                            <li key={`${category}-${part}`}>
                                <a
                                    href={telHref(part)}
                                    className="group flex items-center gap-3 rounded-md py-2.5 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className={cn(
                                            'flex size-10 shrink-0 items-center justify-center rounded-full',
                                            TONES[category],
                                        )}
                                    >
                                        <Icon className="size-5" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-semibold">
                                            {t(`hotlines.help.${category}`)}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {t('hotlines.help.callNumber', {
                                                number: part,
                                            })}{' '}
                                            · {hotline.name}
                                        </span>
                                    </span>
                                    <ChevronRight
                                        className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                        aria-hidden="true"
                                    />
                                </a>
                            </li>
                        ));
                    })}
                    {isResident && (
                        <li>
                            <Link
                                href="/concerns"
                                className="group flex items-center gap-3 rounded-md py-2.5 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-success/15 text-success-text">
                                    <MessageSquareWarning className="size-5" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold">
                                        {t('hotlines.help.concern')}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {t('hotlines.help.concernText')}
                                    </span>
                                </span>
                                <ChevronRight
                                    className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    )}
                </ul>
                <p className="flex items-start gap-2.5 rounded-lg bg-info/10 p-3 text-sm">
                    <Info
                        className="mt-0.5 size-4 shrink-0 text-info-text"
                        aria-hidden="true"
                    />
                    {t('hotlines.help.tip')}
                </p>
            </CardContent>
        </Card>
    );
}

/** Staff may list alternates as "0917 123 4567 / 0918 765 4321"; each part is its own number to dial. */
const numberParts = (number: string) =>
    number
        .split('/')
        .map((part) => part.trim())
        .filter(Boolean);

/** Digits and a leading plus only, which every dialer accepts. Pass a single number part. */
const telHref = (number: string) => `tel:${number.replace(/[^0-9+]/g, '')}`;

function HotlineList({
    hotlines,
    onRemove,
}: {
    hotlines: Hotline[];
    onRemove?: (hotline: Hotline) => void;
}) {
    const { t } = useTranslation();

    return (
        <ul className="divide-y">
            {hotlines.map((hotline) => {
                const Icon = ICONS[hotline.category] ?? Phone;

                return (
                    <li
                        key={hotline.id ?? hotline.number}
                        className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <span
                            className={cn(
                                'flex size-11 shrink-0 items-center justify-center rounded-full',
                                TONES[hotline.category] ?? TONES.other,
                            )}
                            aria-hidden="true"
                        >
                            <Icon className="size-5" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">{hotline.name}</p>
                            <p className="text-sm text-muted-foreground">
                                <span className="font-mono">
                                    {hotline.number}
                                </span>{' '}
                                · {t(`hotlines.category.${hotline.category}`)}
                            </p>
                        </div>
                        {onRemove && hotline.id && (
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={`Remove ${hotline.name}`}
                                onClick={() => onRemove(hotline)}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        )}
                        <CallButtons hotline={hotline} />
                    </li>
                );
            })}
        </ul>
    );
}

function CallButtons({ hotline }: { hotline: Hotline }) {
    const { t } = useTranslation();
    const parts = numberParts(hotline.number);
    const several = parts.length > 1;

    return (
        <div className="flex shrink-0 flex-col items-end gap-1.5">
            {parts.map((part) => (
                <Button key={part} asChild size="sm">
                    <a
                        href={telHref(part)}
                        aria-label={`${t('hotlines.call')} ${hotline.name}, ${part}`}
                    >
                        <PhoneCall className="size-4" aria-hidden="true" />
                        {/* With alternates the number itself tells the buttons apart; otherwise icon only on phones, where the name needs the width. */}
                        {several ? (
                            <span className="font-mono text-xs">{part}</span>
                        ) : (
                            <span className="hidden sm:inline">
                                {t('hotlines.call')}
                            </span>
                        )}
                    </a>
                </Button>
            ))}
        </div>
    );
}

export default function Hotlines({
    national,
    barangayHotlines,
    cityHotlines,
    barangayName,
    canManage,
    manages,
    categories,
}: {
    national: Hotline[];
    barangayHotlines: Hotline[];
    cityHotlines: Hotline[];
    barangayName: string | null;
    canManage: boolean;
    manages: 'city' | 'barangay';
    categories: string[];
}) {
    const { t } = useTranslation();
    const isResident = usePage().props.auth.user?.role === 'resident';
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        number: '',
        category: 'barangay',
    });

    const add: FormEventHandler = (event) => {
        event.preventDefault();
        post('/hotlines', { preserveScroll: true, onSuccess: () => reset() });
    };

    const remove = (hotline: Hotline) => {
        void confirmDialog({
            title: `Remove ${hotline.name}?`,
            description: `${hotline.number} will no longer be shown to residents.`,
            confirmLabel: 'Remove',
            destructive: true,
        }).then(
            (ok) =>
                ok &&
                router.delete(`/hotlines/${hotline.id}`, {
                    preserveScroll: true,
                }),
        );
    };

    return (
        <>
            <Head title={t('hotlines.title')} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {t('hotlines.title')}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        {t('hotlines.subtitle')}
                    </p>
                </div>

                {/* On phones the "which number" guide comes first; on wide screens it sits on the right. */}
                <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <aside className="lg:sticky lg:top-4 lg:order-2">
                        <HelpPanel
                            hotlines={[
                                ...national,
                                ...barangayHotlines,
                                ...cityHotlines,
                            ]}
                            isResident={isResident}
                        />
                    </aside>
                    <div className="min-w-0 space-y-5 lg:order-1">
                        <Section
                            icon={PhoneCall}
                            title={t('hotlines.national')}
                            description={t('hotlines.nationalHint')}
                        >
                            <HotlineList hotlines={national} />
                        </Section>

                        {(barangayName || barangayHotlines.length > 0) && (
                            <Section
                                icon={House}
                                title={
                                    barangayName
                                        ? t('hotlines.barangayTitle', {
                                              barangay: barangayName,
                                          })
                                        : t('hotlines.barangay')
                                }
                                description={t('hotlines.barangayHint')}
                            >
                                {barangayHotlines.length === 0 ? (
                                    <div className="flex items-center gap-4 rounded-lg border border-dashed bg-muted/40 p-4">
                                        <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                            <PhoneCall className="size-6" />
                                        </span>
                                        <div>
                                            <p className="text-sm font-semibold">
                                                {t('hotlines.emptyTitle')}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {t('hotlines.emptyText')}
                                            </p>
                                        </div>
                                    </div>
                                ) : (
                                    <HotlineList
                                        hotlines={barangayHotlines}
                                        onRemove={
                                            canManage && manages === 'barangay'
                                                ? remove
                                                : undefined
                                        }
                                    />
                                )}
                            </Section>
                        )}

                        {cityHotlines.length > 0 && (
                            <Section
                                icon={Building2}
                                title={t('hotlines.city')}
                                description={t('hotlines.cityHint')}
                            >
                                <HotlineList
                                    hotlines={cityHotlines}
                                    onRemove={
                                        canManage && manages === 'city'
                                            ? remove
                                            : undefined
                                    }
                                />
                            </Section>
                        )}

                        {canManage && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {manages === 'city'
                                            ? 'Add a city-wide number'
                                            : `Add a number for ${barangayName ?? 'your barangay'}`}
                                    </CardTitle>
                                    <p className="text-sm text-muted-foreground">
                                        Double-check each number by calling it
                                        first. Residents will dial it in an
                                        emergency.
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={add}
                                        className="grid gap-4 sm:grid-cols-2"
                                    >
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="hotline-name">
                                                Name
                                            </Label>
                                            <Input
                                                id="hotline-name"
                                                value={data.name}
                                                placeholder="e.g. Barangay Hall, City DRRMO"
                                                onChange={(e) =>
                                                    setData(
                                                        'name',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="hotline-number">
                                                Number
                                            </Label>
                                            <Input
                                                id="hotline-number"
                                                inputMode="tel"
                                                value={data.number}
                                                onChange={(e) =>
                                                    setData(
                                                        'number',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={errors.number}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label>Type</Label>
                                            <Select
                                                value={data.category}
                                                onValueChange={(value) =>
                                                    setData('category', value)
                                                }
                                            >
                                                <SelectTrigger className="w-full">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {categories.map(
                                                        (category) => (
                                                            <SelectItem
                                                                key={category}
                                                                value={category}
                                                            >
                                                                {t(
                                                                    `hotlines.category.${category}`,
                                                                )}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={errors.category}
                                            />
                                        </div>
                                        <div className="sm:col-span-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                <Plus className="size-4" /> Add
                                                number
                                            </Button>
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

Hotlines.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Hotlines', href: '/hotlines' },
    ],
};
