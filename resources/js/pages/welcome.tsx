import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Check,
    ChevronRight,
    CircleCheckBig,
    ClipboardList,
    CopyCheck,
    FilePlus2,
    HandHeart,
    Info,
    LayoutDashboard,
    Layers,
    Lock,
    Menu,
    ScrollText,
    ShieldCheck,
    Sparkles,
    UserPlus,
    UserSearch,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { MouseEvent } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { CountUp } from '@/components/count-up';
import { IntroSplash } from '@/components/intro-splash';
import {
    AlertsPreview,
    AuditTimeline,
    CrossCheckArt,
    DashboardPreview,
    DataScopeArt,
    ProfilePreview,
    ProgramsArt,
    SectorsPreview,
    SignupArt,
    VerifiedChecklist,
    VerifyArt,
} from '@/components/landing-art';
import { ScrollReveal } from '@/components/scroll-reveal';
import { SiteFooter } from '@/components/site-footer';
import { ThemeToggle } from '@/components/theme-toggle';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { login, register } from '@/routes';

type Stats = {
    residents: number;
    households: number;
    programs: number;
    agencies: number;
};

const features = [
    {
        icon: Users,
        tile: 'blue',
        title: 'Resident Profiling',
        description:
            'Digital RBI records for households and residents, replacing fragmented paper-based systems with validated data.',
    },
    {
        icon: Layers,
        tile: 'green',
        title: 'Compound Vulnerability',
        description:
            'Automatically classifies residents into multiple sectors at once: Senior, PWD, OSY, Solo Parent, Pregnant.',
    },
    {
        icon: CopyCheck,
        tile: 'blue',
        title: 'Duplicate & Transfer Detection',
        description:
            'Screens every record across barangays to catch duplicates and cross-barangay transfers before they distort aid.',
    },
    {
        icon: LayoutDashboard,
        tile: 'green',
        title: 'Data-Driven Dashboard',
        description:
            'Live sector counts and age distribution so officials can distribute social services by actual need, not by area.',
    },
];

const residentSteps = [
    {
        icon: UserPlus,
        art: SignupArt,
        title: 'Create an account',
        description:
            'Register online and choose your barangay. It only takes a few minutes.',
    },
    {
        icon: BadgeCheck,
        art: VerifyArt,
        title: 'Send your form and ID',
        description:
            'Fill in the registration form and attach a photo of your valid ID. Your barangay reviews it online, or registers you in person.',
    },
    {
        icon: HandHeart,
        art: ProgramsArt,
        title: 'Access programs and updates',
        description:
            'See the programs you qualify for, apply online, and get announcements from your barangay.',
    },
];

const before = [
    'Paper lists that go out of date',
    'The same person on several lists',
    'Claims that are hard to verify',
    'Slots given out by guesswork',
];

const after = [
    'Residents verified by their own barangay',
    'Duplicates caught across barangays',
    'Eligible residents matched automatically by sector',
    'Every approval recorded',
];

const agencySteps = [
    {
        icon: FilePlus2,
        title: 'Publish a program',
        description:
            'Set the sectors it serves, the barangay, the dates and the number of slots.',
    },
    {
        icon: UserSearch,
        title: 'Eligible residents are matched',
        description:
            'The system finds residents whose verified profile fits your criteria.',
    },
    {
        icon: ClipboardList,
        title: 'Residents and barangay staff apply',
        description:
            'Residents apply themselves, or a Barangay Health Worker endorses them.',
    },
    {
        icon: CircleCheckBig,
        title: 'You review and decide',
        description:
            'Approve or reject each application. Approved residents become recorded beneficiaries.',
    },
];

