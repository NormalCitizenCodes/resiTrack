import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DataPagination } from '@/components/data-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import type { Paginated } from '@/types';

type Registration = {
    id: number;
    name: string;
    email: string | null;
    email_verified_at: string | null;
    created_at: string;
    barangay?: { id: number; name: string } | null;
    submission_status: 'pending' | 'returned' | 'rejected' | null;
    submitted_at: string | null;
};

export default function ResidentRegistrations({
    registrations,
    filters,
}: {
    registrations: Paginated<Registration>;
    filters: { search?: string };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    useEffect(() => {
        const handler = setTimeout(() => {
            if (search === (filters.search ?? '')) {
                return;
            }

            router.get('/resident-registrations', search ? { search } : {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 350);

        return () => clearTimeout(handler);
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <>
            <Head title="Pending Resident Accounts" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Pending Resident Accounts
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Residents send their registration form and proof online.
                        Review the form and the documents, then approve it or
                        send it back with a note. Anyone who cannot do it online
                        can still be profiled in person.
                    </p>
                </div>

                <div className="relative max-w-md">
                    <Search className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        aria-label="Search pending accounts by name or email"
                        placeholder="Search by full name or email…"
                        className="pl-8"
                    />
                </div>

                {registrations.data.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-center text-muted-foreground">
                            <ClipboardCheck className="size-8" />
                            <p>
                                No pending resident accounts are waiting for
                                verification.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Resident</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {registrations.data.map((registration) => (
                                    <TableRow key={registration.id}>
                                        <TableCell className="font-medium">
                                            {registration.name}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {registration.email ?? 'None'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1.5">
                                                {registration.submission_status ===
                                                'pending' ? (
                                                    <Badge>
                                                        Form to review
                                                        {registration.submitted_at
                                                            ? `, ${registration.submitted_at}`
                                                            : ''}
                                                    </Badge>
                                                ) : registration.submission_status ===
                                                  'returned' ? (
                                                    <Badge variant="secondary">
                                                        Sent back for changes
                                                    </Badge>
                                                ) : registration.submission_status ===
                                                  'rejected' ? (
                                                    <Badge variant="outline">
                                                        Not accepted
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="outline">
                                                        No form yet
                                                    </Badge>
                                                )}
                                                {registration.email_verified_at ===
                                                    null && (
                                                    <Badge variant="secondary">
                                                        Not verified
                                                    </Badge>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={`/resident-registrations/${registration.id}`}
                                                    >
                                                        {registration.submission_status ===
                                                        'pending'
                                                            ? 'Review'
                                                            : 'View'}
                                                    </Link>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <DataPagination meta={registrations} />
            </div>
        </>
    );
}

ResidentRegistrations.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pending Resident Accounts', href: '/resident-registrations' },
    ],
};
