import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { VulnerabilitySector } from '@/types';

// Consistent colour per vulnerability sector across the whole app.
const SECTOR_STYLES: Record<string, string> = {
    SENIOR: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    PWD: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
    OSY: 'bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-300',
    SOLO_PARENT:
        'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
    PREGNANT: 'bg-pink-100 text-pink-800 dark:bg-pink-950 dark:text-pink-300',
};

/**
 * One sector tag. A `pending` tag is one the rules matched but staff have not verified yet
 * ("Eligible Senior Citizen"): it is drawn as a dashed outline so it never reads as a
 * verified beneficiary tag.
 */
export function SectorBadge({
    code,
    label,
    pending = false,
}: {
    code: string;
    label: string;
    pending?: boolean;
}) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center rounded-md px-2 py-0.5 text-xs font-medium',
                SECTOR_STYLES[code] ??
                    'bg-neutral-100 text-neutral-800 dark:bg-neutral-800 dark:text-neutral-200',
                pending &&
                    'border border-dashed border-current bg-transparent dark:bg-transparent',
            )}
        >
            {label}
        </span>
    );
}

/** A tag with its verification state, as the server sends it for display. */
export type SectorTag = {
    code: string;
    sector_name: string;
    short_name: string;
    verified: boolean;
};

/** "Eligible Senior Citizen" before staff verify it, "Senior Citizen Beneficiary" after. */
export function sectorTagLabel(
    tag: Pick<SectorTag, 'short_name' | 'verified'>,
    t?: (key: string, vars?: Record<string, string | number>) => string,
): string {
    if (t) {
        return t(tag.verified ? 'sectors.beneficiary' : 'sectors.eligible', {
            name: tag.short_name,
        });
    }

    return tag.verified
        ? `${tag.short_name} Beneficiary`
        : `Eligible ${tag.short_name}`;
}

/** Tags with their state, for pages that show eligible tags beside verified ones. */
export function SectorTagBadges({
    tags,
    t,
}: {
    tags?: SectorTag[] | null;
    t?: (key: string, vars?: Record<string, string | number>) => string;
}) {
    if (!tags || tags.length === 0) {
        return (
            <Badge variant="outline" className="text-muted-foreground">
                None
            </Badge>
        );
    }

    return (
        <div className="flex flex-wrap gap-1">
            {tags.map((tag) => (
                <SectorBadge
                    key={tag.code}
                    code={tag.code}
                    label={sectorTagLabel(tag, t)}
                    pending={!tag.verified}
                />
            ))}
        </div>
    );
}

export function SectorBadges({
    sectors,
}: {
    sectors?: VulnerabilitySector[] | null;
}) {
    if (!sectors || sectors.length === 0) {
        return (
            <Badge variant="outline" className="text-muted-foreground">
                None
            </Badge>
        );
    }

    return (
        <div className="flex flex-wrap gap-1">
            {sectors.map((sector) => (
                <SectorBadge
                    key={sector.id}
                    code={sector.code}
                    label={sector.sector_name}
                />
            ))}
        </div>
    );
}
