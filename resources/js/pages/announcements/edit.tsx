import { Head, Link, useForm } from '@inertiajs/react';
import { Users } from 'lucide-react';
import type { FormEventHandler } from 'react';
import { AnnouncementFields } from '@/components/announcement-fields';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { dashboard } from '@/routes';

type Editable = {
    id: number;
    title: string;
    content: string;
    category: string;
    expires_at: string | null;
    sectors: string[];
};

export default function AnnouncementEdit({
    announcement,
    today,
}: {
    announcement: Editable;
    today: string;
}) {
    const { data, setData, put, processing, errors } = useForm({
        title: announcement.title,
        content: announcement.content,
        category: announcement.category,
        expires_at: announcement.expires_at ?? '',
        notify_again: false,
    });

    // A post that already expired keeps its old day, so the picker must not mark it invalid.
    const minDate =
        announcement.expires_at && announcement.expires_at < today
            ? announcement.expires_at
            : today;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/announcements/${announcement.id}`);
    };

    return (
        <>
            <Head title="Edit Announcement" />
            <form
                onSubmit={submit}
                className="mx-auto w-full max-w-2xl flex-1 space-y-4 p-4"
            >
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Edit Announcement
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Residents will see an &ldquo;Edited&rdquo; label. The
                        change is recorded in the Activity Log.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <AnnouncementFields
                            data={data}
                            setField={(field, value) => setData(field, value)}
                            errors={errors}
                            minDate={minDate}
                        >
                            {/* Who it went to stays as posted: the people already notified keep it either way. */}
                            <div className="flex items-start gap-3 rounded-md bg-muted/60 p-3 text-sm">
                                <Users
                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <p>
                                    <span className="font-medium">
                                        Sent to:{' '}
                                        {announcement.sectors.length > 0
                                            ? announcement.sectors.join(', ')
                                            : 'All residents'}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        This cannot be changed. If the audience
                                        was wrong, delete this post and post it
                                        again.
                                    </span>
                                </p>
                            </div>
                        </AnnouncementFields>

                        <label className="flex items-start gap-3 rounded-md border p-3 text-sm">
                            <Checkbox
                                checked={data.notify_again}
                                onCheckedChange={(v) =>
                                    setData('notify_again', v === true)
                                }
                                className="mt-0.5"
                            />
                            <span>
                                <span className="font-medium">
                                    Notify residents again
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    Only for changes that matter, like a new
                                    date or a new evacuation center. Leave it
                                    off for small fixes like a typo.
                                </span>
                            </span>
                        </label>
                    </CardContent>
                </Card>

                <div className="flex justify-end gap-2">
                    <Button asChild variant="outline" type="button">
                        <Link href="/announcements">Cancel</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save changes
                    </Button>
                </div>
            </form>
        </>
    );
}

AnnouncementEdit.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Announcements', href: '/announcements' },
        { title: 'Edit', href: '/announcements' },
    ],
};
