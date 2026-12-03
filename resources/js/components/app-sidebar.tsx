import { Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Building2,
    LifeBuoy,
    ClipboardCheck,
    ClipboardList,
    CopyCheck,
    FileHeart,
    FileText,
    HandHeart,
    History,
    Home,
    IdCard,
    LayoutGrid,
    MapPinned,
    Megaphone,
    MessageSquareWarning,
    PhoneCall,
    ShieldCheck,
    Tags,
    UserCircle,
    UserCog,
    UserPlus,
    Users,
} from 'lucide-react';
import { useEffect } from 'react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavQuickAction } from '@/components/nav-quick-action';
import type { QuickAction } from '@/components/nav-quick-action';
import { NavUser } from '@/components/nav-user';
import { ResidentSidebarCard } from '@/components/resident-sidebar-card';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';
import type { NavGroup, NavItem, Role } from '@/types';

type NavCounts = {
    duplicates?: number;
    registrations?: number;
    sectorTags?: number;
    pendingApplications?: number;
    documentRequests?: number;
    concerns?: number;
};

// One primary task per role. The super admin is read-only and residents have
// nothing to "create", so neither gets one. Staff labels stay in English, as
// the rest of the staff navigation does.
function quickActionForRole(role: Role | undefined): QuickAction | null {
    switch (role) {
        case 'barangay_admin':
        case 'bhw':
            return {
                label: 'Register resident',
                href: '/residents/create',
                icon: UserPlus,
            };
        case 'partner_agency':
            return {
                label: 'New program',
                href: '/programs/create',
                icon: HandHeart,
            };
        default:
            return null;
    }
}