// The two screenshots, each tied to the steps it shows. Real screens from the demo data.
const agencyPanels = [
    {
        number: '01',
        steps: 'Steps 1 and 2',
        title: 'Program targeting and slots',
        description:
            'Set up a program and choose who it is for. resiTrack shows how many residents qualify before you publish.',
        image: {
            src: '/images/landing/agency-targeting.webp',
            alt: 'The program form where an agency chooses the target barangay and the sectors a program serves, with a line saying about 13 active residents would qualify.',
            width: 1728,
            height: 940,
        },
        icon: Sparkles,
        payoff: 'Eligible residents are found for you from their verified profiles.',
    },
    {
        number: '02',
        steps: 'Steps 3 and 4',
        title: 'Application review',
        description:
            'See every application in one place and how many slots are left.',
        image: {
            src: '/images/landing/agency-review.webp',
            alt: 'A program page showing slots filled and an application with Approve and Reject buttons.',
            width: 1984,
            height: 893,
        },
        icon: CircleCheckBig,
        payoff: 'Approved residents are automatically recorded as program beneficiaries.',
    },
];

const trust = [
    {
        icon: BadgeCheck,
        art: VerifiedChecklist,
        title: 'Verified by the barangay',
        description:
            'A resident is only linked to an official record after barangay staff check their valid ID, online or in person.',
    },
    {
        icon: CopyCheck,
        art: CrossCheckArt,
        title: 'Checked across barangays',
        description:
            'Every new record is compared against all barangays, so one person cannot receive the same benefit twice.',
    },
    {
        icon: ScrollText,
        art: AuditTimeline,
        title: 'Every action on record',
        description:
            'Registrations, approvals and changes are written to an audit trail that shows who did what and when.',
    },
    {
        icon: Lock,
        art: DataScopeArt,
        title: 'Your programs, your data',
        description:
            'An agency only sees and manages its own programs and applications. Personal details stay with barangay staff.',
    },
];

const navLinks = [
    { label: 'For agencies', href: '#partners', internal: false },
    { label: 'How it works', href: '#how-it-works', internal: false },
    { label: 'Programs', href: '/programs', internal: true },
];

function MobileMenu({ isGuest }: { isGuest: boolean }) {
    const [open, setOpen] = useState(false);

    // While the drawer is open the page cannot scroll, so a plain #anchor jump is
    // swallowed. Close the drawer first, then scroll once it has finished closing.
    const goToSection = (hash: string) => (event: MouseEvent) => {
        event.preventDefault();
        setOpen(false);
        window.setTimeout(() => {
            document
                .querySelector(hash)
                ?.scrollIntoView({ behavior: 'smooth' });
            window.history.replaceState(null, '', hash);
        }, 320);
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <Button variant="outline" size="icon" aria-label="Open menu">
                    <Menu className="size-5" />
                </Button>
            </SheetTrigger>
            <SheetContent side="right" className="w-72 max-w-[85vw] p-0">
                <SheetHeader className="border-b border-border p-4">
                    <SheetTitle className="flex items-center gap-2">
                        <AppLogoIcon className="size-8" />
                        resiTrack
                    </SheetTitle>
                </SheetHeader>
                <nav aria-label="Menu" className="flex flex-col gap-1 p-3">
                    {navLinks.map((link) =>
                        link.internal ? (
                            <Link
                                key={link.label}
                                href={link.href}
                                className="rounded-md px-3 py-3 text-base font-medium hover:bg-accent"
                            >
                                {link.label}
                            </Link>
                        ) : (
                            <a
                                key={link.label}
                                href={link.href}
                                onClick={goToSection(link.href)}
                                className="rounded-md px-3 py-3 text-base font-medium hover:bg-accent"
                            >
                                {link.label}
                            </a>
                        ),
                    )}
                    {isGuest && (
                        <Button
                            asChild
                            variant="outline"
                            size="lg"
                            className="mt-3 rounded-full px-6"
                        >
                            <Link href={register()}>Register as resident</Link>
                        </Button>
                    )}
                </nav>
            </SheetContent>
        </Sheet>
    );
}

