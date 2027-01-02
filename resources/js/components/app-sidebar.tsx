import { Link, usePage } from '@inertiajs/react';
import {
    Archive,
    ArrowLeftRight,
    BadgeInfo,
    Banknote,
    Beaker,
    BookOpen,
    Building2,
    ClipboardCheck,
    ClipboardList,
    FileCheck2,
    Flag,
    Import,
    LayoutDashboard,
    Map,
    MapPin,
    Newspaper,
    PackageOpen,
    Presentation,
    ShieldAlert,
    Settings2,
    ShieldCheck,
    Sparkles,
    Sprout,
    Sun,
    SwatchBook,
    Tractor,
    UserRoundSearch,
    Users,
    Warehouse,
    Wrench,
    X,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import type { NavigationGroup } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useDroits } from '@/hooks/use-droits';

type Entree = NavigationGroup['items'][number] & {
    droit?: string;
    admin?: boolean;
};
type EntreeGroupe = { label: string; items: Entree[] };

export function AppSidebar() {
    const { auth, fkn } = usePage().props;
    const { setOpenMobile } = useSidebar();
    const user = auth.user as { is_admin?: boolean } | null;
    const peut = useDroits();
    const counters = fkn as
        | {
              actionsPending?: number;
              registryTasks?: number;
              articleCount?: number;
              requisitionCount?: number;
              inventoryPending?: number;
              salesPending?: number;
              workOrdersPending?: number;
              infrastructuresBad?: number;
              incidentsOpen?: number;
              patrolsOpen?: number;
              dailyLogCount?: number;
              controlPostsActive?: number;
              planImportsPending?: number;
          }
        | undefined;
    const pendingActions = counters?.actionsPending ?? 0;
    const registryTasks = counters?.registryTasks ?? 0;
    const articleCount = counters?.articleCount ?? 0;
    const requisitionCount = counters?.requisitionCount ?? 0;
    const inventoryPending = counters?.inventoryPending ?? 0;
    const salesPending = counters?.salesPending ?? 0;
    const workOrdersPending = counters?.workOrdersPending ?? 0;
    const infrastructuresBad = counters?.infrastructuresBad ?? 0;
    const incidentsOpen = counters?.incidentsOpen ?? 0;
    const patrolsOpen = counters?.patrolsOpen ?? 0;
    const dailyLogCount = counters?.dailyLogCount ?? 0;
    const controlPostsActive = counters?.controlPostsActive ?? 0;
    const planImportsPending = counters?.planImportsPending ?? 0;
    // Une entrée sans `droit` ni `admin` est ouverte à tous ; un groupe vidé disparaît.
    const filtrer = (liste: EntreeGroupe[]): NavigationGroup[] =>
        liste
            .map((groupe) => ({
                label: groupe.label,
                items: groupe.items
                    .filter(
                        (item) =>
                            (!item.droit || peut(item.droit)) &&
                            (!item.admin || user?.is_admin),
                    )
                    .map(({ title, href, icon, badge }) => ({
                        title,
                        href,
                        icon,
                        badge,
                    })),
            }))
            .filter((groupe) => groupe.items.length > 0);
    const groups = filtrer([
        {
            label: 'Pilotage',
            items: [
                {
                    title: 'Tableau de bord',
                    href: '/dashboard',
                    icon: LayoutDashboard,
                },
                {
                    title: 'Ma journée',
                    href: '/journee',
                    icon: Sun,
                    badge: pendingActions,
                },
                {
                    title: 'Journal de la ferme',
                    href: '/journal-ferme',
                    icon: Newspaper,
                },
                {
                    title: 'Registre des tâches',
                    href: '/registre-ferme',
                    icon: ClipboardCheck,
                    badge: registryTasks,
                },
                {
                    title: 'Version et points ouverts',
                    href: '/version',
                    icon: BadgeInfo,
                },
            ],
        },
        {
            label: 'BT Agri',
            items: [
                { title: 'Parcellaire', href: '/terrain', icon: Sprout },
                ...(peut('cultures')
                    ? [
                          {
                              title: 'Plantations',
                              href: '/plantations',
                              icon: Sparkles,
                          },
                          {
                              title: 'Référentiel cultures',
                              href: '/cultures',
                              icon: SwatchBook,
                          },
                          {
                              title: 'Matières actives',
                              href: '/matieres-actives',
                              icon: Beaker,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'BT Animal',
            items: [
                {
                    title: 'Référentiel des plans animaux',
                    href: '/referentiel-animaux',
                    icon: SwatchBook,
                },
                {
                    title: 'Registre animal',
                    href: '/animaux',
                    icon: UserRoundSearch,
                },
                {
                    title: 'Loges',
                    href: '/loges',
                    icon: Warehouse,
                    droit: 'animaux',
                },
            ],
        },
        {
            label: 'Magasin & Logistique',
            items: [
                {
                    title: 'Magasin',
                    href: '/magasin',
                    droit: 'magasin',
                    icon: Archive,
                    badge: articleCount,
                },
                {
                    title: 'Réquisitions',
                    href: '/requisitions',
                    droit: 'requisitions.demander',
                    icon: PackageOpen,
                    badge: requisitionCount,
                },
                {
                    title: 'Inventaires',
                    href: '/inventaires',
                    droit: 'magasin',
                    icon: ClipboardList,
                    badge: inventoryPending,
                },
                {
                    title: 'Emplacements',
                    href: '/emplacements',
                    droit: 'magasin',
                    icon: MapPin,
                },
            ],
        },
        {
            label: 'Ventes & Livraisons',
            items: [
                {
                    title: 'Ventes / Bons de livraison',
                    href: '/ventes',
                    droit: 'ventes',
                    icon: Banknote,
                    badge: salesPending,
                },
                {
                    title: 'Clients & canaux',
                    href: '/clients',
                    droit: 'ventes',
                    icon: Users,
                },
                {
                    title: 'Taux de change',
                    href: '/taux-change',
                    droit: 'taux_change',
                    icon: ArrowLeftRight,
                },
            ],
        },
        {
            label: 'Équipements & Travaux',
            items: [
                {
                    title: "Parc d'équipements",
                    href: '/maintenance?resource=equipment',
                    icon: Tractor,
                },
            ],
        },
        {
            label: 'Maintenance',
            items: [
                {
                    title: 'Ordres de travail',
                    href: '/ordres-travail',
                    icon: Wrench,
                    badge: workOrdersPending,
                },
                {
                    title: 'Infrastructures',
                    href: '/maintenance?resource=infrastructures',
                    icon: Building2,
                    badge: infrastructuresBad,
                },
            ],
        },
        {
            label: 'Sécurité & QHSE',
            items: [
                {
                    title: 'Incidents HSE',
                    href: '/admin/processes?tab=incidents',
                    admin: true,
                    icon: ShieldAlert,
                    badge: incidentsOpen,
                },
                {
                    title: 'Patrouilles',
                    href: '/patrouilles',
                    droit: 'securite',
                    icon: ShieldCheck,
                    badge: patrolsOpen,
                },
                {
                    title: 'Main courante',
                    href: '/main-courante',
                    droit: 'securite',
                    icon: BookOpen,
                    badge: dailyLogCount,
                },
                {
                    title: 'Postes de contrôle',
                    href: '/postes-controle',
                    droit: 'securite',
                    icon: Flag,
                    badge: controlPostsActive,
                },
            ],
        },
        {
            label: 'Plans & Gouvernance',
            items: [
                {
                    title: 'Imports de plan',
                    href: '/imports-plans',
                    droit: 'plans',
                    icon: Import,
                    badge: planImportsPending,
                },
                {
                    title: 'Plans (versions)',
                    href: '/plans',
                    droit: 'plans',
                    icon: Map,
                },
                {
                    title: 'Plan en vigueur — réalisé vs plan',
                    href: '/plans-en-vigueur',
                    droit: 'plans',
                    icon: Presentation,
                },
                {
                    title: 'Politiques & procédures',
                    href: '/documents-reference',
                    icon: FileCheck2,
                },
            ],
        },
        {
            label: 'Organisation',
            items: [
                {
                    title: 'Sites, départements, seuils',
                    href: '/admin/organisation',
                    icon: Settings2,
                    admin: true,
                },
                {
                    title: 'Membres',
                    href: '/admin/members',
                    admin: true,
                    icon: Users,
                },
            ],
        },
    ]);

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            className="fkn-filament-sidebar top-16 h-[calc(100svh-4rem)] border-r border-zinc-200 bg-white p-0"
        >
            <SidebarHeader className="border-b border-zinc-200 p-3 md:hidden">
                <SidebarMenu>
                    <SidebarMenuItem className="flex items-center gap-1">
                        <SidebarMenuButton size="lg" asChild className="px-2">
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                        <button
                            type="button"
                            aria-label="Fermer la navigation"
                            onClick={() => setOpenMobile(false)}
                            className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-zinc-950 focus-visible:ring-2 focus-visible:ring-[#1A5632]/30 focus-visible:outline-none"
                        >
                            <X className="size-5" />
                        </button>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="[scrollbar-width:thin] [scrollbar-color:#d4d4d8_transparent] bg-white py-3">
                <NavMain groups={groups} />
            </SidebarContent>
        </Sidebar>
    );
}
