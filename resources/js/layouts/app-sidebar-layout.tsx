import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarProvider,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { ThemeSelector } from '@/components/common/ThemeSelector';
import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BarChart2,
    BarChart3,
    BookOpen,
    Building2,
    FileSearch,
    Home,
    Scale,
    Upload,
} from 'lucide-react';
import { ReactNode, useState } from 'react';
import { route } from 'ziggy-js';

interface AppSidebarLayoutProps {
    children: ReactNode;
}

type Module = 'reprise' | 'cession';

interface MenuItem {
    title: string;
    url: string;
    icon: LucideIcon;
    soon?: boolean;
}

const repriseItems: MenuItem[] = [
    { title: 'Dashboard', url: route('home'), icon: Home },
    { title: 'Entreprises', url: route('show.entreprise'), icon: Building2 },
    { title: 'Analytics', url: route('analytics'), icon: BarChart3 },
    { title: 'Guide', url: route('guide'), icon: BookOpen },
];

const cessionItems: MenuItem[] = [
    {
        title: 'Scan Cessions',
        url: route('module-cessions.dashboard'),
        icon: FileSearch,
    },
    {
        title: 'Tableau Entreprises',
        url: route('module-cessions.entreprises'),
        icon: Building2,
    },
    {
        title: 'Comparaison Annuels',
        url: route('module-cessions.comparaison'),
        icon: Scale,
    },
    {
        title: 'Analyse sectorielle',
        url: route('module-cessions.analyse-sectorielle'),
        icon: BarChart2,
    },
    {
        title: 'Import CSV RCS',
        url: route('module-cessions.import'),
        icon: Upload,
    },
    {
        title: 'Guide Cessions',
        url: route('module-cessions.guide'),
        icon: BookOpen,
    },
];

function getUrlPath(url: string): string {
    try {
        return new URL(url).pathname;
    } catch {
        return url;
    }
}

function isItemActive(item: MenuItem, currentUrl: string): boolean {
    if (item.soon || item.url === '#') return false;
    const itemPath = getUrlPath(item.url);
    const currentPath = currentUrl.split('?')[0];
    if (itemPath === '/') return currentPath === '/';
    return currentPath === itemPath || currentPath.startsWith(itemPath + '/');
}

function ModuleSwitcher({
    active,
    onChange,
}: {
    active: Module;
    onChange: (m: Module) => void;
}) {
    return (
        <div className="flex gap-1 rounded-md border p-1">
            <button
                onClick={() => onChange('reprise')}
                className={`flex-1 rounded px-2 py-1.5 text-xs font-semibold transition-colors ${
                    active === 'reprise'
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                Reprise
            </button>
            <button
                onClick={() => onChange('cession')}
                className={`flex-1 rounded px-2 py-1.5 text-xs font-semibold transition-colors ${
                    active === 'cession'
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                Cession
            </button>
        </div>
    );
}

function AppSidebar({
    activeModule,
    currentUrl,
    onModuleChange,
}: {
    activeModule: Module;
    currentUrl: string;
    onModuleChange: (m: Module) => void;
}) {
    const items = activeModule === 'reprise' ? repriseItems : cessionItems;

    return (
        <Sidebar>
            <SidebarHeader>
                <div className="px-4 pt-2 pb-1">
                    <h2 className="text-lg font-semibold">M&A Platform</h2>
                </div>
                <div className="px-3 pb-2">
                    <ModuleSwitcher
                        active={activeModule}
                        onChange={onModuleChange}
                    />
                </div>
            </SidebarHeader>
            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>
                        {activeModule === 'reprise'
                            ? 'Module Reprise'
                            : 'Module Cession'}
                    </SidebarGroupLabel>
                    <SidebarGroupContent>
                        <SidebarMenu>
                            {items.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild={!item.soon}
                                        disabled={item.soon}
                                        isActive={isItemActive(
                                            item,
                                            currentUrl,
                                        )}
                                        className={
                                            item.soon
                                                ? 'cursor-not-allowed opacity-50'
                                                : ''
                                        }
                                    >
                                        {item.soon ? (
                                            <div className="flex w-full items-center gap-2">
                                                <item.icon />
                                                <span className="flex-1">
                                                    {item.title}
                                                </span>
                                                <span className="rounded bg-muted px-1 py-0.5 text-[10px] font-medium text-muted-foreground">
                                                    soon
                                                </span>
                                            </div>
                                        ) : (
                                            <Link href={item.url}>
                                                <item.icon />
                                                <span>{item.title}</span>
                                            </Link>
                                        )}
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroupContent>
                </SidebarGroup>
            </SidebarContent>
            <SidebarFooter>
                <div className="px-3 py-2">
                    <ThemeSelector />
                </div>
                <div className="px-4 py-1 pb-2 text-xs text-muted-foreground">
                    &copy; {new Date().getFullYear()} M&A Platform
                </div>
            </SidebarFooter>
        </Sidebar>
    );
}

export default function AppSidebarLayout({ children }: AppSidebarLayoutProps) {
    const { url } = usePage();

    const [activeModule, setActiveModule] = useState<Module>(() => {
        // Auto-détecter le module depuis l'URL courante (priorité sur le localStorage)
        if (cessionItems.some((item) => isItemActive(item, url))) {
            return 'cession';
        }
        if (repriseItems.some((item) => isItemActive(item, url))) {
            return 'reprise';
        }
        try {
            return (
                (localStorage.getItem('active_module') as Module) || 'reprise'
            );
        } catch {
            return 'reprise';
        }
    });

    const handleModuleChange = (module: Module) => {
        setActiveModule(module);
        try {
            localStorage.setItem('active_module', module);
        } catch {
            // localStorage peut être indisponible
        }
    };

    const currentPageTitle =
        [...repriseItems, ...cessionItems].find((item) =>
            isItemActive(item, url),
        )?.title ?? 'M&A Platform';

    return (
        <SidebarProvider>
            <div className="flex min-h-screen w-full">
                <AppSidebar
                    activeModule={activeModule}
                    currentUrl={url}
                    onModuleChange={handleModuleChange}
                />
                <main className="flex-1">
                    <header className="sticky top-0 z-10 flex h-14 items-center gap-4 border-b bg-background px-4">
                        <SidebarTrigger />
                        <h1 className="text-lg font-semibold">
                            {currentPageTitle}
                        </h1>
                    </header>
                    <div className="p-6">{children}</div>
                </main>
            </div>
        </SidebarProvider>
    );
}