/** Real screenshots of the app (sample data only), framed as a browser and a phone. */
function DeviceMockups() {
    return (
        <div className="relative mx-auto w-full max-w-xl pb-16 sm:pb-20 lg:max-w-2xl">
            <div className="overflow-hidden rounded-xl border border-border bg-card shadow-2xl shadow-brand-navy/20">
                <div
                    className="flex items-center gap-1.5 border-b border-border bg-muted px-3 py-2"
                    aria-hidden="true"
                >
                    <span className="size-2.5 rounded-full bg-border" />
                    <span className="size-2.5 rounded-full bg-border" />
                    <span className="size-2.5 rounded-full bg-border" />
                </div>
                <img
                    src="/images/landing/dashboard.webp"
                    alt="The resiTrack dashboard for barangay staff, showing resident, household and duplicate alert totals with age and vulnerable sector charts."
                    width={1920}
                    height={900}
                    className="block w-full"
                />
            </div>
            <div className="absolute right-2 bottom-0 aspect-[9/17] w-[30%] overflow-hidden rounded-[1.4rem] border-[5px] border-slate-900 bg-slate-900 shadow-2xl shadow-black/30 sm:right-4">
                <img
                    src="/images/landing/phone.webp"
                    alt="The resiTrack resident dashboard on a phone, showing a verified profile and quick links to programs, applications and profile."
                    width={780}
                    height={1688}
                    className="block size-full object-cover object-top"
                />
            </div>
        </div>
    );
}

function Screenshot({
    src,
    alt,
    caption,
    width,
    height,
}: {
    src: string;
    alt: string;
    caption?: string;
    width: number;
    height: number;
}) {
    return (
        <figure>
            <div className="overflow-hidden rounded-xl border border-border bg-card shadow-lg shadow-brand-navy/10 transition-transform duration-300 hover:-translate-y-1">
                <img
                    src={src}
                    alt={alt}
                    width={width}
                    height={height}
                    loading="lazy"
                    className="block w-full"
                />
            </div>
            {caption && (
                <figcaption className="mt-3 text-sm text-muted-foreground">
                    {caption}
                </figcaption>
            )}
        </figure>
    );
}

