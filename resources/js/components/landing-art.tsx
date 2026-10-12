import {
    ArrowRightLeft,
    BadgeCheck,
    Building2,
    CircleCheck,
    FileText,
    ShieldCheck,
    TriangleAlert,
    UserCheck,
    Users,
} from 'lucide-react';
import { SectorBadge } from '@/components/sector-badges';

/*
 * Drawings and small previews for the bottom of the landing page. All drawn in code with the
 * theme's colors, so they stay sharp, load at once and follow dark mode. Purely decorative:
 * the text beside each one says the same thing.
 */

const art = 'h-32 w-full';

/** Step 1: a sign-up form open on a laptop. */
export function SignupArt() {
    return (
        <svg viewBox="0 0 240 130" className={art} aria-hidden="true">
            <circle
                cx="120"
                cy="66"
                r="58"
                fill="var(--color-primary)"
                opacity="0.08"
            />
            {/* Laptop */}
            <rect
                x="58"
                y="22"
                width="124"
                height="80"
                rx="8"
                fill="var(--color-card)"
                stroke="var(--color-border)"
                strokeWidth="2"
            />
            <path
                d="M44 104 H196 L188 114 H52Z"
                fill="var(--color-muted-foreground)"
                opacity="0.35"
            />
            {/* Browser bar */}
            <rect
                x="58"
                y="22"
                width="124"
                height="14"
                rx="8"
                fill="var(--color-primary)"
                opacity="0.12"
            />
            <circle
                cx="68"
                cy="29"
                r="2.5"
                fill="var(--color-primary)"
                opacity="0.5"
            />
            <circle
                cx="76"
                cy="29"
                r="2.5"
                fill="var(--color-primary)"
                opacity="0.5"
            />
            <circle
                cx="84"
                cy="29"
                r="2.5"
                fill="var(--color-primary)"
                opacity="0.5"
            />
            {/* Form */}
            <circle
                cx="80"
                cy="54"
                r="9"
                fill="var(--color-primary)"
                opacity="0.25"
            />
            <rect
                x="96"
                y="48"
                width="60"
                height="5"
                rx="2.5"
                fill="var(--color-muted-foreground)"
                opacity="0.35"
            />
            <rect
                x="96"
                y="57"
                width="40"
                height="5"
                rx="2.5"
                fill="var(--color-muted-foreground)"
                opacity="0.2"
            />
            <rect
                x="70"
                y="70"
                width="100"
                height="9"
                rx="3"
                fill="none"
                stroke="var(--color-border)"
                strokeWidth="1.5"
            />
            <rect
                x="122"
                y="85"
                width="48"
                height="10"
                rx="5"
                fill="var(--color-primary)"
            />
            {/* Pointer */}
            <path
                d="M160 92 l0 16 l4 -4 l3 7 l3 -1.5 l-3 -7 l6 0 Z"
                fill="var(--color-foreground)"
                opacity="0.75"
            />
        </svg>
    );
}

