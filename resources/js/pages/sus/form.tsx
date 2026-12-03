import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent, ReactNode, Ref } from 'react';
import InputError from '@/components/input-error';
import { PublicPage } from '@/components/public-page';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type Choices = Record<string, string>;

type Props = {
    open: boolean;
    study: {
        title: string;
        researchers: string | null;
        contact: string | null;
    };
    answerKey: string;
    barangays: string[];
    roles: Choices;
    ageGroups: Choices;
    devices: Choices;
    webUse: Choices;
    tasks: Record<string, Choices>;
    statements: Choices;
    statementsCeb: Choices;
    scale: string[];
    scaleCeb: string[];
};

type Values = {
    answer_key: string;
    consent: boolean;
    role: string;
    barangay: string;
    age_group: string;
    device: string;
    web_use: string;
    tasks: string[];
    tasks_other: string;
    answers: Record<string, string>;
    name: string;
    email: string;
    comments: string;
    website: string;
};

type TextField =
    | 'barangay'
    | 'age_group'
    | 'device'
    | 'web_use'
    | 'tasks_other'
    | 'name'
    | 'email'
    | 'comments'
    | 'website';

type Step = {
    id: string;
    title: string;
    done: boolean;
    note?: string;
};

const ROW =
    'flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 text-base transition-colors hover:bg-accent has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 sm:min-h-11 sm:text-sm';

const BOX =
    'w-full rounded-lg border border-input bg-background px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive sm:text-sm';

const CHOICE_INPUT = 'size-5 shrink-0 accent-primary outline-none sm:size-4';

/** A numbered part of the form; the number matches the paper copy and the side panel. */
function Section({
    id,
    step,
    title,
    children,
}: {
    id: string;
    step: number;
    title: string;
    children: ReactNode;
}) {
    return (
        <Card
            id={id}
            aria-labelledby={`${id}-title`}
            className="scroll-mt-4 gap-0 py-5 sm:py-6"
            role="region"
        >
            <CardContent className="space-y-6 px-4 sm:px-6">
                <h2
                    id={`${id}-title`}
                    className="flex items-center gap-3 text-lg font-semibold tracking-tight"
                >
                    <span
                        aria-hidden="true"
                        className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                    >
                        {step}
                    </span>
                    {title}
                </h2>
                {children}
            </CardContent>
        </Card>
    );
}

/** One question with a few choices, each a whole row that can be tapped. */
function Question({
    name,
    legend,
    choices,
    value,
    onChange,
    error,
}: {
    name: string;
    legend: string;
    choices: Choices;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <fieldset>
            <legend className="mb-2 font-medium">
                {legend} <span className="text-destructive">*</span>
            </legend>
            <div className="grid gap-2 sm:grid-cols-2">
                {Object.entries(choices).map(([key, label]) => (
                    <label key={key} className={ROW}>
                        <input
                            type="radio"
                            name={name}
                            value={key}
                            checked={value === key}
                            onChange={() => onChange(key)}
                            className={CHOICE_INPUT}
                        />
                        {label}
                    </label>
                ))}
            </div>
            <InputError message={error} className="mt-2" />
        </fieldset>
    );
}

/**
 * One of the ten statements. Every answer carries its words, so nobody has to remember which end
 * means agree. Where there is room the five sit side by side; on a narrow screen, or when the
 * phone's text is set large (the container query is in rem, so it follows the text size), they
 * become full-width rows. The Bisaya lines are a guide read the same way to everyone; the English
 * is the official wording, and the stored answer is the number either way.
 */