function navGroupsForRole(
    role: Role | undefined,
    t: (key: string) => string,
    counts: NavCounts = {},
): NavGroup[] {
    const dashboardItem: NavItem = {
        title: t('nav.dashboard'),
        href: dashboard(),
        icon: LayoutGrid,
    };
    const programsItem: NavItem = {
        title: t('nav.programs'),
        href: '/programs',
        icon: HandHeart,
    };
    const announcementsItem: NavItem = {
        title: t('nav.announcements'),
        href: '/announcements',
        icon: Megaphone,
    };

    switch (role) {
        case 'super_admin':
        case 'barangay_admin':
        case 'bhw': {
            // Staff labels stay in English regardless of language - this branch never reads t().
            const isBhw = role === 'bhw';

            const records: NavItem[] = [
                { title: t('nav.residents'), href: '/residents', icon: Users },
                ...(role !== 'super_admin'
                    ? [
                          {
                              title: t('nav.pendingResidentAccounts'),
                              href: '/resident-registrations',
                              icon: ClipboardCheck,
                              badge: counts.registrations,
                          },
                      ]
                    : []),
                { title: t('nav.households'), href: '/households', icon: Home },
                {
                    title: 'Sector Lists',
                    href: '/sector-lists',
                    icon: Tags,
                    badge: counts.sectorTags,
                },
                {
                    title: t('nav.duplicateAlerts'),
                    href: '/duplicate-alerts',
                    icon: CopyCheck,
                    badge: counts.duplicates,
                },
                { title: t('nav.reports'), href: '/reports', icon: BarChart3 },
            ];

            // The super admin is read-only city-wide and has no service desk.
            const services: NavItem[] =
                role === 'super_admin'
                    ? [
                          {
                              title: 'Hotlines',
                              href: '/hotlines',
                              icon: PhoneCall,
                          },
                      ]
                    : [
                          {
                              title: 'Certificate Requests',
                              href: '/document-requests',
                              icon: FileText,
                              badge: counts.documentRequests,
                          },
                          {
                              title: 'Resident Concerns',
                              href: '/resident-concerns',
                              icon: MessageSquareWarning,
                              badge: counts.concerns,
                          },
                          {
                              title: 'Hotlines',
                              href: '/hotlines',
                              icon: PhoneCall,
                          },
                      ];

            const outreach: NavItem[] = [
                {
                    title: t('nav.programs'),
                    href: '/programs',
                    icon: HandHeart,
                },
                ...(!isBhw
                    ? [
                          {
                              title: t('nav.announcements'),
                              href: '/announcements',
                              icon: Megaphone,
                          },
                      ]
                    : []),
                ...(!isBhw
                    ? [
                          {
                              title: t('nav.partnerAgencies'),
                              href: '/partner-agencies',
                              icon: Building2,
                          },
                      ]
                    : []),
            ];

            // Staff account management is the one thing that actually
            // distinguishes barangay_admin from bhw - see StaffController.
            const admin: NavItem[] = isBhw
                ? [
                      {
                          title: t('nav.accountRecovery'),
                          href: '/account-recovery',
                          icon: ShieldCheck,
                      },
                  ]
                : [
                      // Which barangays are onboarded is a city-wide decision, so only the super admin gets it.
                      ...(role === 'super_admin'
                          ? [
                                {
                                    title: 'Barangays',
                                    href: '/barangays',
                                    icon: MapPinned,
                                },
                                {
                                    title: 'SUS Results',
                                    href: '/sus-results',
                                    icon: ClipboardList,
                                },
                            ]
                          : []),
                      { title: t('nav.staff'), href: '/staff', icon: UserCog },
                      // A barangay admin reviews their BHWs' recovery requests here; a super admin
                      // reviews barangay admins' (see PasswordRecoveryController::reviewersFor).
                      {
                          title: t('nav.accountRecovery'),
                          href: '/account-recovery',
                          icon: ShieldCheck,
                      },
                      {
                          title: 'Activity Log',
                          href: '/activity-log',
                          icon: History,
                      },
                      {
                          title: t('nav.accountDeletionRequests'),
                          href: '/account-deletion-requests',
                          icon: ShieldCheck,
                      },
                      {
                          title: t('nav.accountReactivationRequests'),
                          href: '/account-reactivation-requests',
                          icon: ShieldCheck,
                      },
                  ];

            return [
                {
                    items: [
                        {
                            title: 'Dashboard',
                            href: dashboard(),
                            icon: LayoutGrid,
                        },
                    ],
                },
                { label: 'Records', items: records },
                { label: 'Outreach', items: outreach },
                { label: 'Services', items: services },
                { label: isBhw ? 'Support' : 'Admin', items: admin },
            ];
        }
        case 'partner_agency':
            return [
                {
                    label: 'Platform',
                    items: [
                        {
                            title: 'Dashboard',
                            href: dashboard(),
                            icon: LayoutGrid,
                        },
                        {
                            title: 'Programs',
                            href: '/programs',
                            icon: HandHeart,
                        },
                        {
                            title: 'Applications to Review',
                            href: '/applications/review',
                            icon: ClipboardCheck,
                            badge: counts.pendingApplications,
                        },
                        {
                            title: 'Beneficiaries',
                            href: '/beneficiaries',
                            icon: Users,
                        },
                        // Agencies already had read access to /announcements (broadcast
                        // posts only, see AnnouncementController::index) but no link to it.
                        {
                            title: t('nav.announcements'),
                            href: '/announcements',
                            icon: Megaphone,
                        },
                        {
                            title: 'Agency Profile',
                            href: '/agency-profile',
                            icon: Building2,
                        },
                        {
                            title: 'Hotlines',
                            href: '/hotlines',
                            icon: PhoneCall,
                        },
                    ],
                },
            ];
        default:
            // Residents: browse programs, announcements, and track their applications,
            // plus the barangay services they would otherwise walk to the hall for.
            return [
                {
                    label: 'Platform',
                    items: [
                        dashboardItem,
                        programsItem,
                        {
                            title: t('nav.myApplications'),
                            href: '/my-applications',
                            icon: FileHeart,
                        },
                        announcementsItem,
                        {
                            title: t('nav.myProfile'),
                            href: '/my-profile',
                            icon: UserCircle,
                        },
                    ],
                },
                {
                    label: t('nav.services'),
                    items: [
                        { title: t('nav.myId'), href: '/my-id', icon: IdCard },
                        {
                            title: t('nav.myHousehold'),
                            href: '/my-household',
                            icon: Home,
                        },
                        {
                            title: t('nav.documents'),
                            href: '/documents',
                            icon: FileText,
                        },
                        {
                            title: t('nav.concerns'),
                            href: '/concerns',
                            icon: MessageSquareWarning,
                        },
                        {
                            title: t('nav.hotlines'),
                            href: '/hotlines',
                            icon: PhoneCall,
                        },
                    ],
                },
            ];
    }
}

export function AppSidebar() {
    const { auth, navCounts } = usePage().props;
    const currentPath = usePage().url.split('?')[0];
    const role = auth?.user?.role as Role | undefined;
    const { t } = useTranslation();
    const navGroups = navGroupsForRole(role, t, navCounts);
    const quickAction = quickActionForRole(role);
    const { setOpenMobile } = useSidebar();

    // On phones and tablets the sidebar is a drawer: close it once a link has
    // been followed. (Desktop keeps whatever state the user chose.)
    useEffect(
        () => router.on('navigate', () => setOpenMobile(false)),
        [setOpenMobile],
    );

    return (
        <Sidebar collapsible="icon" variant="floating">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {quickAction && <NavQuickAction action={quickAction} />}
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={navGroups} />
            </SidebarContent>

            <SidebarFooter>
                {role === 'resident' && <ResidentSidebarCard />}
                <SidebarMenu>
                    <SidebarMenuItem>
                        {/* No prefetch on Help: the account menu's Log out item opens over this link, so the pointer is left resting on it right after logging out. */}
                        <SidebarMenuButton
                            asChild
                            isActive={currentPath === '/help'}
                            tooltip={{
                                children:
                                    role === 'resident'
                                        ? t('nav.help')
                                        : 'Help',
                            }}
                        >
                            <Link href="/help">
                                <LifeBuoy />
                                <span>
                                    {role === 'resident'
                                        ? t('nav.help')
                                        : 'Help'}
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
