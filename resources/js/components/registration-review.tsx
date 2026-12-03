import { Link } from '@inertiajs/react';
import {
    Bell,
    CircleAlert,
    CircleCheck,
    FileText,
    LogOut,
    Paperclip,
    Pencil,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { describeAddress } from '@/components/address-picker';
import type { AddressValue } from '@/components/address-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Translate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';

/*
 * The two screens around sending the online registration form (pages/registration-form.tsx):
 * "Check your answers" before it goes, so a mistake is caught by the resident instead of staff,
 * and "Your form was sent" after, so nobody has to guess whether it went. Both are plain
 * summaries; the form itself stays on the page underneath, hidden, so nothing typed is lost.
 */

export type ReviewRow = { label: string; value: ReactNode };

export type ReviewSection = {
    /** The form section an Edit link returns to. */
    id: string;
    title: string;
    rows: ReviewRow[];
};

/** "March 5, 1990" from "1990-03-05", or "March 2027" from "2027-03", in the reader's language. */
export function formatDay(value: string, t: Translate): string {
    const match = /^(\d{4})-(\d{2})(?:-(\d{2}))?$/.exec(value);

    if (!match) {
        return value;
    }

    const [, year, month, day] = match;
    const name = t(`date.month${Number(month)}`);

    return day ? `${name} ${Number(day)}, ${year}` : `${name} ${year}`;
}

/** An address picked from the lists, written out in words once the names have loaded. */
export function AddressText({
    value,
    fallback,
}: {
    value: AddressValue;
    /** Shown while the names load, or for an older address typed as text. */
    fallback: string;
}) {
    const [text, setText] = useState('');
    // Plain values, so a new object with the same address does not look it up again.
    const { region, province, city, barangay, street, zip } = value;

    useEffect(() => {
        let current = true;

        void describeAddress({
            region,
            province,
            city,
            barangay,
            street,
            zip,
        }).then((described) => {
            if (current) {
                setText(described);
            }
        });

        return () => {
            current = false;
        };
    }, [region, province, city, barangay, street, zip]);

    return <>{text || fallback}</>;
}

export function ReviewScreen({
    sections,
    missing,
    onEdit,
    onBack,
    onConfirm,
    confirmLabel,
    processing,
    t,
}: {
    sections: ReviewSection[];
    /** Sections where something required is still empty. */
    missing: { id: string; label: string }[];
    onEdit: (sectionId: string) => void;
    onBack: () => void;
    onConfirm: () => void;
    confirmLabel: string;
    processing: boolean;
    t: Translate;
}) {
    return (
        <section aria-labelledby="review-title" className="space-y-4">
            <div>
                <h2
                    id="review-title"
                    tabIndex={-1}
                    className="text-lg font-semibold tracking-tight outline-none"
                >
                    {t('review.title')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('review.intro')}
                </p>
            </div>

            {missing.length > 0 && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-lg border border-warning/50 bg-warning/5 p-4 text-sm"
                >
                    <CircleAlert className="mt-0.5 size-5 shrink-0 text-warning-text" />
                    <div className="space-y-2">
                        <p className="font-medium">{t('review.missing')}</p>
                        <div className="flex flex-wrap gap-2">
                            {missing.map((part) => (
                                <Button
                                    key={part.id}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => onEdit(part.id)}
                                >
                                    <Pencil className="size-3.5" />
                                    {part.label}
                                </Button>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {sections.map((section) => (
                <Card key={section.id} className="gap-3 py-5">
                    <CardHeader className="flex flex-row items-center justify-between gap-3 px-5">
                        <CardTitle className="text-base">
                            {section.title}
                        </CardTitle>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => onEdit(section.id)}
                            aria-label={`${t('review.edit')}: ${section.title}`}
                        >
                            <Pencil className="size-3.5" />
                            {t('review.edit')}
                        </Button>
                    </CardHeader>
                    <CardContent className="px-5">
                        <dl className="divide-y">
                            {section.rows.map((row) => (
                                <div
                                    key={row.label}
                                    className="grid gap-0.5 py-2.5 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] sm:gap-4"
                                >
                                    <dt className="text-sm text-muted-foreground">
                                        {row.label}
                                    </dt>
                                    <dd className="min-w-0 text-sm font-medium break-words">
                                        {row.value === null ||
                                        row.value === undefined ||
                                        row.value === '' ? (
                                            <span className="font-normal text-muted-foreground italic">
                                                {t('review.notGiven')}
                                            </span>
                                        ) : (
                                            row.value
                                        )}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </CardContent>
                </Card>
            ))}

            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    onClick={onBack}
                    className="h-12"
                >
                    {t('review.back')}
                </Button>
                <Button
                    type="button"
                    size="lg"
                    onClick={onConfirm}
                    disabled={processing}
                    className="h-12 text-base"
                >
                    {confirmLabel}
                </Button>
            </div>
        </section>
    );
}

/** The documents of one kind as they will stand after sending. */
export function DocumentList({
    sending,
    kept,
    t,
}: {
    sending: File[];
    kept: string[];
    t: Translate;
}) {
    if (sending.length === 0 && kept.length === 0) {
        return null;
    }

    return (
        <ul className="space-y-1">
            {kept.map((name) => (
                <li key={`kept-${name}`} className="flex items-center gap-2">
                    <FileText className="size-4 shrink-0 text-muted-foreground" />
                    <span className="min-w-0 truncate">{name}</span>
                    <span className="shrink-0 text-xs font-normal text-muted-foreground">
                        {t('rbi.sent')}
                    </span>
                </li>
            ))}
            {sending.map((file, index) => (
                <li
                    key={`new-${file.name}-${index}`}
                    className="flex items-center gap-2"
                >
                    <Paperclip className="size-4 shrink-0 text-primary" />
                    <span className="min-w-0 truncate">{file.name}</span>
                    <span className="shrink-0 text-xs font-normal text-muted-foreground">
                        {t('review.sendingNow')}
                    </span>
                </li>
            ))}
        </ul>
    );
}

export function SentScreen({
    barangayName,
    sentAt,
    unsentChanges,
    onView,
    t,
}: {
    barangayName: string | null;
    sentAt: string | null;
    /** A draft of changes not sent yet came back on this device. */
    unsentChanges: boolean;
    onView: () => void;
    t: Translate;
}) {
    const steps = [t('sent.step1'), t('sent.step2'), t('sent.step3')];

    return (
        <section
            aria-labelledby="sent-title"
            className="mx-auto max-w-xl space-y-5 py-4"
        >
            <div className="flex flex-col items-center gap-3 text-center">
                <CircleCheck
                    aria-hidden="true"
                    className="size-16 text-success"
                    strokeWidth={1.75}
                />
                <h2
                    id="sent-title"
                    tabIndex={-1}
                    className="text-2xl font-semibold tracking-tight outline-none"
                >
                    {t('sent.title')}
                </h2>
                {sentAt && (
                    <p className="text-muted-foreground">
                        {t('sent.when', {
                            barangay: barangayName ?? t('sent.yourBarangay'),
                            date: sentAt,
                        })}
                    </p>
                )}
            </div>

            {unsentChanges && (
                <div className="flex gap-3 rounded-lg border border-info/30 bg-info/5 p-4 text-sm">
                    <CircleAlert className="mt-0.5 size-5 shrink-0 text-info-text" />
                    <div className="space-y-2">
                        <p>{t('sent.unsent')}</p>
                        <Button type="button" size="sm" onClick={onView}>
                            {t('sent.continue')}
                        </Button>
                    </div>
                </div>
            )}

            <Card className="gap-3 py-5">
                <CardHeader className="px-5">
                    <CardTitle className="text-base">
                        {t('sent.nextTitle')}
                    </CardTitle>
                </CardHeader>
                <CardContent className="px-5">
                    <ol className="space-y-3">
                        {steps.map((step, index) => (
                            <li key={step} className="flex gap-3 text-sm">
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                                        'bg-primary/10 text-primary',
                                    )}
                                >
                                    {index + 1}
                                </span>
                                <span className="pt-0.5">{step}</span>
                            </li>
                        ))}
                    </ol>
                </CardContent>
            </Card>

            <div className="flex flex-col gap-3">
                <Button
                    type="button"
                    size="lg"
                    onClick={onView}
                    className="h-12 text-base"
                >
                    <Pencil className="size-4" />
                    {t('sent.view')}
                </Button>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Button
                        asChild
                        variant="outline"
                        size="lg"
                        className="h-12"
                    >
                        <Link href="/notifications">
                            <Bell className="size-4" />
                            {t('notifications.title')}
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant="outline"
                        size="lg"
                        className="h-12"
                    >
                        <Link href={logout()} as="button">
                            <LogOut className="size-4" />
                            {t('rbi.logout')}
                        </Link>
                    </Button>
                </div>
            </div>
        </section>
    );
}
