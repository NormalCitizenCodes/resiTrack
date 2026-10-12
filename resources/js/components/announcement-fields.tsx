import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

// Staff screens stay in English, like the rest of the staff side.
const TYPES = [
    { value: 'general', label: 'General' },
    { value: 'emergency', label: 'Emergency' },
    { value: 'program', label: 'Program' },
    { value: 'event', label: 'Event' },
    { value: 'health', label: 'Health' },
];

type Fields = {
    title: string;
    content: string;
    category: string;
    expires_at: string;
};

/**
 * The parts of an announcement staff write and can later fix: title, type, text and expiry.
 * Posting adds who it is for in `children`; editing shows that read-only instead.
 * `minDate` is the earliest expiry day (Philippine time), sent by the server since the render may not read the clock.
 */
export function AnnouncementFields({
    data,
    setField,
    errors,
    minDate,
    children,
}: {
    data: Fields;
    setField: (field: keyof Fields, value: string) => void;
    errors: Partial<Record<string, string>>;
    minDate?: string;
    children?: ReactNode;
}) {
    return (
        <>
            <div>
                <Label htmlFor="announcement-title" className="mb-1.5 block">
                    Title <span className="text-red-500">*</span>
                </Label>
                <Input
                    id="announcement-title"
                    value={data.title}
                    onChange={(e) => setField('title', e.target.value)}
                />
                <InputError message={errors.title} className="mt-1" />
            </div>
            <div>
                <Label className="mb-1.5 block">
                    Type <span className="text-red-500">*</span>
                </Label>
                <div
                    className="flex flex-wrap gap-2"
                    role="radiogroup"
                    aria-label="Type"
                >
                    {TYPES.map((type) => (
                        <button
                            key={type.value}
                            type="button"
                            role="radio"
                            aria-checked={data.category === type.value}
                            onClick={() => setField('category', type.value)}
                            className={
                                data.category === type.value
                                    ? type.value === 'emergency'
                                        ? 'rounded-full border border-destructive bg-destructive px-3.5 py-1.5 text-sm font-medium text-white'
                                        : 'rounded-full border border-primary bg-primary px-3.5 py-1.5 text-sm font-medium text-primary-foreground'
                                    : 'rounded-full border bg-card px-3.5 py-1.5 text-sm font-medium hover:bg-accent'
                            }
                        >
                            {type.label}
                        </button>
                    ))}
                </div>
                {data.category === 'emergency' && (
                    <p className="mt-2 rounded-md bg-destructive/10 px-3 py-2 text-xs text-destructive">
                        An emergency shows in red at the top of every
                        resident&apos;s dashboard and announcements until it
                        expires. Set an expiry date below so it clears when the
                        danger has passed, or end it early from the
                        announcements list.
                    </p>
                )}
                <InputError message={errors.category} className="mt-1" />
            </div>
            <div>
                <Label htmlFor="announcement-content" className="mb-1.5 block">
                    Content <span className="text-red-500">*</span>
                </Label>
                <textarea
                    id="announcement-content"
                    value={data.content}
                    onChange={(e) => setField('content', e.target.value)}
                    rows={5}
                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <InputError message={errors.content} className="mt-1" />
            </div>
            {children}
            <div className="max-w-xs">
                <Label htmlFor="announcement-expires" className="mb-1.5 block">
                    Expires (optional)
                </Label>
                <Input
                    id="announcement-expires"
                    type="date"
                    min={minDate}
                    value={data.expires_at}
                    onChange={(e) => setField('expires_at', e.target.value)}
                />
                <InputError message={errors.expires_at} className="mt-1" />
            </div>
        </>
    );
}