export default function Welcome({ stats }: { stats: Stats }) {
    const { auth } = usePage().props;

    const numbers = [
        { value: stats.residents, label: 'Residents profiled' },
        { value: stats.households, label: 'Households registered' },
        { value: stats.programs, label: 'Programs open' },
        { value: stats.agencies, label: 'Partner agencies' },
    ];

    return (
        <>
            <Head title="Welcome" />
            <div className="relative min-h-screen bg-background bg-page-gradient text-foreground">
                <IntroSplash />
                {/* The city behind the page: it rises out of the hero and fades away on all sides, so the text never sits on it. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-x-0 top-[44rem] h-[28rem] overflow-hidden [mask-image:linear-gradient(to_bottom,transparent,black_35%,black_70%,transparent)] opacity-60 lg:top-[37rem] dark:opacity-25"
                >
                    <img
                        src="/images/landing/cdo.webp"
                        srcSet="/images/landing/cdo-960.webp 960w, /images/landing/cdo.webp 1672w"
                        sizes="100vw"
                        width={1672}
                        height={941}
                        alt=""
                        decoding="async"
                        className="size-full object-cover object-bottom"
                    />
                </div>
                <header className="relative z-10 mx-auto flex w-full max-w-6xl items-center justify-between gap-2 p-4 sm:gap-3 sm:p-6">
                    <Link
                        href="/"
                        id="site-logo"
                        className="flex shrink-0 items-center gap-2"
                    >
                        <AppLogoIcon className="size-9" />
                        <span className="text-lg font-semibold tracking-tight max-[340px]:sr-only">
                            resiTrack
                        </span>
                    </Link>

                    {/* Wide screens: every link inline. */}
                    <nav
                        aria-label="Main"
                        className="hidden items-center gap-2 md:flex"
                    >
                        {navLinks.map((link) => (
                            <Button
                                key={link.label}
                                asChild
                                variant="ghost"
                                size="sm"
                            >
                                {link.internal ? (
                                    <Link href={link.href}>{link.label}</Link>
                                ) : (
                                    <a href={link.href}>{link.label}</a>
                                )}
                            </Button>
                        ))}
                        <ThemeToggle />
                        {!auth.user && (
                            <Button asChild variant="ghost" size="sm">
                                <Link href={login()}>Log in</Link>
                            </Button>
                        )}
                    </nav>

                    {/* Phones and small tablets: the one action that matters stays visible, the rest go in a menu. */}
                    <div className="flex items-center gap-2 md:hidden">
                        <ThemeToggle />
                        {!auth.user && (
                            <Button
                                asChild
                                size="sm"
                                className="rounded-full px-4"
                            >
                                <Link href={login()}>Log in</Link>
                            </Button>
                        )}
                        <MobileMenu isGuest={!auth.user} />
                    </div>
                </header>

                <main className="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6">
                    <section className="grid items-center gap-12 py-10 lg:grid-cols-[0.9fr_1.1fr] lg:gap-6 lg:py-20">
                        <div>
                            <h1 className="text-4xl leading-[1.1] font-bold tracking-tight sm:text-5xl lg:text-6xl">
                                {['Track', 'today.'].map((word, i) => (
                                    <span
                                        key={word}
                                        className="intro-gate intro-word"
                                        style={
                                            {
                                                '--intro-delay': `${150 + i * 90}ms`,
                                            } as React.CSSProperties
                                        }
                                    >
                                        {word}
                                        {' '}
                                    </span>
                                ))}
                                <br />
                                {['Brighter', 'tomorrows.'].map((word, i) => (
                                    <span
                                        key={word}
                                        className="intro-gate intro-word text-primary"
                                        style={
                                            {
                                                '--intro-delay': `${420 + i * 90}ms`,
                                            } as React.CSSProperties
                                        }
                                    >
                                        {word}
                                        {i === 0 ? ' ' : ''}
                                    </span>
                                ))}
                            </h1>
                            <p className="intro-gate mt-6 max-w-lg animate-in text-base leading-7 text-muted-foreground delay-[700ms] duration-700 fade-in-0 fill-mode-both slide-in-from-bottom-4 motion-reduce:animate-none md:text-lg">
                                A smarter way to understand communities, track
                                services, and turn local data into meaningful
                                action, for every resident in every barangay.
                            </p>
                            <div className="intro-gate mt-8 flex animate-in flex-wrap gap-3 delay-[900ms] duration-700 fade-in-0 fill-mode-both slide-in-from-bottom-4 motion-reduce:animate-none">
                                <Button
                                    asChild
                                    size="lg"
                                    className="group rounded-full px-7 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-primary/30 active:translate-y-0 motion-reduce:transition-none motion-reduce:hover:translate-y-0"
                                >
                                    <Link
                                        href={auth.user ? '/programs' : login()}
                                    >
                                        {auth.user
                                            ? 'View Programs'
                                            : 'Access System'}
                                        <ArrowRight className="size-4 transition-transform duration-200 group-hover:translate-x-1 motion-reduce:transition-none motion-reduce:group-hover:translate-x-0" />
                                    </Link>
                                </Button>
                                {!auth.user && (
                                    <Button
                                        asChild
                                        size="lg"
                                        variant="outline"
                                        className="rounded-full px-7 transition-all duration-200 hover:-translate-y-0.5 hover:border-primary hover:text-primary hover:shadow-lg hover:shadow-brand-navy/10 active:translate-y-0 motion-reduce:transition-none motion-reduce:hover:translate-y-0"
                                    >
                                        <Link href={register()}>
                                            Register as resident
                                        </Link>
                                    </Button>
                                )}
                            </div>
                            <p className="mt-8 animate-in text-sm text-muted-foreground delay-500 duration-700 fade-in-0 fill-mode-both motion-reduce:animate-none">
                                Built for barangay staff, residents and partner
                                agencies, on the web and on your phone.
                            </p>
                        </div>
                        <div className="intro-gate animate-in delay-[500ms] duration-1000 fade-in-0 fill-mode-both slide-in-from-bottom-6 motion-reduce:animate-none">
                            <DeviceMockups />
                        </div>
                    </section>

                    <section
                        aria-label="resiTrack in numbers"
                        className="pt-4 pb-6 lg:pt-10"
                    >
                        <ScrollReveal>
                            <p className="inline-block rounded-full bg-card/80 px-3 py-1 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase backdrop-blur-sm">
                                resiTrack in numbers
                            </p>
                            <dl className="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                                {numbers.map((item) => (
                                    <div
                                        key={item.label}
                                        className="rounded-lg border border-border bg-card p-5 transition-transform duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-navy/10"
                                    >
                                        <dd className="text-3xl font-bold tracking-tight tabular-nums">
                                            <CountUp value={item.value} />
                                        </dd>
                                        <dt className="mt-1 text-sm text-muted-foreground">
                                            {item.label}
                                        </dt>
                                    </div>
                                ))}
                            </dl>
                        </ScrollReveal>
                    </section>

                    <section
                        id="partners"
                        className="scroll-mt-6 py-14 md:py-20"
                    >
                        <ScrollReveal className="max-w-2xl">
                            <p className="text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                                For partner agencies
                            </p>
                            <h2 className="mt-3 text-3xl font-bold tracking-tight md:text-4xl">
                                Reach the residents who actually qualify.
                            </h2>
                            <p className="mt-4 text-base leading-7 text-muted-foreground md:text-lg">
                                resiTrack gives agencies a verified, up to date
                                picture of who needs help, so programs reach the
                                right households and nobody collects twice.
                            </p>
                        </ScrollReveal>

                        <div className="mt-10 grid gap-4 md:grid-cols-2">
                            <ScrollReveal className="rounded-lg border border-border bg-card p-6">
                                <h3 className="text-sm font-semibold tracking-wider text-muted-foreground uppercase">
                                    Without it
                                </h3>
                                <ul className="mt-4 space-y-3">
                                    {before.map((item) => (
                                        <li
                                            key={item}
                                            className="flex items-start gap-3 text-sm"
                                        >
                                            <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                                <X
                                                    className="size-3"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                            </ScrollReveal>
                            <ScrollReveal
                                delay={100}
                                className="rounded-lg border border-success/40 bg-success/10 p-6"
                            >
                                <h3 className="text-sm font-semibold tracking-wider text-success-text uppercase">
                                    With resiTrack
                                </h3>
                                <ul className="mt-4 space-y-3">
                                    {after.map((item) => (
                                        <li
                                            key={item}
                                            className="flex items-start gap-3 text-sm"
                                        >
                                            <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-success text-success-foreground">
                                                <Check
                                                    className="size-3"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                            </ScrollReveal>
                        </div>

                        <div className="mt-14">
                            <ScrollReveal>
                                <h3 className="text-xl font-bold tracking-tight md:text-2xl">
                                    How an agency uses it
                                </h3>
                            </ScrollReveal>
                            {/* Four steps in a row with arrows between them, so they read as one flow. */}
                            <ol className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-8">
                                {agencySteps.map((step, index) => (
                                    <li key={step.title} className="relative">
                                        <ScrollReveal
                                            delay={index * 80}
                                            className="h-full rounded-lg border border-border bg-card p-5 transition-transform duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-navy/10"
                                        >
                                            <div className="flex items-center gap-3">
                                                <span className="flex size-8 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                                                    {index + 1}
                                                </span>
                                                <span className="flex size-10 items-center justify-center rounded-md bg-primary/10 text-primary">
                                                    <step.icon
                                                        className="size-5"
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                            </div>
                                            <h4 className="mt-4 font-semibold">
                                                {step.title}
                                            </h4>
                                            <p className="mt-1.5 text-sm text-muted-foreground">
                                                {step.description}
                                            </p>
                                        </ScrollReveal>
                                        {index < agencySteps.length - 1 && (
                                            <ArrowRight
                                                className="absolute top-1/2 -right-6 hidden size-4 -translate-y-1/2 text-primary/60 lg:block"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </li>
                                ))}
                            </ol>

                            {/* Each screenshot in a panel that says which steps it shows and what the system does for you. */}
                            <div className="mt-8 grid items-stretch gap-6 lg:grid-cols-2">
                                {agencyPanels.map((panel, index) => (
                                    <ScrollReveal
                                        key={panel.number}
                                        delay={index * 120}
                                        className="relative flex flex-col overflow-hidden rounded-xl border border-border bg-card p-5 md:p-6"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="pointer-events-none absolute top-2 right-4 text-7xl font-black tracking-tighter text-primary/10 select-none"
                                        >
                                            {panel.number}
                                        </span>
                                        <p className="relative text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                                            {panel.steps}
                                        </p>
                                        <h4 className="relative mt-2 text-lg font-bold tracking-tight md:text-xl">
                                            {panel.title}
                                        </h4>
                                        <p className="relative mt-1 text-sm text-muted-foreground">
                                            {panel.description}
                                        </p>
                                        <div className="mt-5 flex-1">
                                            <Screenshot
                                                src={panel.image.src}
                                                alt={panel.image.alt}
                                                width={panel.image.width}
                                                height={panel.image.height}
                                            />
                                        </div>
                                        <p className="mt-5 flex items-start gap-2.5 rounded-lg bg-success/10 px-4 py-3 text-sm font-medium text-success-text">
                                            <panel.icon
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {panel.payoff}
                                        </p>
                                    </ScrollReveal>
                                ))}
                            </div>
                        </div>

                        <div className="mt-14">
                            <ScrollReveal className="max-w-2xl">
                                <p className="text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                                    Why resiTrack
                                </p>
                                <h3 className="mt-3 text-xl font-bold tracking-tight md:text-2xl">
                                    Why you can{' '}
                                    <span className="text-primary">
                                        rely on the data
                                    </span>
                                </h3>
                                <p className="mt-2 text-muted-foreground">
                                    Accurate, verified, and secure, so the right
                                    people receive the right support.
                                </p>
                            </ScrollReveal>
                            {/* Each reason with a small picture of it at work, lined up along the bottom of the cards. */}
                            <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {trust.map((item, index) => (
                                    <ScrollReveal
                                        key={item.title}
                                        delay={index * 80}
                                        className="flex flex-col rounded-xl border border-border bg-card p-5 transition-transform duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-navy/10"
                                    >
                                        <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <item.icon
                                                className="size-6"
                                                strokeWidth={2.25}
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <h4 className="mt-4 font-semibold">
                                            {item.title}
                                        </h4>
                                        <p className="mt-1.5 text-sm text-muted-foreground">
                                            {item.description}
                                        </p>
                                        <div className="mt-auto pt-5">
                                            <item.art />
                                        </div>
                                    </ScrollReveal>
                                ))}
                            </div>
                        </div>

                        <ScrollReveal className="relative mt-14 overflow-hidden rounded-xl bg-brand-navy bg-brand-gradient p-8 text-white md:p-10">
                            {/* The brand wave and a clear shield on the right. */}
                            <svg
                                aria-hidden="true"
                                viewBox="0 0 400 200"
                                preserveAspectRatio="xMaxYMax slice"
                                className="pointer-events-none absolute inset-0 size-full"
                            >
                                <path
                                    d="M150 200 C 240 170, 320 110, 420 100 V200Z"
                                    fill="var(--color-brand-green)"
                                    opacity="0.35"
                                />
                                <path
                                    d="M220 200 C 290 180, 350 150, 420 146 V200Z"
                                    fill="var(--color-brand-cyan)"
                                    opacity="0.35"
                                />
                            </svg>
                            <span
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 right-10 hidden size-36 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 ring-1 ring-white/20 md:flex lg:right-20"
                            >
                                <ShieldCheck
                                    className="size-20 text-white drop-shadow-lg"
                                    strokeWidth={1.75}
                                />
                            </span>
                            <div className="relative max-w-2xl">
                                <h3 className="text-2xl font-bold tracking-tight md:text-3xl">
                                    Want your agency on resi
                                    <span className="text-brand-cyan">
                                        Track
                                    </span>
                                    ?
                                </h3>
                                <p className="mt-2 text-white/75">
                                    Partner agency accounts are set up through
                                    your barangay office or city hall. Contact
                                    them to request access, then log in to
                                    publish your first program.
                                </p>
                                {!auth.user && (
                                    <Button
                                        asChild
                                        variant="secondary"
                                        size="lg"
                                        className="mt-6 rounded-full px-6"
                                    >
                                        <Link href={login()}>
                                            Log in to your account
                                            <ChevronRight
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </ScrollReveal>
                    </section>

                    <section
                        id="how-it-works"
                        className="scroll-mt-6 py-10 md:py-14"
                    >
                        <ScrollReveal className="max-w-xl">
                            <p className="text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                                For residents
                            </p>
                            <h2 className="mt-3 text-2xl font-bold tracking-tight md:text-3xl">
                                How it{' '}
                                <span className="text-primary">works</span>
                            </h2>
                            <p className="mt-2 text-muted-foreground">
                                Getting started takes three steps.
                            </p>
                        </ScrollReveal>
                        <ol className="mt-8 grid gap-4 md:grid-cols-3 md:gap-10">
                            {residentSteps.map((step, index) => (
                                <li key={step.title} className="relative">
                                    <ScrollReveal
                                        delay={index * 80}
                                        className="h-full rounded-xl border border-border bg-card p-6 transition-transform duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-navy/10"
                                    >
                                        <div className="relative">
                                            <span className="absolute top-0 left-0 flex size-8 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                                                {index + 1}
                                            </span>
                                            <step.art />
                                        </div>
                                        <h3 className="mt-4 text-lg font-semibold">
                                            {step.title}
                                        </h3>
                                        <p className="mt-1.5 text-sm text-muted-foreground">
                                            {step.description}
                                        </p>
                                    </ScrollReveal>
                                    {index < residentSteps.length - 1 && (
                                        <ArrowRight
                                            className="absolute top-1/2 -right-8 hidden size-5 -translate-y-1/2 text-primary/60 md:block"
                                            aria-hidden="true"
                                        />
                                    )}
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section id="features" className="scroll-mt-6 pt-6 pb-20">
                        <ScrollReveal className="max-w-2xl">
                            <p className="text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                                What resiTrack does
                            </p>
                            <h2 className="mt-3 text-2xl font-bold tracking-tight md:text-3xl">
                                A smarter way to manage{' '}
                                <span className="text-primary">
                                    resident data
                                </span>
                            </h2>
                            <p className="mt-2 text-muted-foreground">
                                resiTrack helps barangays deliver the right
                                support to the right people.
                            </p>
                        </ScrollReveal>
                        <div className="mt-8 grid gap-4 md:grid-cols-2">
                            {features.map((feature, index) => (
                                <ScrollReveal
                                    key={feature.title}
                                    delay={index * 80}
                                    className="@container rounded-xl border border-border bg-card p-6 transition-transform duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-navy/10"
                                >
                                    <div className="flex flex-col gap-5 @[30rem]:flex-row @[30rem]:items-center">
                                        <div className="flex min-w-0 flex-1 items-start gap-4 @[30rem]:flex-col @[30rem]:gap-4">
                                            <span
                                                className={
                                                    feature.tile === 'green'
                                                        ? 'flex size-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-green to-emerald-600 text-white shadow-md shadow-brand-green/25'
                                                        : 'flex size-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-blue to-brand-navy-soft text-white shadow-md shadow-brand-blue/25'
                                                }
                                            >
                                                <feature.icon
                                                    className="size-6"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <div className="min-w-0">
                                                <h3 className="text-lg font-semibold">
                                                    {feature.title}
                                                </h3>
                                                <p className="mt-1.5 text-sm text-muted-foreground">
                                                    {feature.description}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="w-full @[30rem]:w-48 @[30rem]:shrink-0">
                                            {index === 0 && <ProfilePreview />}
                                            {index === 1 && <SectorsPreview />}
                                            {index === 2 && <AlertsPreview />}
                                            {index === 3 && (
                                                <DashboardPreview
                                                    total={stats.residents}
                                                />
                                            )}
                                        </div>
                                    </div>
                                </ScrollReveal>
                            ))}
                        </div>
                    </section>

                    <div className="mx-auto mb-10 flex max-w-3xl items-start gap-4 rounded-xl border border-info/30 bg-info/10 p-5 shadow-lg shadow-brand-navy/10">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-info/15 text-info-text">
                            <Info className="size-5" aria-hidden="true" />
                        </span>
                        <p className="text-sm leading-6">
                            <strong>Disclaimer:</strong> resiTrack is a resident
                            profiling and social services system for barangays
                            in Cagayan de Oro City, built as a capstone project.
                            It is <em>not</em> an official platform of the
                            Philippine government or any national agency. Each
                            participating barangay office is responsible for
                            verifying resident information and deciding how it
                            is used.
                        </p>
                    </div>
                </main>

                <SiteFooter />
            </div>
        </>
    );
}
