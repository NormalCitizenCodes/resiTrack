import { router } from '@inertiajs/react';
import { Pencil, X } from 'lucide-react';
import { useState } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import type { ProgramApplication } from '@/types';

const MAX_NOTES = 500;

/** A pending application is the only one a resident can still change; once the agency decides, it is theirs no more. */
export const canChangeApplication = (application: ProgramApplication) =>
    application.status === 'pending';

/**
 * Edit and cancel for a resident's own pending application. Editing changes the message the agency
 * reads at review time. Cancelling withdraws the application, after asking first.
 * `onChanged` lets a pop-up that fetched its own data load it again.
 */
export function ApplicationActions({
    application,
    programTitle,
    onChanged,
    compact = false,
}: {
    application: ProgramApplication;
    programTitle: string;
    onChanged?: () => void;
    compact?: boolean;
}) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState(false);
    const [notes, setNotes] = useState(application.notes ?? '');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (!canChangeApplication(application)) {
        return null;
    }

    const open = () => {
        // Start from what is saved, not from an edit that was abandoned.
        setNotes(application.notes ?? '');
        setError(null);
        setEditing(true);
    };

    const save = () => {
        router.patch(
            `/my-applications/${application.id}`,
            { notes },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (errors) =>
                    setError(errors.notes ?? Object.values(errors)[0] ?? null),
                onSuccess: () => {
                    setEditing(false);
                    onChanged?.();
                },
            },
        );
    };

    const cancel = () => {
        void confirmDialog({
            title: t('programs.cancelTitle'),
            description: t('programs.cancelBody'),
            confirmLabel: t('programs.cancelYes'),
            cancelLabel: t('programs.keepIt'),
            destructive: true,
        }).then((ok) => {
            if (ok) {
                router.delete(`/my-applications/${application.id}`, {
                    preserveScroll: true,
                    onSuccess: () => onChanged?.(),
                });
            }
        });
    };

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={open}
                    aria-label={`${t('programs.editApplication')}: ${programTitle}`}
                >
                    <Pencil className="size-4" />
                    {!compact && t('programs.editApplication')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    onClick={cancel}
                    aria-label={`${t('programs.cancelApplication')}: ${programTitle}`}
                >
                    <X className="size-4" />
                    {!compact && t('programs.cancelApplication')}
                </Button>
            </div>

            <Dialog open={editing} onOpenChange={setEditing}>
                <DialogContent bottomSheetOnPhone className="sm:max-w-md">
                    <DialogHeader className="pr-6">
                        <DialogTitle>{t('programs.editTitle')}</DialogTitle>
                        <DialogDescription>{programTitle}</DialogDescription>
                    </DialogHeader>
                    <div>
                        <Label
                            htmlFor={`notes-${application.id}`}
                            className="mb-1.5 block"
                        >
                            {t('programs.yourMessage')}
                        </Label>
                        <textarea
                            id={`notes-${application.id}`}
                            value={notes}
                            onChange={(event) => setNotes(event.target.value)}
                            rows={5}
                            maxLength={MAX_NOTES}
                            placeholder={t('programs.messagePlaceholder')}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <div className="mt-1 flex justify-between gap-2 text-xs text-muted-foreground">
                            <span>{t('programs.messageHint')}</span>
                            <span>
                                {notes.length}/{MAX_NOTES}
                            </span>
                        </div>
                        {error && (
                            <p className="mt-1 text-sm text-red-600">{error}</p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(false)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={save} disabled={saving}>
                            {t('programs.saveChanges')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
