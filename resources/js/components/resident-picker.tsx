import { Search, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type PersonOption = {
    id: number;
    name: string;
    /** Resident ID, age and household number, joined for the second line. */
    detail: string;
};

/**
 * Type-ahead for choosing another resident (a mother, father or guardian). Typing a name or a
 * resident ID asks the server for the first few active residents of the staff member's own
 * barangay; with nothing typed, members of the household chosen on the form come first.
 */
export function ResidentPicker({
    value,
    initial,
    onChange,
    householdId,
    sex,
    except,
    placeholder,
    label,
}: {
    /** The chosen resident's id, or '' for none. */
    value: string;
    /** People the page already knows, so a saved choice can be named before anyone types. */
    initial: PersonOption[];
    onChange: (id: string) => void;
    /** The household chosen on the form, listed first. */
    householdId?: string;
    /** Only women for a mother, only men for a father. */
    sex?: 'female' | 'male';
    /** The resident being edited, who cannot be their own relative. */
    except?: number;
    placeholder: string;
    /** Names the field for screen readers and the clear button. */
    label: string;
}) {
    const listId = useId();
    const [known, setKnown] = useState<PersonOption[]>(initial);
    const [options, setOptions] = useState<PersonOption[]>([]);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
    const latest = useRef(0);

    const selected =
        known.find((option) => String(option.id) === value) ?? null;

    const load = async (term: string) => {
        const ticket = ++latest.current;
        setLoading(true);
        setFailed(false);

        const params = new URLSearchParams({ q: term });

        if (householdId) {
            params.set('household_id', householdId);
        }

        if (sex) {
            params.set('sex', sex);
        }

        if (except) {
            params.set('except', String(except));
        }

        try {
            const response = await fetch(`/residents/search?${params}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const found: PersonOption[] = await response.json();

            // A slower, older answer must not overwrite a newer one.
            if (ticket === latest.current) {
                setOptions(found);
                setActive(0);
            }
        } catch {
            if (ticket === latest.current) {
                setOptions([]);
                setFailed(true);
            }
        } finally {
            if (ticket === latest.current) {
                setLoading(false);
            }
        }
    };

    const openList = () => {
        setOpen(true);
        setQuery('');
        void load('');
    };

    const type = (term: string) => {
        setQuery(term);
        setOpen(true);
        // The rows on show belong to the old words, so Enter (or a scanner's Enter) must not pick one.
        latest.current++;
        setOptions([]);
        setActive(0);
        setFailed(false);
        setLoading(true);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => void load(term.trim()), 250);
    };

    const choose = (option: PersonOption) => {
        setKnown((current) =>
            current.some((item) => item.id === option.id)
                ? current
                : [...current, option],
        );
        onChange(String(option.id));
        setOpen(false);
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setOpen(true);
            setActive((index) => Math.min(index + 1, options.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter' && open) {
            // While the list is open, Enter belongs to it and never submits
            // the form, even when a scanner presses it mid search.
            event.preventDefault();

            if (options[active]) {
                choose(options[active]);
            }
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    return (
        <div className="relative">
            {/* the icons centre on the input alone, not on the detail line below it */}
            <div className="relative">
                <Search
                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    role="combobox"
                    aria-label={label}
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        open && options[active]
                            ? `${listId}-${options[active].id}`
                            : undefined
                    }
                    autoComplete="off"
                    value={open ? query : (selected?.name ?? '')}
                    placeholder={placeholder}
                    onFocus={openList}
                    onBlur={() => setOpen(false)}
                    onChange={(event) => type(event.target.value)}
                    onKeyDown={onKeyDown}
                    className={cn('pl-9', value !== '' && 'pr-9')}
                />
                {value !== '' && !open && (
                    <button
                        type="button"
                        onClick={() => onChange('')}
                        aria-label={`Remove ${label.toLowerCase()}`}
                        className="absolute top-1/2 right-2 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-4" />
                    </button>
                )}
            </div>
            {selected?.detail && !open && (
                <p className="mt-1 truncate text-xs text-muted-foreground">
                    {selected.detail}
                </p>
            )}

            {open && (
                <ul
                    id={listId}
                    role="listbox"
                    // Picking must land before the input's blur closes the list.
                    onMouseDown={(event) => event.preventDefault()}
                    className="absolute inset-x-0 z-30 mt-1 max-h-72 overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
                >
                    {loading && options.length === 0 && (
                        <li className="px-3 py-2 text-sm text-muted-foreground">
                            Searching...
                        </li>
                    )}
                    {failed && (
                        <li className="px-3 py-2 text-sm text-destructive">
                            Could not load residents. Try again.
                        </li>
                    )}
                    {!loading && !failed && options.length === 0 && (
                        <li className="px-3 py-2 text-sm text-muted-foreground">
                            {query.trim()
                                ? 'No resident matches that.'
                                : 'No residents to choose from yet.'}
                        </li>
                    )}
                    {options.map((option, index) => (
                        <li
                            key={option.id}
                            id={`${listId}-${option.id}`}
                            role="option"
                            aria-selected={String(option.id) === value}
                            onClick={() => choose(option)}
                            onMouseMove={() => setActive(index)}
                            className={cn(
                                'cursor-pointer rounded-sm px-3 py-2',
                                index === active &&
                                    'bg-accent text-accent-foreground',
                            )}
                        >
                            <p className="text-sm font-medium break-words">
                                {option.name}
                            </p>
                            {option.detail && (
                                <p className="text-xs break-words text-muted-foreground">
                                    {option.detail}
                                </p>
                            )}
                        </li>
                    ))}
                    {options.length >= 15 && (
                        <li className="px-3 py-1.5 text-xs text-muted-foreground">
                            Showing the first 15. Type more to narrow it down.
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}
