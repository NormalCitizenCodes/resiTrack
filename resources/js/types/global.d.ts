import type { Auth } from '@/types/auth';
import type { AppNotification } from '@/types/resitrack';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            flash: {
                success: string | null;
                error: string | null;
                residentRegistration?: {
                    residentId: string;
                    name: string;
                    householdId: string | number | null;
                    accountCreated: boolean;
                    accountLinked?: boolean;
                    emailLoginAvailable: boolean;
                } | null;
            };
            unreadNotifications: number;
            /** Only present after the bell asked for it (an optional prop). */
            recentNotifications?: Pick<
                AppNotification,
                | 'id'
                | 'title'
                | 'message'
                | 'type'
                | 'action_url'
                | 'is_read'
                | 'created_at'
            >[];
            navCounts?: {
                duplicates?: number;
                registrations?: number;
                pendingApplications?: number;
                documentRequests?: number;
                concerns?: number;
            };
            sidebarCard?:
                | {
                      type: 'schedule';
                      title: string;
                      program: string | null;
                      program_id: number;
                      starts_at: string;
                      location: string;
                  }
                | { type: 'profile'; percent: number; field: string | null }
                | null;
            sidebarOpen: boolean;
            language: 'en' | 'fil' | 'ceb';
            [key: string]: unknown;
        };
    }
}
