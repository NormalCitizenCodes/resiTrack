import { useCallback, useEffect, useRef, useState } from 'react';

/*
 * Keeps a copy of a long form in this browser while it is being filled in, so a reload, a closed
 * tab, a phone that drops the page while the camera is open, or an expired session does not throw
 * the answers away. Only on this device, only for the signed-in account that typed it:
 *
 * - one draft per form and account; opening a form removes every other account's drafts, so a
 *   family member who signs in next on a shared phone never has someone else's details stored;
 * - drafts older than three days are dropped, and every draft is removed when anyone signs out
 *   (`clearAllDrafts`, called from app.tsx);
 * - files and passwords are never stored (pass them in `omit`): the notice says photos must be
 *   added again;
 * - a form that was sent successfully calls `sent()`, which removes the draft.
 *
 * The questionnaire deliberately has none: several people answer on one device, and a stored
 * draft would show the last person's answers to the next.
 */

const PREFIX = 'resitrack-draft:';
const MAX_AGE_MS = 3 * 24 * 60 * 60 * 1000;
const SAVE_AFTER_MS = 600;

type Stored = {
    owner: string;
    savedAt: string;
    values: Record<string, unknown>;
};

const storage = (): Storage | null => {
    try {
        return window.localStorage;
    } catch {
        return null; // private mode or storage switched off: the form simply works without drafts
    }
};

const draftKeys = (store: Storage) =>
    Array.from({ length: store.length }, (_, i) => store.key(i)).filter(
        (key): key is string => key !== null && key.startsWith(PREFIX),
    );

/** Removes every saved draft on this device; called on sign-out. */
export function clearAllDrafts(): void {
    const store = storage();

    if (store) {
        draftKeys(store).forEach((key) => store.removeItem(key));
    }
}

function read(store: Storage, key: string): Stored | null {
    try {
        const parsed = JSON.parse(
            store.getItem(key) ?? 'null',
        ) as Stored | null;

        return parsed && typeof parsed.savedAt === 'string' ? parsed : null;
    } catch {
        return null;
    }
}

/** Drops other accounts' drafts and any that are too old. */
function tidy(store: Storage, owner: string) {
    const now = Date.now();

    for (const key of draftKeys(store)) {
        const draft = read(store, key);
        const old =
            !draft || now - new Date(draft.savedAt).getTime() > MAX_AGE_MS;

        if (old || draft.owner !== owner) {
            store.removeItem(key);
        }
    }
}

/** The fields that go into a draft. */
function pick<T extends object>(from: T, omit: ReadonlySet<keyof T>) {
    return Object.fromEntries(
        Object.entries(from).filter(([name]) => !omit.has(name as keyof T)),
    );
}

export function useFormDraft<T extends object>({
    form,
    owner,
    data,
    setData,
    omit = [],
    enabled = true,
}: {
    /** A name for this form, unique on the site (e.g. "registration"). */
    form: string;
    /** The signed-in account's id; no account, no draft. */
    owner: number | string | undefined;
    data: T;
    setData: (data: T) => void;
    /** Fields never written to the device (files, passwords, values the page sets itself). */
    omit?: (keyof T)[];
    enabled?: boolean;
}) {
    const active = enabled && owner !== undefined && owner !== null;
    const key = `${PREFIX}${form}:${owner}`;
    const [restoredAt, setRestoredAt] = useState<string | null>(null);

    const [omitted] = useState(() => new Set<keyof T>(omit));
    const initial = useRef(data);
    const latest = useRef(data);

    useEffect(() => {
        latest.current = data;
    }, [data]);

    const values = useCallback((from: T) => pick(from, omitted), [omitted]);

    // What counts as "nothing new": the page as it opened, or as it was last sent.
    const baseline = useRef(JSON.stringify(pick(data, omitted)));
    const ready = useRef(false);
    const timer = useRef<number | undefined>(undefined);

    const save = useCallback(() => {
        window.clearTimeout(timer.current);
        timer.current = undefined;
        const store = storage();

        if (!store || !active || !ready.current) {
            return;
        }

        const now = values(latest.current);

        if (JSON.stringify(now) === baseline.current) {
            store.removeItem(key);

            return;
        }

        const draft: Stored = {
            owner: String(owner),
            savedAt: new Date().toISOString(),
            values: now,
        };

        try {
            store.setItem(key, JSON.stringify(draft));
        } catch {
            // Storage full: keep going without a draft rather than interrupt the person.
        }
    }, [active, key, owner, values]);

    // Once, just after the first paint (the browser's storage is not there during render): bring
    // back a draft if there is one.
    useEffect(() => {
        const store = storage();

        if (!store || !active) {
            return;
        }

        const restore = window.setTimeout(() => {
            tidy(store, String(owner));
            const draft = read(store, key);

            if (draft) {
                setData({ ...latest.current, ...draft.values } as T);
                setRestoredAt(draft.savedAt);
            }

            ready.current = true;
        }, 0);

        return () => window.clearTimeout(restore);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Save shortly after each change, and at once when the page is hidden (switching to the
    // camera or another app) or left.
    useEffect(() => {
        if (!active || !ready.current) {
            return;
        }

        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(save, SAVE_AFTER_MS);
    }, [active, data, save]);

    useEffect(() => {
        if (!active) {
            return;
        }

        const flush = () => {
            if (timer.current !== undefined) {
                save();
            }
        };
        const hidden = () => {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        };

        document.addEventListener('visibilitychange', hidden);
        window.addEventListener('pagehide', flush);

        return () => {
            document.removeEventListener('visibilitychange', hidden);
            window.removeEventListener('pagehide', flush);
            flush();
        };
    }, [active, save]);

    /** The form was sent: forget the draft, and treat what is on screen now as the starting point. */
    const sent = useCallback(() => {
        window.clearTimeout(timer.current);
        timer.current = undefined;
        baseline.current = JSON.stringify(values(latest.current));
        storage()?.removeItem(key);
        setRestoredAt(null);
    }, [key, values]);

    /** Throw the draft away and show the form as it first opened. */
    const startOver = useCallback(() => {
        window.clearTimeout(timer.current);
        timer.current = undefined;
        storage()?.removeItem(key);
        setData(initial.current);
        setRestoredAt(null);
    }, [key, setData]);

    const dismiss = useCallback(() => setRestoredAt(null), []);

    return { restoredAt, sent, startOver, dismiss };
}
