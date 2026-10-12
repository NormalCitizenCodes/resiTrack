import { Head, useForm } from '@inertiajs/react';
import { Building2, Check, MapPinned, Plus, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDay } from '@/lib/humanize';
import { dashboard } from '@/routes';

type BarangayRow = {
    id: number;
    name: string;
    psgc_code: string;
    household_count: number;
    created_at: string;
};

type AvailablePlace = { code: string; name: string };

/**
 * Onboards a real Cagayan de Oro barangay into resiTrack (staff, households, records
 * of its own), distinct from the PSGC reference list every address picker already
 * draws from. Super admin only, since this is a city-wide decision.
 */
export default function BarangaysIndex({
    barangays,
    available,
}: {
    barangays: BarangayRow[];
    available: AvailablePlace[];
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<AvailablePlace | null>(null);
    const { setData, post, processing, errors, reset, clearErrors } = useForm({
        psgc_code: '',
    });

    const matches = useMemo(() => {
        const term = query.trim().toLowerCase();
        const list = term
            ? available.filter((place) =>
                  place.name.toLowerCase().includes(term),
              )
            : available;

        return list.slice(0, 30);
    }, [available, query]);

    const openDialog = () => {
        setQuery('');
        setSelected(null);
        reset();
        clearErrors();
        setOpen(true);
    };

    const choose = (place: AvailablePlace) => {
        setSelected(place);
        setData('psgc_code', place.code);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/barangays', {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <>
            <Head title="Barangays" />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Barangays
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Which real barangays of Cagayan de Oro resiTrack is
                            deployed to. Onboarding one lets staff be assigned
                            there.
                        </p>
                    </div>
                    <Button onClick={openDialog}>
                        <Plus className="size-4" /> Add barangay
                    </Button>
                </div>

                {barangays.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-muted-foreground">
                            <MapPinned className="size-8" aria-hidden="true" />
                            No barangays yet.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Barangay</TableHead>
                                    <TableHead>PSGC code</TableHead>
                                    <TableHead>Households</TableHead>
                                    <TableHead>Onboarded</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {barangays.map((barangay) => (
                                    <TableRow key={barangay.id}>
                                        <TableCell className="font-medium">
                                            {barangay.name}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {barangay.psgc_code}
                                        </TableCell>
                                        <TableCell>
                                            {barangay.household_count}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDay(barangay.created_at)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <p className="text-xs text-muted-foreground">
                    {available.length} more real Cagayan de Oro barangay
                    {available.length === 1 ? '' : 's'} not onboarded yet.
                </p>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-md" bottomSheetOnPhone>
                    <DialogHeader>
                        <DialogTitle>Add a barangay</DialogTitle>
                        <DialogDescription>
                            Pick from Cagayan de Oro's real barangays. Its name
                            and PSGC code are filled in for you; nothing is
                            typed by hand.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-3">
                        <div className="relative">
                            <Search
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                autoFocus
                                value={query}
                                onChange={(event) => {
                                    setQuery(event.target.value);
                                    setSelected(null);
                                    setData('psgc_code', '');
                                }}
                                placeholder="Search barangay name"
                                className="pl-9"
                            />
                        </div>

                        <ul
                            className="max-h-64 divide-y overflow-y-auto rounded-lg border"
                            aria-label="Available barangays"
                        >
                            {matches.length === 0 && (
                                <li className="px-3 py-4 text-sm text-muted-foreground">
                                    No match, or every real barangay is already
                                    onboarded.
                                </li>
                            )}
                            {matches.map((place) => (
                                <li key={place.code}>
                                    <button
                                        type="button"
                                        onClick={() => choose(place)}
                                        className={`flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm transition-colors hover:bg-accent ${
                                            selected?.code === place.code
                                                ? 'bg-accent'
                                                : ''
                                        }`}
                                    >
                                        <span className="flex items-center gap-2">
                                            <Building2
                                                className="size-3.5 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            {place.name}
                                        </span>
                                        {selected?.code === place.code && (
                                            <Check
                                                className="size-4 shrink-0 text-primary"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                        {errors.psgc_code && (
                            <p className="text-sm text-destructive">
                                {errors.psgc_code}
                            </p>
                        )}

                        {selected && (
                            <Badge variant="secondary" className="w-fit">
                                Adding {selected.name}
                            </Badge>
                        )}

                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                                disabled={processing}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={!selected || processing}
                            >
                                Add barangay
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

BarangaysIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Barangays', href: '/barangays' },
    ],
};
