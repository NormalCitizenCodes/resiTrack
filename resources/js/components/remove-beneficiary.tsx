import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

/** Takes one person off a program, with the reason the resident will be shown. */
export function RemoveBeneficiary({
    programId,
    beneficiaryId,
    name,
}: {
    programId: number;
    beneficiaryId: number;
    name: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.delete(`/programs/${programId}/beneficiaries/${beneficiaryId}`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                form.reset();
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-6"
                    aria-label={`Remove ${name}`}
                >
                    <X className="size-3.5" />
                </Button>
            </DialogTrigger>
            <DialogContent bottomSheetOnPhone>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Remove {name}?</DialogTitle>
                        <DialogDescription>
                            Their slot opens up for someone else, and they are
                            told the reason. They can apply again later.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`remove-${beneficiaryId}`}>
                            Reason
                        </Label>
                        <textarea
                            id={`remove-${beneficiaryId}`}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            required
                            minLength={5}
                            maxLength={300}
                            rows={3}
                            className="w-full resize-none rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError message={form.errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Remove
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
