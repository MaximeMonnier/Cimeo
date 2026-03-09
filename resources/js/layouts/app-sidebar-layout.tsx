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
import { type ColorTheme, useTheme } from '@/hooks/use-theme';
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BarChart2,
    BarChart3,
    BookOpen,
    Building2,
    FileSearch,
    Home,
    Moon,
    Palette,
    Scale,
    Settings,
    ShieldCheck,
    Sun,
    Upload,
} from 'lucide-react';
import { ReactNode, useEffect, useRef, useState } from 'react';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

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

// ─── Données de navigation ────────────────────────────────────────────────────

const repriseItems: MenuItem[] = [
    { title: 'Dashboard', url: route('home'), icon: Home },
    { title: 'Entreprises', url: route('show.entreprise'), icon: Building2 },
    { title: 'Analytics', url: route('analytics'), icon: BarChart3 },
    { title: 'Guide', url: route('guide'), icon: BookOpen },
];

const cessionItems: MenuItem[] = [
    { title: 'Scan Cessions', url: route('module-cessions.dashboard'), icon: FileSearch },
    { title: 'Tableau Entreprises', url: route('module-cessions.entreprises'), icon: Building2 },
    { title: 'Comparaison Annuels', url: route('module-cessions.comparaison'), icon: Scale },
    { title: 'Analyse sectorielle', url: route('module-cessions.analyse-sectorielle'), icon: BarChart2 },
    { title: 'Import CSV RCS', url: route('module-cessions.import'), icon: Upload },
    { title: 'Guide Cessions', url: route('module-cessions.guide'), icon: BookOpen },
];

// ─── Helpers ──────────────────────────────────────────────────────────────────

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

// ─── Header Actions ───────────────────────────────────────────────────────────

const COLOR_THEMES: { id: ColorTheme; label: string; light: string; dark: string }[] = [
    { id: 'neutral', label: 'Neutre',  light: '#6b7280', dark: '#9ca3af' },
    { id: 'ocean',   label: 'Océan',   light: '#3b82f6', dark: '#60a5fa' },
    { id: 'forest',  label: 'Forêt',   light: '#22c55e', dark: '#4ade80' },
    { id: 'violet',  label: 'Violet',  light: '#8b5cf6', dark: '#a78bfa' },
    { id: 'sunrise', label: 'Aurore',  light: '#f97316', dark: '#fb923c' },
    { id: 'rose',    label: 'Rose',    light: '#f43f5e', dark: '#fb7185' },
];

function HeaderIconButton({
    onClick,
    title,
    active,
    children,
}: {
    onClick: () => void;
    title: string;
    active?: boolean;
    children: ReactNode;
}) {
    return (
        <button
            onClick={onClick}
            title={title}
            className={cn(
                'flex h-8 w-8 items-center justify-center rounded-md transition-colors',
                active
                    ? 'bg-accent text-accent-foreground'
                    : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
            )}
        >
            {children}
        </button>
    );
}

