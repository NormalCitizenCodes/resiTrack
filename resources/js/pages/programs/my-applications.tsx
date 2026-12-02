import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ApplicationActions } from '@/components/application-actions';
import { ProgramDialog } from '@/components/program-dialog';
import { StatusPill } from '@/components/status-pill';
import type { StatusTone } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { formatDay, humanize } from '@/lib/humanize';
import { dashboard } from '@/routes';
import type { ProgramApplication } from '@/types';

// The Philippine day as YYYY-MM-DD, so an early-morning application is not listed under the day before.
const manilaDay = (value: string) =>
    new Date(value).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

// The same tones as the dashboard's applications card: good news green, waiting grey, declined red.
const STATUS_TONE: Record<string, StatusTone> = {
    approved: 'good',
    pending: 'waiting',
    rejected: 'bad',
};

const capitalize = (text: string) =>
    text.charAt(0).toUpperCase() + text.slice(1);

export default function MyApplications({
    applications,
    hasResidentRecord,
}: {
    applications: ProgramApplication[];
    hasResidentRecord: boolean;
}) {
    const { t } = useTranslation();
    const [openId, setOpenId] = useState<number | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);

    const show = (programId: number) => {
        setOpenId(programId);
        setDialogOpen(true);
    };

    const titleOf = (application: ProgramApplication) =>
        application.program?.title ?? `Program #${application.program_id}`;

    // The status in the reader's language, or the plain word when a new status has no translation yet.
    const statusLabel = (status: string) => {
        const translated = t(`common.${status}`);

        return translated === `common.${status}`
            ? (humanize(status) ?? status)
            : capitalize(translated);
    };

    const appliedOn = (application: ProgramApplication) =>
        application.applied_at
            ? formatDay(manilaDay(application.applied_at))
            : null;

    return (
        <>
            <Head title="My Applications" />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {t('programs.myApplications.title')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('programs.myApplications.subtitle')}
                    </p>
                </div>

                {!hasResidentRecord && (
                    <Card>
                        <CardContent className="py-8 text-center text-muted-foreground">
                            {t('common.notLinked')}
                        </CardContent>
                    </Card>
                )}

                {/* A phone has no room for five columns, and the status is the point of this page,
                    so there each application is its own card with the status beside the name. */}
                {hasResidentRecord && (
                    <ul className="space-y-3 md:hidden">
                        {applications.length === 0 && (
                            <li className="rounded-xl border bg-card px-4 py-8 text-center text-muted-foreground">
                                {t('programs.myApplications.empty')}{' '}
                                <Link
                                    href="/programs"
                                    className="tap text-primary hover:underline"
                                >
                                    {t('programs.myApplications.browse')}
                                </Link>
                            </li>
                        )}
                        {applications.map((application) => {
                            const applied = appliedOn(application);

                            return (
                                <li
                                    key={application.id}
                                    className="rounded-xl border bg-card p-4 shadow-xs"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <h2 className="min-w-0 text-base leading-snug font-semibold">
                                            {titleOf(application)}
                                        </h2>
                                        <StatusPill
                                            tone={
                                                STATUS_TONE[
                                                    application.status
                                                ] ?? 'done'
                                            }
                                            className="mt-0.5"
                                        >
                                            {statusLabel(application.status)}
                                        </StatusPill>
                                    </div>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {[
                                            application.program?.agency
                                                ?.agency_type,
                                            applied
                                                ? t(
                                                      'dashboard.applications.applied',
                                                      { date: applied },
                                                  )
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    {application.notes && (
                                        <p className="mt-2 line-clamp-3 text-sm">
                                            {application.notes}
                                        </p>
                                    )}
                                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                show(application.program_id)
                                            }
                                        >
                                            {t('programs.viewDetails')}
                                        </Button>
                                        <ApplicationActions
                                            application={application}
                                            programTitle={titleOf(application)}
                                        />
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {hasResidentRecord && (
                    <div className="hidden rounded-xl border md:block">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('programs.myApplications.program')}
                                    </TableHead>
                                    <TableHead>
                                        {t('programs.myApplications.agency')}
                                    </TableHead>
                                    <TableHead>
                                        {t('programs.myApplications.applied')}
                                    </TableHead>
                                    <TableHead>
                                        {t('programs.status')}
                                    </TableHead>
                                    <TableHead className="text-right">
                                        <span className="sr-only">
                                            {t('programs.editApplication')}
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {applications.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            {t('programs.myApplications.empty')}{' '}
                                            <Link
                                                href="/programs"
                                                className="tap text-primary hover:underline"
                                            >
                                                {t(
                                                    'programs.myApplications.browse',
                                                )}
                                            </Link>
                                        </TableCell>
                                    </TableRow>
                                )}
                                {applications.map((application) => (
                                    <TableRow key={application.id}>
                                        <TableCell className="font-medium">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    show(application.program_id)
                                                }
                                                className="tap text-left underline-offset-4 hover:underline"
                                            >
                                                {titleOf(application)}
                                            </button>
                                            {application.notes && (
                                                <p className="mt-0.5 line-clamp-1 text-xs font-normal text-muted-foreground">
                                                    {application.notes}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {application.program?.agency
                                                ?.agency_type ??
                                                t('option.none')}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {appliedOn(application) ?? ''}
                                        </TableCell>
                                        <TableCell>
                                            <StatusPill
                                                tone={
                                                    STATUS_TONE[
                                                        application.status
                                                    ] ?? 'done'
                                                }
                                            >
                                                {statusLabel(
                                                    application.status,
                                                )}
                                            </StatusPill>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end">
                                                <ApplicationActions
                                                    application={application}
                                                    programTitle={titleOf(
                                                        application,
                                                    )}
                                                    compact
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                <ProgramDialog
                    programId={openId}
                    open={dialogOpen}
                    onOpenChange={setDialogOpen}
                />
            </div>
        </>
    );
}

MyApplications.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'My Applications', href: '/my-applications' },
    ],
};
