import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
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

const ROW =
    'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm transition-colors hover:bg-accent has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50';

const BOX =
    'w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive';

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Card>
            <CardContent className="space-y-6">
                <h2 className="text-lg font-semibold tracking-tight">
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
                            className="size-4 shrink-0 accent-primary outline-none"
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
 * One of the ten statements: five large numbers in a row, so it works with a thumb. The Bisaya line
 * under the English is a guide read the same way to everyone; the English is the official wording.
 */
function Statement({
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
        <fieldset className="border-t pt-5">
            <legend className="float-left mb-3 w-full leading-6 font-medium">
                {number}. {text}
                {translation && (
                    <span
                        lang="ceb"
                        className="mt-1 block text-sm leading-5 font-normal text-muted-foreground italic"
                    >
                        {translation}
                    </span>
                )}
            </legend>
            <div className="clear-both grid grid-cols-5 gap-1.5 sm:gap-2">
                {scale.map((label, index) => {
                    const answer = String(index + 1);

                    return (
                        <label
                            key={answer}
                            className={cn(
                                'relative flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-lg border text-center transition-colors hover:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                                value === answer &&
                                    'border-primary bg-primary text-primary-foreground hover:bg-primary',
                            )}
                        >
                            <input
                                type="radio"
                                name={name}
                                value={answer}
                                checked={value === answer}
                                onChange={() => onChange(answer)}
                                className="sr-only"
                            />
                            <span className="text-lg font-semibold">
                                {answer}
                            </span>
                            <span className="px-0.5 text-xs leading-tight max-sm:sr-only">
                                {label}
                            </span>
                            {scaleCeb[index] && (
                                <span
                                    lang="ceb"
                                    aria-hidden="true"
                                    className={cn(
                                        'mt-0.5 px-0.5 text-[11px] leading-tight italic max-sm:hidden',
                                        value === answer
                                            ? 'text-primary-foreground/85'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {scaleCeb[index]}
                                </span>
                            )}
                        </label>
                    );
                })}
            </div>
            <div
                aria-hidden="true"
                className="mt-1.5 flex justify-between gap-4 text-xs text-muted-foreground sm:hidden"
            >
                <span>
                    {scale[0]}
                    {scaleCeb[0] && (
                        <span lang="ceb" className="block italic">
                            {scaleCeb[0]}
                        </span>
                    )}
                </span>
                <span className="text-right">
                    {scale[scale.length - 1]}
                    {scaleCeb[scale.length - 1] && (
                        <span lang="ceb" className="block italic">
                            {scaleCeb[scale.length - 1]}
                        </span>
                    )}
                </span>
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

export default function SusForm(props: Props) {
    const { statements, statementsCeb, scale, scaleCeb, tasks } = props;
    const questions = Object.keys(statements);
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

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Replaces this page in the history, so going Back on a shared device cannot show the answers.
        post('/sus', { preserveScroll: 'errors', replace: true });
    };

    return (
        <PublicPage
            title="System Usability Scale (SUS) Questionnaire"
            intro="Please answer right after you try or watch resiTrack. It takes about 3 minutes."
        >
            <form
                onSubmit={submit}
                noValidate
                autoComplete="off"
                className="space-y-5"
            >
                <Section title="Before you start">
                    <Notice study={props.study} />
                    <div>
                        <label className={cn(ROW, 'items-start font-medium')}>
                            <input
                                type="checkbox"
                                checked={data.consent}
                                onChange={(e) => {
                                    setData('consent', e.target.checked);
                                    fixed('consent');
                                }}
                                className="mt-0.5 size-4 shrink-0 accent-primary outline-none"
                            />
                            I am 18 or older, I have read the notice above, and
                            I agree to take part voluntarily.
                        </label>
                        <InputError message={error.consent} className="mt-2" />
                    </div>
                </Section>

                <Section title="About you">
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
                            onChange={(e) => set('barangay')(e.target.value)}
                            className={cn(BOX, 'h-11')}
                        >
                            <option value="">Choose one</option>
                            {props.barangays.map((barangay) => (
                                <option key={barangay} value={barangay}>
                                    {barangay}
                                </option>
                            ))}
                        </select>
                        <InputError message={error.barangay} className="mt-2" />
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
                    <Section title="What you tried or saw">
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
                                                className="size-4 shrink-0 accent-primary outline-none"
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

                <Section title="System Usability Scale">
                    <p className="text-sm text-muted-foreground">
                        Think about your whole experience with resiTrack and
                        give your first reaction. 1 means Strongly Disagree and
                        5 means Strongly Agree.
                        <span lang="ceb" className="mt-1 block italic">
                            Hunahunaa ang tibuok nimong kasinatian sa resiTrack
                            ug ihatag ang imong unang tubag. Ang 1 nagpasabot
                            nga Dili gyud ko uyon, ug ang 5 nagpasabot nga Uyon
                            gyud ko. Ang Bisaya nga hubad naa sa ilalom sa matag
                            pahayag.
                        </span>
                    </p>
                    <div className="space-y-5">
                        {questions.map((question, index) => (
                            <Statement
                                key={question}
                                name={question}
                                number={index + 1}
                                text={statements[question]}
                                translation={statementsCeb[question]}
                                scale={scale}
                                scaleCeb={scaleCeb}
                                value={data.answers[question] ?? ''}
                                onChange={(answer) => {
                                    setData((current) => ({
                                        ...current,
                                        answers: {
                                            ...current.answers,
                                            [question]: answer,
                                        },
                                    }));
                                    fixed(`answers.${question}`);
                                }}
                                error={error[`answers.${question}`]}
                            />
                        ))}
                    </div>
                    <p
                        aria-live="polite"
                        className="text-sm text-muted-foreground"
                    >
                        {answered} of {questions.length} answered
                    </p>
                </Section>

                <Section title="Optional">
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
                                onChange={(e) => set('name')(e.target.value)}
                            />
                            <InputError message={error.name} className="mt-2" />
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
                                onChange={(e) => set('email')(e.target.value)}
                            />
                            <InputError
                                message={error.email}
                                className="mt-2"
                            />
                        </div>
                    </div>
                    <div>
                        <Label htmlFor="sus_comments" className="mb-2">
                            Comments or suggestions
                        </Label>
                        <textarea
                            id="sus_comments"
                            rows={4}
                            maxLength={2000}
                            value={data.comments}
                            onChange={(e) => set('comments')(e.target.value)}
                            className={cn(BOX, 'py-2')}
                        />
                        <InputError message={error.comments} className="mt-2" />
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
                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={processing}
                    >
                        {processing && <Spinner />}
                        Send my answers
                    </Button>
                </div>
            </form>
        </PublicPage>
    );
}
