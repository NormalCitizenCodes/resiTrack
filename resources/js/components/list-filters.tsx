import { Search, SlidersHorizontal, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

export type FilterOption = { value: string; label: string };

export type FilterDef = {
    key: string;
    /** The "nothing chosen" choice, like "All sectors". */
    allLabel: string;
    options: FilterOption[];
    /** Width on wider screens, like "md:w-44". On phones each one fills its column. */
    width: string;
    /** Put before the choice on its tag when the choice alone is unclear, like "Status: ". */
    chipPrefix?: string;
};

type Props = {
    search: string;
    onSearch: (value: string) => void;
    searchPlaceholder: string;
    defs: FilterDef[];
    values: Record<string, string | undefined>;
    /** An empty value means the filter was cleared. */
    onChange: (key: string, value: string) => void;
    onClearAll: () => void;
};

const ALL = 'all';

/**
 * The search box and dropdowns above a list. Each filter in use shows as a tag that removes
 * it, with Clear all beside them. On phones the dropdowns fold behind a Filters button.
 */
export function ListFilters({
    search,
    onSearch,
    searchPlaceholder,
    defs,
    values,
    onChange,
    onClearAll,
}: Props) {
    const [open, setOpen] = useState(false);

    const chips = defs.flatMap((def) => {
        const option = def.options.find((o) => o.value === values[def.key]);

        return option
            ? [
                  {
                      key: def.key,
                      label: `${def.chipPrefix ?? ''}${option.label}`,
                  },
              ]
            : [];
    });

    return (
        <div className="flex flex-col gap-2">
            <div className="flex gap-2">
                <div className="relative min-w-0 flex-1 md:max-w-md">
                    <Search className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(e) => onSearch(e.target.value)}
                        placeholder={searchPlaceholder}
                        className="pr-8 pl-8"
                        aria-label="Search"
                    />
                    {search !== '' && (
                        <button
                            type="button"
                            onClick={() => onSearch('')}
                            className="absolute top-1/2 right-1.5 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                            aria-label="Clear search"
                        >
                            <X className="size-3.5" />
                        </button>
                    )}
                </div>
                <Button
                    type="button"
                    variant="outline"
                    className="shrink-0 md:hidden"
                    onClick={() => setOpen((value) => !value)}
                    aria-expanded={open}
                >
                    <SlidersHorizontal className="size-4" />
                    Filters
                    {chips.length > 0 && (
                        <span className="rounded-full bg-primary px-1.5 text-xs leading-5 text-primary-foreground">
                            {chips.length}
                        </span>
                    )}
                </Button>
            </div>

            <div
                className={cn(
                    'grid-cols-2 gap-2 sm:grid-cols-3 md:flex md:flex-wrap',
                    open ? 'grid' : 'hidden',
                )}
            >
                {defs.map((def) => (
                    <Select
                        key={def.key}
                        value={values[def.key] || ALL}
                        onValueChange={(value) =>
                            onChange(def.key, value === ALL ? '' : value)
                        }
                    >
                        <SelectTrigger
                            className={cn('w-full', def.width)}
                            aria-label={def.allLabel}
                        >
                            <SelectValue placeholder={def.allLabel} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>{def.allLabel}</SelectItem>
                            {def.options.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                ))}
            </div>

            {(chips.length > 0 || search !== '') && (
                <div className="flex flex-wrap items-center gap-1.5">
                    {chips.map((chip) => (
                        <button
                            key={chip.key}
                            type="button"
                            onClick={() => onChange(chip.key, '')}
                            className="inline-flex items-center gap-1 rounded-full border bg-muted/60 py-0.5 pr-1.5 pl-2.5 text-xs font-medium hover:bg-muted"
                            aria-label={`Remove filter ${chip.label}`}
                        >
                            {chip.label}
                            <X className="size-3 text-muted-foreground" />
                        </button>
                    ))}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-7 px-2 text-xs"
                        onClick={onClearAll}
                    >
                        Clear all
                    </Button>
                </div>
            )}
        </div>
    );
}

/** "1,015 registered residents", or "Showing 208 of 1,015 residents" while filtered. */
export function resultCount(
    shown: number,
    overall: number,
    filtered: boolean,
    noun: string,
): string {
    const plural = overall === 1 ? noun : `${noun}s`;

    return filtered
        ? `Showing ${shown.toLocaleString()} of ${overall.toLocaleString()} ${plural}`
        : `${overall.toLocaleString()} registered ${plural}`;
}
