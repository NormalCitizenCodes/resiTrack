import { Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { PublicPage } from '@/components/public-page';
import { Button } from '@/components/ui/button';

export default function SusThanks({ open }: { open: boolean }) {
    return (
        <PublicPage
            title="Thank you!"
            intro="Your answers have been recorded. Your feedback will help us make barangay services easier to reach in Cagayan de Oro City."
        >
            <div className="flex flex-col items-start gap-5 rounded-lg border bg-card p-5">
                <p className="flex items-center gap-3 font-medium">
                    <CircleCheck
                        className="size-6 shrink-0 text-success-text"
                        aria-hidden="true"
                    />
                    You may close this page.
                </p>
                {open && (
                    <div className="space-y-3">
                        <p className="text-sm text-muted-foreground">
                            Sharing this phone or computer? The next person can
                            start with an empty questionnaire.
                        </p>
                        <Button asChild variant="outline">
                            <Link href="/sus">Answer for another person</Link>
                        </Button>
                    </div>
                )}
            </div>
        </PublicPage>
    );
}