function PaletteButton() {
    const { colorTheme, mode, setColorTheme } = useTheme();
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        function onClickOutside(e: MouseEvent) {
            if (ref.current && !ref.current.contains(e.target as Node)) {
                setOpen(false);
            }
        }
        document.addEventListener('mousedown', onClickOutside);
        return () => document.removeEventListener('mousedown', onClickOutside);
    }, []);

    return (
        <div ref={ref} className="relative">
            <HeaderIconButton
                onClick={() => setOpen((o) => !o)}
                title="Palette de couleurs"
                active={open}
            >
                <Palette className="h-4 w-4" />
            </HeaderIconButton>

            {open && (
                <div className="absolute right-0 top-10 z-50 w-52 rounded-lg border bg-popover p-3 shadow-lg">
                    <p className="mb-2.5 text-xs font-medium text-muted-foreground">
                        Couleur du thème
                    </p>
                    <div className="grid grid-cols-3 gap-2">
                        {COLOR_THEMES.map((theme) => {
                            const isActive = colorTheme === theme.id;
                            const color = mode === 'dark' ? theme.dark : theme.light;
                            return (
                                <button
                                    key={theme.id}
                                    onClick={() => { setColorTheme(theme.id); setOpen(false); }}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-accent',
                                        isActive && 'bg-accent font-medium',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'h-3.5 w-3.5 flex-shrink-0 rounded-full',
                                            isActive && 'ring-2 ring-offset-1 ring-foreground/30',
                                        )}
                                        style={{ backgroundColor: color }}
                                    />
                                    <span className="text-foreground">{theme.label}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
}

function DarkModeButton() {
    const { mode, toggleMode } = useTheme();
    return (
        <HeaderIconButton
            onClick={toggleMode}
            title={mode === 'dark' ? 'Mode clair' : 'Mode sombre'}
        >
            {mode === 'dark'
                ? <Sun className="h-4 w-4" />
                : <Moon className="h-4 w-4" />
            }
        </HeaderIconButton>
    );
}

function SettingsButton() {
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        function onClickOutside(e: MouseEvent) {
            if (ref.current && !ref.current.contains(e.target as Node)) {
                setOpen(false);
            }
        }
        document.addEventListener('mousedown', onClickOutside);
        return () => document.removeEventListener('mousedown', onClickOutside);
    }, []);

    return (
        <div ref={ref} className="relative">
            <HeaderIconButton
                onClick={() => setOpen((o) => !o)}
                title="Paramètres"
                active={open}
            >
                <Settings className="h-4 w-4" />
            </HeaderIconButton>

            {open && (
                <div className="absolute right-0 top-10 z-50 w-56 rounded-lg border bg-popover shadow-lg">
                    <div className="border-b px-3 py-2.5">
                        <p className="text-sm font-medium">Paramètres</p>
                    </div>
                    <div className="flex items-center justify-center px-3 py-8 text-xs text-muted-foreground">
                        Aucun paramètre disponible pour le moment.
                    </div>
                </div>
            )}
        </div>
    );
}

// ─── User Card ────────────────────────────────────────────────────────────────

// TODO: remplacer par les données dynamiques de l'utilisateur connecté (Laravel Breeze/Fortify)
const MOCK_USER = {
    name: 'Alexandre Martin',
    email: 'a.martin@ma-platform.fr',
    role: 'Associé M&A',
    initials: 'AM',
};

function UserCard() {
    return (
        <div className="w-full rounded-lg border bg-card p-3">
            <div className="flex items-center gap-3">
                {/* Avatar */}
                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                    {MOCK_USER.initials}
                </div>

                {/* Nom + email */}
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-foreground">
                        {MOCK_USER.name}
                    </p>
                    <p className="truncate text-xs text-muted-foreground">
                        {MOCK_USER.email}
                    </p>
                </div>
            </div>

            {/* Badge rôle — pleine largeur en dessous */}
            <div className="mt-2.5 flex items-center gap-1.5 rounded-md border border-primary/20 bg-primary/10 px-2 py-1.5">
                <ShieldCheck className="h-3.5 w-3.5 flex-shrink-0 text-primary" />
                <span className="text-xs font-medium text-primary">
                    {MOCK_USER.role}
                </span>
                <span className="ml-auto h-1.5 w-1.5 rounded-full bg-green-500" title="En ligne" />
            </div>
        </div>
    );
}

// ─── Sidebar ──────────────────────────────────────────────────────────────────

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
                    <ModuleSwitcher active={activeModule} onChange={onModuleChange} />
                </div>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>
                        {activeModule === 'reprise' ? 'Module Reprise' : 'Module Cession'}
                    </SidebarGroupLabel>
                    <SidebarGroupContent>
                        <SidebarMenu>
                            {items.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild={!item.soon}
                                        disabled={item.soon}
                                        isActive={isItemActive(item, currentUrl)}
                                        className={item.soon ? 'cursor-not-allowed opacity-50' : ''}
                                    >
                                        {item.soon ? (
                                            <div className="flex w-full items-center gap-2">
                                                <item.icon />
                                                <span className="flex-1">{item.title}</span>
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
                <div className="px-3 pb-1 pt-2">
                    <UserCard />
                </div>
                <div className="px-4 pb-2 text-xs text-muted-foreground">
                    &copy; {new Date().getFullYear()} M&A Platform
                </div>
            </SidebarFooter>
        </Sidebar>
    );
}

// ─── Layout principal ─────────────────────────────────────────────────────────

export default function AppSidebarLayout({ children }: AppSidebarLayoutProps) {
    const { url } = usePage();

    const [activeModule, setActiveModule] = useState<Module>(() => {
        if (cessionItems.some((item) => isItemActive(item, url))) return 'cession';
        if (repriseItems.some((item) => isItemActive(item, url))) return 'reprise';
        try {
            return (localStorage.getItem('active_module') as Module) || 'reprise';
        } catch {
            return 'reprise';
        }
    });

    const handleModuleChange = (module: Module) => {
        setActiveModule(module);
        try {
            localStorage.setItem('active_module', module);
        } catch {
            // localStorage indisponible
        }
    };

    const currentPageTitle =
        [...repriseItems, ...cessionItems].find((item) => isItemActive(item, url))?.title
        ?? 'M&A Platform';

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
                        <h1 className="text-lg font-semibold">{currentPageTitle}</h1>

                        <div className="ml-auto flex items-center gap-1">
                            <PaletteButton />
                            <DarkModeButton />
                            <div className="mx-1 h-5 w-px bg-border" />
                            <SettingsButton />
                        </div>
                    </header>
                    <div className="p-6">{children}</div>
                </main>
            </div>
        </SidebarProvider>
    );
}
