import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ApplicationActions } from '@/components/application-actions';
import { ProgramDialog } from '@/components/program-dialog';
import { Badge } from '@/components/ui/badge';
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
import { dashboard } from '@/routes';
import type { ProgramApplication } from '@/types';

// The Philippine day as YYYY-MM-DD, so an early-morning application is not listed under the day before.
const manilaDay = (value: string) =>
    new Date(value).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

const STATUS_VARIANT: Record<
    string,
    'secondary' | 'outline' | 'destructive' | 'default'
> = {
    approved: 'secondary',
    pending: 'default',
    rejected: 'destructive',
};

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

                {hasResidentRecord && (
                    <div className="rounded-xl border">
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
                                                {application.program?.title ??
                                                    `Program #${application.program_id}`}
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
                                            {application.applied_at
                                                ? manilaDay(
                                                      application.applied_at,
                                                  )
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    STATUS_VARIANT[
                                                        application.status
                                                    ] ?? 'outline'
                                                }
                                            >
                                                {application.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end">
                                                <ApplicationActions
                                                    application={application}
                                                    programTitle={
                                                        application.program
                                                            ?.title ??
                                                        `Program #${application.program_id}`
                                                    }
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
