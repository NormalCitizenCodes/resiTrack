import { Head, router } from '@inertiajs/react';
import { Check, Copy, Download, ExternalLink, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { confirmDialog } from '@/components/confirm-dialog';
import { DataPagination } from '@/components/data-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import { dashboard } from '@/routes';
import type { Paginated } from '@/types';

type Group = {
    label: string;
    count: number;
    mean: number | null;
    deviation: number | null;
    lowest: number | null;
    highest: number | null;
    grade: string | null;
    adjective: string | null;
    acceptability: string | null;
};

type Answer = {
    id: number;
    answered_at: string | null;
    role: string;
    about: string;
    answers: number[];
    score: number;
    counted: boolean;
    tasks: string[];
    contact: string | null;
    comments: string | null;
};

const figure = (value: number | null, digits = 2) =>
    value === null ? 'None' : Number(value).toFixed(digits);

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

function Overall({
    everyone,
    average,
    watched,
}: {
    everyone: Group;
    average: number;
    watched: number;
}) {
    const watchers =
        watched > 0
            ? `${watched} more only watched the demo. ${watched === 1 ? 'That answer is kept in a row of its own' : 'Those answers are kept in a row of their own'} and not counted here.`
            : null;

    if (everyone.mean === null) {
        return (
            <p className="text-sm text-muted-foreground">
                No answers yet from people who tried resiTrack. Show people the
                code or the link after your demo. {watchers}
            </p>
        );
    }

    const compared =
        everyone.mean > average
            ? 'Above'
            : everyone.mean < average
              ? 'Below'
              : 'Exactly';

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-end gap-x-4 gap-y-2">
                <p className="text-5xl font-bold tracking-tight">
                    {figure(everyone.mean)}
                </p>
                <div className="flex flex-wrap gap-1.5 pb-1.5">
                    <Badge>Grade {everyone.grade}</Badge>
                    <Badge variant="secondary">{everyone.adjective}</Badge>
                    <Badge variant="outline">{everyone.acceptability}</Badge>
                </div>
            </div>
            <p className="text-sm text-muted-foreground">
                {everyone.count} {everyone.count === 1 ? 'answer' : 'answers'}{' '}
                from people who tried resiTrack themselves. {compared} the
                average of {average} across all systems measured with SUS. A SUS
                score runs from 0 to 100 and is not a percentage.
            </p>
            {watchers && (
                <p className="text-sm text-muted-foreground">{watchers}</p>
            )}
        </div>
    );
}