function Statement({
    ref,
    name,
    number,
    text,
    translation,
    scale,
    scaleCeb,
    value,
    onChange,
    error,
}: {
    ref?: Ref<HTMLFieldSetElement>;
    name: string;
    number: number;
    text: string;
    translation?: string;
    scale: string[];
    scaleCeb: string[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <fieldset
            ref={ref}
            className="@container scroll-mt-20 border-t pt-5 first:border-t-0 first:pt-0"
        >
            <legend className="float-left mb-3 flex w-full gap-3 leading-6 font-medium">
                <span
                    aria-hidden="true"
                    className={cn(
                        'mt-px flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold transition-colors',
                        value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'text-muted-foreground',
                    )}
                >
                    {value ? <Check className="size-3.5" /> : number}
                </span>
                <span className="min-w-0">
                    <span className="sr-only">{number}. </span>
                    {text}
                    {translation && (
                        <span
                            lang="ceb"
                            className="mt-1 block text-sm leading-5 font-normal text-muted-foreground italic"
                        >
                            {translation}
                        </span>
                    )}
                </span>
            </legend>
            <div className="clear-both grid gap-2 @xl:grid-cols-5">
                {scale.map((label, index) => {
                    const answer = String(index + 1);
                    const chosen = value === answer;

                    return (
                        <label
                            key={answer}
                            className={cn(
                                'flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 transition-colors hover:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                                '@xl:min-h-24 @xl:flex-col @xl:justify-center @xl:gap-1 @xl:px-1 @xl:text-center',
                                chosen &&
                                    'border-primary bg-primary text-primary-foreground hover:bg-primary',
                            )}
                        >
                            <input
                                type="radio"
                                name={name}
                                value={answer}
                                checked={chosen}
                                onChange={() => onChange(answer)}
                                className="sr-only"
                            />
                            <span
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-full border text-lg font-semibold @xl:size-auto @xl:border-0',
                                    chosen
                                        ? 'border-primary-foreground/60'
                                        : 'bg-background @xl:bg-transparent',
                                )}
                            >
                                {answer}
                            </span>
                            <span className="min-w-0 leading-tight">
                                <span className="block text-sm font-medium @xl:text-xs">
                                    {label}
                                </span>
                                {scaleCeb[index] && (
                                    <span
                                        lang="ceb"
                                        aria-hidden="true"
                                        className={cn(
                                            'mt-0.5 block text-sm italic @xl:text-[11px]',
                                            chosen
                                                ? 'text-primary-foreground/85'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {scaleCeb[index]}
                                    </span>
                                )}
                            </span>
                        </label>
                    );
                })}
            </div>
            <InputError message={error} className="mt-2" />
        </fieldset>
    );
}

function Notice({ study }: { study: Props['study'] }) {
    return (
        <div className="space-y-3 text-sm leading-6 text-muted-foreground">
            <p>
                This questionnaire is part of the capstone study{' '}
                <strong className="font-medium text-foreground">
                    {study.title}
                </strong>
                {study.researchers ? ` by ${study.researchers}` : ''}.
            </p>
            <ul className="list-disc space-y-1.5 pl-5">
                <li>
                    Rate each statement from 1 (Strongly Disagree) to 5
                    (Strongly Agree). There are no wrong answers. If you cannot
                    decide, choose 3.
                </li>
                <li>
                    We are testing the system, not you. Your answers are not
                    linked to any resiTrack account and do not affect your
                    records, applications or benefits in any way.
                </li>
                <li>Name and email are optional.</li>
            </ul>
            <p className="rounded-lg border-l-4 border-primary bg-primary/5 p-3">
                <strong className="font-semibold text-foreground">
                    Data privacy (RA 10173).
                </strong>{' '}
                Taking part is voluntary, and you may stop at any time before
                you send your answers. They are used only for this research and
                reported as group results. Any personal details you give are
                used only to verify participation, are kept confidential, and
                are kept only as long as the study requires. Please do not type
                your Resident ID, PhilSys number, password, health details or
                other people's information. For questions, or to view or delete
                your data,{' '}
                {study.contact
                    ? `write to ${study.contact}`
                    : 'tell the researcher who showed you resiTrack'}
                .
            </p>
        </div>
    );
}

function Meter({ value, total }: { value: number; total: number }) {
    return (
        <div
            aria-hidden="true"
            className="h-1.5 overflow-hidden rounded-full bg-muted"
        >
            <div
                className="h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none"
                style={{ width: `${(value / total) * 100}%` }}
            />
        </div>
    );
}

/** The side panel on a computer: where each part stands, and the send button always in reach. */
function ProgressPanel({
    steps,
    answered,
    total,
    processing,
}: {
    steps: Step[];
    answered: number;
    total: number;
    processing: boolean;
}) {
    return (
        <aside className="sticky top-6 hidden lg:block">
            <nav
                aria-label="Parts of the questionnaire"
                className="rounded-xl border bg-card p-4 shadow-sm"
            >
                <p className="text-sm font-semibold">Your progress</p>
                <ol className="mt-3 space-y-1">
                    {steps.map((step, index) => (
                        <li key={step.id}>
                            <a
                                href={`#${step.id}`}
                                className="flex items-start gap-3 rounded-md px-2 py-2 text-sm transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            >
                                <span
                                    className={cn(
                                        'flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                                        step.done
                                            ? 'border-success bg-success text-success-foreground'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {step.done ? (
                                        <Check className="size-3.5" />
                                    ) : (
                                        index + 1
                                    )}
                                    <span className="sr-only">
                                        {step.done ? ', done' : ''}
                                    </span>
                                </span>
                                <span className="min-w-0 leading-tight">
                                    <span className="block font-medium">
                                        {step.title}
                                    </span>
                                    {step.note && (
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {step.note}
                                        </span>
                                    )}
                                </span>
                            </a>
                        </li>
                    ))}
                </ol>
                <div className="mt-3 space-y-1.5 border-t pt-3">
                    <p className="text-xs text-muted-foreground">
                        {answered} of {total} statements answered
                    </p>
                    <Meter value={answered} total={total} />
                </div>
                <Button
                    type="submit"
                    form="sus-form"
                    className="mt-4 w-full"
                    disabled={processing}
                >
                    {processing && <Spinner />}
                    Send my answers
                </Button>
            </nav>
        </aside>
    );
}

export default function SusForm(props: Props) {
    const { statements, statementsCeb, scale, scaleCeb, tasks } = props;
    const questions = Object.keys(statements);
    const statementRefs = useRef<Record<string, HTMLFieldSetElement | null>>(
        {},
    );
    const { data, setData, post, processing, errors, clearErrors } =
        useForm<Values>({
            answer_key: props.answerKey,
            consent: false,
            role: '',
            barangay: '',
            age_group: '',
            device: '',
            web_use: '',
            tasks: [],
            tasks_other: '',
            answers: {},
            name: '',
            email: '',
            comments: '',
            website: '',
        });
    const error = errors as Record<string, string | undefined>;
    const answered = questions.filter((q) => data.answers[q]).length;
    const ownTasks = data.role ? tasks[data.role] : undefined;

    if (!props.open) {
        return (
            <PublicPage
                title="The questionnaire is closed"
                intro="Thank you for your interest. The study has finished collecting answers."
            >
                {null}
            </PublicPage>
        );
    }

    const aboutDone = Boolean(
        data.role &&
        data.barangay &&
        data.age_group &&
        data.device &&
        data.web_use,
    );
    const steps: Step[] = [
        { id: 'sus-start', title: 'Before you start', done: data.consent },
        { id: 'sus-about', title: 'About you', done: aboutDone },
        ...(ownTasks
            ? [
                  {
                      id: 'sus-tried',
                      title: 'What you tried or saw',
                      done: data.tasks.length > 0 || data.tasks_other !== '',
                      note: 'Tick what applies',
                  },
              ]
            : []),
        {
            id: 'sus-statements',
            title: 'The 10 statements',
            done: answered === questions.length,
            note: `${answered} of ${questions.length} answered`,
        },
        {
            id: 'sus-optional',
            title: 'Comments',
            done: false,
            note: 'Optional',
        },
    ];
    const stepNumber = (id: string) =>
        steps.findIndex((step) => step.id === id) + 1;

    // A message goes away as soon as its answer changes.
    const fixed = (field: string) =>
        clearErrors(field as Parameters<typeof clearErrors>[0]);

    const set = (key: TextField) => (value: string) => {
        setData(key, value);
        fixed(key);
    };

    const toggleTask = (key: string, on: boolean) =>
        setData(
            'tasks',
            on
                ? [...data.tasks, key]
                : data.tasks.filter((task) => task !== key),
        );

    // After a first answer, bring the next statement into view if it is still open, so a phone
    // user can keep going with one thumb. Changing an answer does not move the page.
    const answer = (question: string, index: number, value: string) => {
        const first = !data.answers[question];

        setData((current) => ({
            ...current,
            answers: { ...current.answers, [question]: value },
        }));
        fixed(`answers.${question}`);

        const next = questions[index + 1];

        if (!first || !next || data.answers[next]) {
            return;
        }

        const still = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        window.setTimeout(
            () =>
                statementRefs.current[next]?.scrollIntoView({
                    behavior: still ? 'auto' : 'smooth',
                    block: 'nearest',
                }),
            150,
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Replaces this page in the history, so going Back on a shared device cannot show the answers.
        post('/sus', { preserveScroll: 'errors', replace: true });
    };

    return (
        <PublicPage
            title="System Usability Scale (SUS) Questionnaire"
            intro="Please answer right after you try or watch resiTrack. It takes about 3 minutes."
            wide
        >
            <div className="lg:grid lg:grid-cols-[minmax(0,1fr)_15rem] lg:items-start lg:gap-8">
                <form
                    id="sus-form"
                    onSubmit={submit}
                    noValidate
                    autoComplete="off"
                    className="space-y-4 sm:space-y-5"
                >
                    <Section
                        id="sus-start"
                        step={stepNumber('sus-start')}
                        title="Before you start"
                    >
                        <Notice study={props.study} />
                        <div>
                            <label
                                className={cn(ROW, 'items-start font-medium')}
                            >
                                <input
                                    type="checkbox"
                                    checked={data.consent}
                                    onChange={(e) => {
                                        setData('consent', e.target.checked);
                                        fixed('consent');
                                    }}
                                    className={cn(CHOICE_INPUT, 'mt-0.5')}
                                />
                                I am 18 or older, I have read the notice above,
                                and I agree to take part voluntarily.
                            </label>
                            <InputError
                                message={error.consent}
                                className="mt-2"
                            />
                        </div>
                    </Section>

                    <Section
                        id="sus-about"
                        step={stepNumber('sus-about')}
                        title="About you"
                    >
                        <Question
                            name="role"
                            legend="I am a..."
                            choices={props.roles}
                            value={data.role}
                            onChange={(role) => {
                                setData((current) => ({
                                    ...current,
                                    role,
                                    tasks: [],
                                    tasks_other: '',
                                }));
                                fixed('role');
                            }}
                            error={error.role}
                        />
                        <div>
                            <Label
                                htmlFor="sus_barangay"
                                className="mb-2 text-base"
                            >
                                My barangay{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <select
                                id="sus_barangay"
                                value={data.barangay}
                                onChange={(e) =>
                                    set('barangay')(e.target.value)
                                }
                                className={cn(BOX, 'h-12 sm:h-11')}
                            >
                                <option value="">Choose one</option>
                                {props.barangays.map((barangay) => (
                                    <option key={barangay} value={barangay}>
                                        {barangay}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={error.barangay}
                                className="mt-2"
                            />
                        </div>
                        <Question
                            name="age_group"
                            legend="My age group"
                            choices={props.ageGroups}
                            value={data.age_group}
                            onChange={set('age_group')}
                            error={error.age_group}
                        />
                        <Question
                            name="device"
                            legend="What did you use to try resiTrack?"
                            choices={props.devices}
                            value={data.device}
                            onChange={set('device')}
                            error={error.device}
                        />
                        <Question
                            name="web_use"
                            legend="How often do you use websites or apps?"
                            choices={props.webUse}
                            value={data.web_use}
                            onChange={set('web_use')}
                            error={error.web_use}
                        />
                    </Section>

                    {ownTasks && (
                        <Section
                            id="sus-tried"
                            step={stepNumber('sus-tried')}
                            title="What you tried or saw"
                        >
                            <fieldset>
                                <legend className="mb-2 font-medium">
                                    Check all that apply
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {Object.entries(ownTasks).map(
                                        ([key, label]) => (
                                            <label key={key} className={ROW}>
                                                <input
                                                    type="checkbox"
                                                    checked={data.tasks.includes(
                                                        key,
                                                    )}
                                                    onChange={(e) =>
                                                        toggleTask(
                                                            key,
                                                            e.target.checked,
                                                        )
                                                    }
                                                    className={CHOICE_INPUT}
                                                />
                                                {label}
                                            </label>
                                        ),
                                    )}
                                </div>
                            </fieldset>
                            <div>
                                <Label htmlFor="sus_other" className="mb-2">
                                    Something else (optional)
                                </Label>
                                <Input
                                    id="sus_other"
                                    value={data.tasks_other}
                                    maxLength={150}
                                    onChange={(e) =>
                                        set('tasks_other')(e.target.value)
                                    }
                                />
                                <InputError
                                    message={error.tasks_other ?? error.tasks}
                                    className="mt-2"
                                />
                            </div>
                        </Section>
                    )}

                    <Section
                        id="sus-statements"
                        step={stepNumber('sus-statements')}
                        title="The 10 statements"
                    >
                        <p className="text-sm text-muted-foreground">
                            Think about your whole experience with resiTrack and
                            give your first reaction. 1 means Strongly Disagree
                            and 5 means Strongly Agree.
                            <span lang="ceb" className="mt-1 block italic">
                                Hunahunaa ang tibuok nimong kasinatian sa
                                resiTrack ug ihatag ang imong unang tubag. Ang 1
                                nagpasabot nga Dili gyud ko uyon, ug ang 5
                                nagpasabot nga Uyon gyud ko. Ang Bisaya nga
                                hubad naa sa ilalom sa matag pahayag.
                            </span>
                        </p>
                        {/* Stays at the top of the screen while answering on a phone or tablet;
                            a computer has the side panel instead. */}
                        <div className="sticky top-0 z-10 -mx-4 border-b bg-card px-4 py-2.5 sm:-mx-6 sm:px-6 lg:hidden">
                            <p
                                aria-live="polite"
                                className="mb-1.5 text-sm font-medium"
                            >
                                {answered} of {questions.length} answered
                            </p>
                            <Meter value={answered} total={questions.length} />
                        </div>
                        <div className="space-y-5">
                            {questions.map((question, index) => (
                                <Statement
                                    key={question}
                                    ref={(element) => {
                                        statementRefs.current[question] =
                                            element;
                                    }}
                                    name={question}
                                    number={index + 1}
                                    text={statements[question]}
                                    translation={statementsCeb[question]}
                                    scale={scale}
                                    scaleCeb={scaleCeb}
                                    value={data.answers[question] ?? ''}
                                    onChange={(value) =>
                                        answer(question, index, value)
                                    }
                                    error={error[`answers.${question}`]}
                                />
                            ))}
                        </div>
                    </Section>

                    <Section
                        id="sus-optional"
                        step={stepNumber('sus-optional')}
                        title="Comments (optional)"
                    >
                        <div>
                            <Label htmlFor="sus_comments" className="mb-2">
                                Comments or suggestions
                            </Label>
                            <textarea
                                id="sus_comments"
                                rows={4}
                                maxLength={2000}
                                value={data.comments}
                                onChange={(e) =>
                                    set('comments')(e.target.value)
                                }
                                className={cn(BOX, 'py-2')}
                            />
                            <InputError
                                message={error.comments}
                                className="mt-2"
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="sus_name" className="mb-2">
                                    Full name
                                </Label>
                                <Input
                                    id="sus_name"
                                    value={data.name}
                                    maxLength={150}
                                    autoComplete="off"
                                    className="h-12 text-base sm:h-9 sm:text-sm"
                                    onChange={(e) =>
                                        set('name')(e.target.value)
                                    }
                                />
                                <InputError
                                    message={error.name}
                                    className="mt-2"
                                />
                            </div>
                            <div>
                                <Label htmlFor="sus_email" className="mb-2">
                                    Email address
                                </Label>
                                <Input
                                    id="sus_email"
                                    type="email"
                                    value={data.email}
                                    maxLength={150}
                                    autoComplete="off"
                                    className="h-12 text-base sm:h-9 sm:text-sm"
                                    onChange={(e) =>
                                        set('email')(e.target.value)
                                    }
                                />
                                <InputError
                                    message={error.email}
                                    className="mt-2"
                                />
                            </div>
                        </div>
                    </Section>

                    {/* Nobody sees this; only a script fills it in. */}
                    <div aria-hidden="true" className="sr-only">
                        <label htmlFor="sus_website">Leave this empty</label>
                        <input
                            id="sus_website"
                            tabIndex={-1}
                            autoComplete="off"
                            value={data.website}
                            onChange={(e) => set('website')(e.target.value)}
                        />
                    </div>

                    <div className="space-y-3">
                        {Object.keys(errors).length > 0 && (
                            <p
                                role="alert"
                                className="text-sm font-medium text-destructive"
                            >
                                {error.limit ??
                                    'Some answers are missing or need fixing. Please check the messages above.'}
                            </p>
                        )}
                        {answered < questions.length && (
                            <p className="text-sm text-muted-foreground">
                                {questions.length - answered} of the 10
                                statements still need an answer.
                            </p>
                        )}
                        <Button
                            type="submit"
                            size="lg"
                            className="h-12 w-full text-base"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Send my answers
                        </Button>
                    </div>
                </form>

                <ProgressPanel
                    steps={steps}
                    answered={answered}
                    total={questions.length}
                    processing={processing}
                />
            </div>
        </PublicPage>
    );
}
