import { History } from 'lucide-react';
import { confirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import type { Translate } from '@/lib/translations';

/** Shown when a form brought back what was typed earlier on this device (hooks/use-form-draft). */
export function DraftNotice({
    restoredAt,
    onStartOver,
    onDismiss,
    filesNote = false,
    t,
}: {
    restoredAt: string | null;
    onStartOver: () => void;
    onDismiss: () => void;
    /** Say that attached photos were not kept. */
    filesNote?: boolean;
    t: Translate;
}) {
    if (!restoredAt) {
        return null;
    }

    // Only ever set in the browser after the first paint, so this never runs on the server.
    const when = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(restoredAt));

    const startOver = () =>
        void confirmDialog({
            title: t('draft.startOverTitle'),
            description: t('draft.startOverText'),
            confirmLabel: t('draft.startOver'),
        }).then((ok) => ok && onStartOver());

    return (
        <div
            role="status"
            className="flex flex-col gap-3 rounded-lg border border-info/30 bg-info/5 p-4 sm:flex-row sm:items-start"
        >
            <History
                aria-hidden="true"
                className="size-5 shrink-0 text-info-text"
            />
            <div className="min-w-0 flex-1 space-y-1 text-sm">
                <p className="font-medium">{t('draft.restored', { when })}</p>
                <p className="text-muted-foreground">
                    {t('draft.onlyHere')}
                    {filesNote && ` ${t('draft.filesAgain')}`}
                </p>
            </div>
            <div className="flex shrink-0 gap-2">
                <Button type="button" variant="outline" onClick={startOver}>
                    {t('draft.startOver')}
                </Button>
                <Button type="button" onClick={onDismiss}>
                    {t('draft.ok')}
                </Button>
            </div>
        </div>
    );
}