export default function SusResults({
    groups,
    statements,
    average,
    watched,
    open,
    link,
    qr_svg,
    responses,
}: {
    groups: Group[];
    watched: number;
    statements: { text: string; mean: number | null; positive: boolean }[];
    average: number;
    open: boolean;
    link: string;
    qr_svg: string;
    responses: Paginated<Answer>;
}) {
    const [copied, copy] = useClipboard();

    const remove = (answer: Answer) => {
        void confirmDialog({
            title: `Delete answer #${answer.id}?`,
            description:
                'It is removed for good and no longer counts in the scores. Use this for test answers, or when someone asks for theirs to be deleted.',
            confirmLabel: 'Delete',
            destructive: true,
        }).then(
            (ok) =>
                ok &&
                router.delete(`/sus-results/${answer.id}`, {
                    preserveScroll: true,
                }),
        );
    };

    return (
        <>
            <Head title="SUS Results" />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            SUS Results
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            The System Usability Scale answers people give after
                            a demo, and their scores.
                        </p>
                    </div>
                    {groups[0].count > 0 && (
                        <Button asChild variant="outline">
                            <a href="/sus-results/export">
                                <Download className="size-4" /> Download answers
                                (CSV)
                            </a>
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="space-y-4">
                        <Panel title="Overall score">
                            <Overall
                                everyone={groups[0]}
                                average={average}
                                watched={watched}
                            />
                        </Panel>
                        <Panel title="Mean answer per statement">
                            <ol className="divide-y">
                                {statements.map((statement, index) => (
                                    <li
                                        key={statement.text}
                                        className="flex items-start justify-between gap-4 py-2 text-sm"
                                    >
                                        <span>
                                            {index + 1}. {statement.text}{' '}
                                            <span className="text-muted-foreground">
                                                {statement.positive
                                                    ? '(higher is better)'
                                                    : '(lower is better)'}
                                            </span>
                                        </span>
                                        <span className="shrink-0 font-semibold">
                                            {figure(statement.mean)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </Panel>
                    </div>

                    <Panel title="Show this after the demo">
                        <div className="space-y-3">
                            <div
                                role="img"
                                aria-label="QR code that opens the questionnaire"
                                className="mx-auto w-56 rounded-lg bg-white p-2 [&_svg]:size-full"
                                dangerouslySetInnerHTML={{ __html: qr_svg }}
                            />
                            <p className="text-center font-medium break-all">
                                {link.replace(/^https?:\/\//, '')}
                            </p>
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => void copy(link)}
                                >
                                    {copied === link ? (
                                        <Check className="size-4" />
                                    ) : (
                                        <Copy className="size-4" />
                                    )}
                                    {copied === link ? 'Copied' : 'Copy link'}
                                </Button>
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={link}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink className="size-4" /> Open
                                    </a>
                                </Button>
                            </div>
                            {!open && (
                                <p className="text-center text-sm font-medium text-warning-text">
                                    Closed: it takes no new answers.
                                </p>
                            )}
                        </div>
                    </Panel>
                </div>

                <Panel title="By kind of user">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {[
                                    'Group',
                                    'Answers',
                                    'Mean SUS',
                                    'Std. deviation',
                                    'Lowest',
                                    'Highest',
                                    'Grade',
                                    'Adjective',
                                    'Acceptability',
                                ].map((heading) => (
                                    <TableHead key={heading}>
                                        {heading}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {groups.map((group) => (
                                <TableRow key={group.label}>
                                    <TableCell className="min-w-48 font-medium whitespace-normal">
                                        {group.label}
                                    </TableCell>
                                    <TableCell>{group.count}</TableCell>
                                    <TableCell className="font-semibold">
                                        {figure(group.mean)}
                                    </TableCell>
                                    <TableCell>
                                        {figure(group.deviation)}
                                    </TableCell>
                                    <TableCell>
                                        {figure(group.lowest, 1)}
                                    </TableCell>
                                    <TableCell>
                                        {figure(group.highest, 1)}
                                    </TableCell>
                                    <TableCell>
                                        {group.grade ?? 'None'}
                                    </TableCell>
                                    <TableCell>
                                        {group.adjective ?? 'None'}
                                    </TableCell>
                                    <TableCell>
                                        {group.acceptability ?? 'None'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Grades: Sauro (2018), MeasuringU. The source prints an
                        adjective only on some rows; the rows between repeat it.
                        The scale is meant for people who used the system, so
                        anyone who only watched the demo is in the last row and
                        in no score above it.
                    </p>
                </Panel>

                {responses.data.length > 0 && (
                    <Panel title="Answers">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>No.</TableHead>
                                    <TableHead>Answered</TableHead>
                                    <TableHead>Who</TableHead>
                                    <TableHead>Q1 to Q10</TableHead>
                                    <TableHead>Score</TableHead>
                                    <TableHead>
                                        Tried, name and comments
                                    </TableHead>
                                    <TableHead>
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {responses.data.map((answer) => (
                                    <TableRow
                                        key={answer.id}
                                        className="align-top"
                                    >
                                        <TableCell>{answer.id}</TableCell>
                                        <TableCell>
                                            {answer.answered_at}
                                        </TableCell>
                                        <TableCell className="min-w-44 whitespace-normal">
                                            <p className="font-medium">
                                                {answer.role}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {answer.about}
                                            </p>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {answer.answers.join(' ')}
                                        </TableCell>
                                        <TableCell className="font-semibold">
                                            {figure(answer.score, 1)}
                                            {!answer.counted && (
                                                <Badge
                                                    variant="outline"
                                                    className="mt-1 block w-fit font-normal"
                                                >
                                                    Not counted
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell className="max-w-80 min-w-56 space-y-1 text-xs break-words whitespace-normal">
                                            {answer.tasks.length > 0 && (
                                                <p className="text-muted-foreground">
                                                    {answer.tasks.join('; ')}
                                                </p>
                                            )}
                                            {answer.contact && (
                                                <p>{answer.contact}</p>
                                            )}
                                            {answer.comments && (
                                                <p className="whitespace-pre-line">
                                                    {answer.comments}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Delete answer ${answer.id}`}
                                                onClick={() => remove(answer)}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <DataPagination meta={responses} />
                    </Panel>
                )}
            </div>
        </>
    );
}

SusResults.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'SUS Results', href: '/sus-results' },
    ],
};