/** Step 2: the resident's ID card, checked by the barangay. */
export function VerifyArt() {
    return (
        <svg viewBox="0 0 240 130" className={art} aria-hidden="true">
            <circle
                cx="120"
                cy="66"
                r="58"
                fill="var(--color-success)"
                opacity="0.1"
            />
            {/* A clearance paper behind the card */}
            <rect
                x="72"
                y="18"
                width="70"
                height="88"
                rx="6"
                fill="var(--color-card)"
                stroke="var(--color-border)"
                strokeWidth="2"
                transform="rotate(-8 107 62)"
            />
            <g transform="rotate(-8 107 62)" opacity="0.6">
                <rect
                    x="82"
                    y="32"
                    width="44"
                    height="4"
                    rx="2"
                    fill="var(--color-muted-foreground)"
                    opacity="0.4"
                />
                <rect
                    x="82"
                    y="42"
                    width="50"
                    height="4"
                    rx="2"
                    fill="var(--color-muted-foreground)"
                    opacity="0.3"
                />
                <rect
                    x="82"
                    y="52"
                    width="36"
                    height="4"
                    rx="2"
                    fill="var(--color-muted-foreground)"
                    opacity="0.3"
                />
            </g>
            {/* The ID card */}
            <rect
                x="96"
                y="40"
                width="96"
                height="62"
                rx="8"
                fill="var(--color-card)"
                stroke="var(--color-border)"
                strokeWidth="2"
            />
            <rect
                x="96"
                y="40"
                width="96"
                height="14"
                rx="8"
                fill="var(--color-brand-navy)"
            />
            <rect
                x="96"
                y="48"
                width="96"
                height="6"
                fill="var(--color-brand-navy)"
            />
            <circle
                cx="116"
                cy="74"
                r="10"
                fill="var(--color-primary)"
                opacity="0.25"
            />
            <rect
                x="132"
                y="66"
                width="46"
                height="5"
                rx="2.5"
                fill="var(--color-muted-foreground)"
                opacity="0.4"
            />
            <rect
                x="132"
                y="76"
                width="34"
                height="5"
                rx="2.5"
                fill="var(--color-muted-foreground)"
                opacity="0.25"
            />
            {/* The check */}
            <circle cx="186" cy="98" r="16" fill="var(--color-success)" />
            <path
                d="M178 98 l6 6 l11 -12"
                fill="none"
                stroke="#fff"
                strokeWidth="4"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

/** Step 3: a phone with programs and barangay news, and a new update. */
export function ProgramsArt() {
    const rows = [
        { y: 40, color: 'var(--color-primary)' },
        { y: 62, color: 'var(--color-destructive)' },
        { y: 84, color: 'var(--color-success)' },
    ];

    return (
        <svg viewBox="0 0 240 130" className={art} aria-hidden="true">
            <circle
                cx="120"
                cy="66"
                r="58"
                fill="var(--color-primary)"
                opacity="0.08"
            />
            {/* Phone */}
            <rect
                x="86"
                y="10"
                width="70"
                height="112"
                rx="12"
                fill="var(--color-card)"
                stroke="var(--color-border)"
                strokeWidth="2"
            />
            <rect
                x="110"
                y="16"
                width="22"
                height="4"
                rx="2"
                fill="var(--color-muted-foreground)"
                opacity="0.3"
            />
            {rows.map((row) => (
                <g key={row.y}>
                    <circle
                        cx="102"
                        cy={row.y + 6}
                        r="7"
                        fill={row.color}
                        opacity="0.2"
                    />
                    <circle cx="102" cy={row.y + 6} r="3" fill={row.color} />
                    <rect
                        x="114"
                        y={row.y + 1}
                        width="32"
                        height="4"
                        rx="2"
                        fill="var(--color-muted-foreground)"
                        opacity="0.4"
                    />
                    <rect
                        x="114"
                        y={row.y + 8}
                        width="22"
                        height="4"
                        rx="2"
                        fill="var(--color-muted-foreground)"
                        opacity="0.22"
                    />
                </g>
            ))}
            <rect
                x="94"
                y="104"
                width="54"
                height="10"
                rx="5"
                fill="var(--color-primary)"
            />
            {/* Bell with a new update */}
            <circle
                cx="176"
                cy="38"
                r="17"
                fill="var(--color-card)"
                stroke="var(--color-border)"
                strokeWidth="2"
            />
            <path
                d="M168 44 h16 l-2 -3 v-6 a6 6 0 0 0 -12 0 v6 Z"
                fill="var(--color-primary)"
            />
            <circle cx="176" cy="47" r="2" fill="var(--color-primary)" />
            <circle cx="185" cy="27" r="5" fill="var(--color-destructive)" />
        </svg>
    );
}

const preview =
    'w-full rounded-lg border border-border bg-background/70 p-3 text-left shadow-sm';

/** A resident profile, verified. */
export function ProfilePreview() {
    return (
        <div className={preview} aria-hidden="true">
            <div className="flex items-center justify-between gap-2">
                <span className="text-[11px] font-semibold">
                    Resident profile
                </span>
                <span className="inline-flex items-center gap-1 rounded-full bg-success/15 px-1.5 py-0.5 text-[10px] font-semibold text-success-text">
                    <BadgeCheck className="size-3" />
                    Verified
                </span>
            </div>
            <div className="mt-2.5 flex items-center gap-2.5">
                <span className="size-8 shrink-0 rounded-full bg-primary/20" />
                <div className="flex-1 space-y-1.5">
                    <span className="block h-1.5 w-4/5 rounded-full bg-muted-foreground/30" />
                    <span className="block h-1.5 w-1/2 rounded-full bg-muted-foreground/20" />
                </div>
            </div>
            <span className="mt-3 block h-1.5 w-full rounded-full bg-muted-foreground/15" />
            <span className="mt-1.5 block h-1.5 w-2/3 rounded-full bg-muted-foreground/15" />
        </div>
    );
}

/** The five sectors, in the colors the app uses for them. */
export function SectorsPreview() {
    return (
        <div className={`${preview} flex flex-wrap gap-1.5`} aria-hidden="true">
            <SectorBadge code="SENIOR" label="Senior Citizen" />
            <SectorBadge code="PWD" label="PWD" />
            <SectorBadge code="OSY" label="Out-of-School Youth" />
            <SectorBadge code="SOLO_PARENT" label="Solo Parent" />
            <SectorBadge code="PREGNANT" label="Pregnant" />
        </div>
    );
}

/** The two kinds of alert staff see. */
export function AlertsPreview() {
    const alerts = [
        {
            icon: TriangleAlert,
            tone: 'bg-destructive/10 text-destructive',
            title: 'Possible duplicate',
            text: 'Same name and birth date',
        },
        {
            icon: ArrowRightLeft,
            tone: 'bg-primary/10 text-primary',
            title: 'Possible transfer',
            text: 'Found in another barangay',
        },
    ];

    return (
        <div className={`${preview} space-y-2 p-2`} aria-hidden="true">
            {alerts.map((alert) => (
                <div
                    key={alert.title}
                    className="flex items-center gap-2.5 rounded-md bg-card px-2 py-1.5"
                >
                    <span
                        className={`flex size-7 shrink-0 items-center justify-center rounded-full ${alert.tone}`}
                    >
                        <alert.icon className="size-3.5" />
                    </span>
                    <span className="min-w-0">
                        <span className="block text-[11px] font-semibold">
                            {alert.title}
                        </span>
                        <span className="block text-[10px] text-muted-foreground">
                            {alert.text}
                        </span>
                    </span>
                </div>
            ))}
        </div>
    );
}

/** A small sector chart beside the real number of residents profiled. */
export function DashboardPreview({ total }: { total: number }) {
    const bars = [38, 52, 46, 70, 62, 88, 78];

    return (
        <div className={`${preview} flex items-end gap-3`} aria-hidden="true">
            <div className="flex-1">
                <span className="block text-[11px] font-semibold">
                    Residents by sector
                </span>
                <div className="mt-2 flex h-14 items-end gap-1">
                    {bars.map((height, index) => (
                        <span
                            key={index}
                            className={
                                index % 2
                                    ? 'flex-1 rounded-t-sm bg-brand-green/80'
                                    : 'flex-1 rounded-t-sm bg-primary/70'
                            }
                            style={{ height: `${height}%` }}
                        />
                    ))}
                </div>
            </div>
            <div className="flex size-16 shrink-0 flex-col items-center justify-center rounded-full border-4 border-brand-green/60 text-center">
                <span className="text-sm leading-none font-bold">
                    {total.toLocaleString()}
                </span>
                <span className="mt-0.5 text-[8px] leading-tight text-muted-foreground">
                    residents
                </span>
            </div>
        </div>
    );
}

/** Verified in person: what the health worker checks before linking an account. */
export function VerifiedChecklist() {
    const checks = [
        'Valid ID checked',
        'Met at the Barangay Hall',
        'Profile completed',
    ];

    return (
        <div className={`${preview} space-y-2`} aria-hidden="true">
            {checks.map((check) => (
                <div
                    key={check}
                    className="flex items-center gap-2 text-xs font-medium"
                >
                    <CircleCheck className="size-4 shrink-0 text-success-text" />
                    {check}
                </div>
            ))}
        </div>
    );
}

/** Checked across barangays: records from different barangays under a magnifying glass. */
export function CrossCheckArt() {
    return (
        <svg viewBox="0 0 220 110" className="h-28 w-full" aria-hidden="true">
            <circle
                cx="110"
                cy="56"
                r="50"
                fill="var(--color-primary)"
                opacity="0.07"
            />
            {[
                { x: 34, y: 18, o: 0.55 },
                { x: 58, y: 44, o: 1 },
            ].map((card) => (
                <g key={card.x} opacity={card.o}>
                    <rect
                        x={card.x}
                        y={card.y}
                        width="104"
                        height="46"
                        rx="7"
                        fill="var(--color-card)"
                        stroke="var(--color-border)"
                        strokeWidth="1.5"
                    />
                    <circle
                        cx={card.x + 18}
                        cy={card.y + 23}
                        r="9"
                        fill="var(--color-primary)"
                        opacity="0.25"
                    />
                    <rect
                        x={card.x + 34}
                        y={card.y + 15}
                        width="52"
                        height="5"
                        rx="2.5"
                        fill="var(--color-muted-foreground)"
                        opacity="0.4"
                    />
                    <rect
                        x={card.x + 34}
                        y={card.y + 26}
                        width="36"
                        height="5"
                        rx="2.5"
                        fill="var(--color-muted-foreground)"
                        opacity="0.22"
                    />
                </g>
            ))}
            {/* Magnifying glass */}
            <circle
                cx="160"
                cy="58"
                r="20"
                fill="var(--color-card)"
                fillOpacity="0.6"
                stroke="var(--color-primary)"
                strokeWidth="5"
            />
            <circle
                cx="160"
                cy="54"
                r="5"
                fill="var(--color-primary)"
                opacity="0.5"
            />
            <path
                d="M151 66 a10 7 0 0 1 18 0"
                fill="var(--color-primary)"
                opacity="0.5"
            />
            <path
                d="M174 73 l14 14"
                stroke="var(--color-primary)"
                strokeWidth="7"
                strokeLinecap="round"
            />
        </svg>
    );
}

/** Every action on record: a short audit trail of who did what. */
export function AuditTimeline() {
    const entries = [
        {
            icon: UserCheck,
            tone: 'bg-success/15 text-success-text',
            title: 'Resident profiled',
            by: 'by a health worker',
            at: '10:24 AM',
        },
        {
            icon: CircleCheck,
            tone: 'bg-primary/10 text-primary',
            title: 'Application approved',
            by: 'by the agency',
            at: '2:15 PM',
        },
        {
            icon: FileText,
            tone: 'bg-primary/10 text-primary',
            title: 'Record updated',
            by: 'by barangay staff',
            at: '9:03 AM',
        },
    ];

    return (
        <div className="relative space-y-1.5 pl-4" aria-hidden="true">
            <span className="absolute top-3 bottom-3 left-1 w-px bg-border" />
            {entries.map((entry) => (
                <div
                    key={entry.title}
                    className="relative flex items-center gap-2 rounded-md border border-border bg-background/70 px-2 py-1.5 shadow-sm"
                >
                    <span className="absolute top-1/2 -left-[15px] size-2 -translate-y-1/2 rounded-full bg-primary" />
                    <span
                        className={`flex size-6 shrink-0 items-center justify-center rounded-full ${entry.tone}`}
                    >
                        <entry.icon className="size-3.5" />
                    </span>
                    <span className="min-w-0">
                        <span className="block truncate text-[11px] font-semibold">
                            {entry.title}
                        </span>
                        <span className="block truncate text-[10px] text-muted-foreground">
                            {entry.by} · {entry.at}
                        </span>
                    </span>
                </div>
            ))}
        </div>
    );
}

/** Your programs, your data: the agency, residents and records, each kept apart behind the shield. */
export function DataScopeArt() {
    const nodes = [
        {
            icon: Building2,
            tone: 'bg-primary/10 text-primary',
            place: 'top-1 left-2',
        },
        {
            icon: Users,
            tone: 'bg-success/15 text-success-text',
            place: 'top-1 right-2',
        },
        {
            icon: FileText,
            tone: 'bg-purple-500/10 text-purple-600 dark:text-purple-300',
            place: 'right-8 bottom-0',
        },
    ];

    return (
        <div
            className="relative mx-auto h-28 w-full max-w-[13rem]"
            aria-hidden="true"
        >
            <svg
                viewBox="0 0 200 110"
                className="absolute inset-0 size-full"
                preserveAspectRatio="none"
            >
                <path
                    d="M34 28 Q 70 60 100 56"
                    stroke="var(--color-primary)"
                    strokeOpacity="0.35"
                    strokeWidth="1.5"
                    strokeDasharray="4 4"
                    fill="none"
                />
                <path
                    d="M166 28 Q 130 60 100 56"
                    stroke="var(--color-primary)"
                    strokeOpacity="0.35"
                    strokeWidth="1.5"
                    strokeDasharray="4 4"
                    fill="none"
                />
                <path
                    d="M144 92 Q 124 76 100 60"
                    stroke="var(--color-primary)"
                    strokeOpacity="0.35"
                    strokeWidth="1.5"
                    strokeDasharray="4 4"
                    fill="none"
                />
            </svg>
            {nodes.map((node) => (
                <span
                    key={node.place}
                    className={`absolute flex size-11 items-center justify-center rounded-full ${node.tone} ${node.place}`}
                >
                    <node.icon className="size-5" />
                </span>
            ))}
            <span className="absolute top-1/2 left-1/2 flex size-14 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-2xl border border-border bg-card shadow-md">
                <ShieldCheck className="size-7 text-primary" />
            </span>
        </div>
    );
}
