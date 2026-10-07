import CimeoLogo from '@/components/common/CimeoLogo';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { type ColorTheme, useTheme } from '@/hooks/use-theme';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BarChart2,
    BarChart3,
    Bell,
    BookOpen,
    Briefcase,
    Building2,
    Database,
    FileSearch,
    Heart,
    Home,
    Landmark,
    LogOut,
    Map,
    MessageSquare,
    Moon,
    Newspaper,
    Palette,
    PanelLeft,
    Scale,
    Search,
    Settings,
    Shield,
    Sun,
    Tag,
    Target,
    TrendingUp,
    Upload,
    Users,
} from 'lucide-react';
import { ReactNode, useEffect, useRef, useState } from 'react';
import { route } from 'ziggy-js';

// Constants

const SIDEBAR_MIN_WIDTH = 160;
const SIDEBAR_MAX_WIDTH = 400;
const SIDEBAR_DEFAULT_WIDTH = 240;

// Types

interface AppSidebarLayoutProps {
    children: ReactNode;
    title?: string;
}

type Module =
    | 'entreprises-actives'
    | 'opportunites'
    | 'analyse'
    | 'vendeur'
    | 'acheteur';

interface MenuItem {
    title: string;
    url: string;
    icon: LucideIcon;
    soon?: boolean;
    exact?: boolean;
    separator?: boolean;
}

interface ModuleConfig {
    id: Module;
    label: string;
    icon: LucideIcon;
    groupLabel: string;
    items: MenuItem[];
}

// Données de navigation

// Module « Entreprises actives » — le marché tel que publié par l'INSEE.
//
// ⚠️ Pas d'`exact: true` ici, contrairement aux pages d'accueil des autres modules : l'entrée a
// désormais un enfant (la fiche `/entreprises-actives/{siren}`). Avec `exact`, `isItemActive()`
// renvoyait false sur la fiche — l'entrée perdait sa surbrillance ET la détection de module ne
// trouvait plus rien, la sidebar retombant sur le module mémorisé en localStorage. Même
// convention que « Vendeurs potentiels », qui a lui aussi une fiche par SIREN.
const entreprisesActivesItems: MenuItem[] = [
    {
        title: 'Toutes les entreprises',
        url: route('entreprises-actives.index'),
        icon: Landmark,
    },
];

const opportunitesItems: MenuItem[] = [
    {
        title: "Vue d'ensemble",
        url: route('dashboard'),
        icon: Home,
        exact: true,
    },
    { title: 'Reprise', url: route('show.entreprise'), icon: Target },
    { title: 'Analytics', url: route('analytics'), icon: BarChart3 },
    { title: 'Mes Données', url: route('mes-donnees'), icon: Database },
    { title: 'Guide', url: route('guide'), icon: BookOpen },
];

const analyseItems: MenuItem[] = [
    {
        title: "Vue d'ensemble",
        url: route('module-cessions.dashboard'),
        icon: FileSearch,
        exact: true,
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

const vendeurItems: MenuItem[] = [
    {
        title: "Vue d'ensemble",
        url: route('module-vendeur.dashboard'),
        icon: TrendingUp,
        exact: true,
    },
    {
        title: 'Vendeurs potentiels',
        url: route('module-vendeur.vendeurs'),
        icon: Users,
    },
    {
        title: 'Acheteurs actifs',
        url: route('module-vendeur.acquereurs'),
        icon: Briefcase,
    },
    { title: 'Analyse', url: route('module-vendeur.analyse'), icon: BarChart2 },
    {
        title: 'Annonces officielles',
        url: route('module-vendeur.annonces'),
        icon: Building2,
        separator: true,
    },
    {
        title: 'Veille Presse',
        url: route('module-vendeur.presse-ma'),
        icon: Newspaper,
    },
    {
        title: 'Guide Vendeur',
        url: route('module-vendeur.guide'),
        icon: BookOpen,
    },
];

const acheteurItems: MenuItem[] = [
    { title: 'Mes Recherches', url: '#', icon: Search, soon: true },
    { title: 'Favoris', url: '#', icon: Heart, soon: true },
    { title: 'Alertes', url: '#', icon: Bell, soon: true },
];

const MODULES: ModuleConfig[] = [
    {
        id: 'entreprises-actives',
        label: 'Entreprises',
        icon: Landmark,
        groupLabel: 'Entreprises actives',
        items: entreprisesActivesItems,
    },
    {
        id: 'vendeur',
        label: 'Vendeur',
        icon: Tag,
        groupLabel: 'Module Vendeur',
        items: vendeurItems,
    },
    {
        id: 'opportunites',
        label: 'Reprise',
        icon: TrendingUp,
        groupLabel: 'Module Reprise',
        items: opportunitesItems,
    },
    {
        id: 'analyse',
        label: 'Cessions',
        icon: BarChart3,
        groupLabel: 'Module Cessions',
        items: analyseItems,
    },
    {
        id: 'acheteur',
        label: 'Acheteur',
        icon: Briefcase,
        groupLabel: 'Module Acheteur',
        items: acheteurItems,
    },
];

// Helpers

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
    if (itemPath === '/' || item.exact) return currentPath === itemPath;
    return currentPath === itemPath || currentPath.startsWith(itemPath + '/');
}

// Header Actions

const COLOR_THEMES: {
    id: ColorTheme;
    label: string;
    light: string;
    dark: string;
}[] = [
    { id: 'neutral', label: 'Neutre', light: '#6b7280', dark: '#9ca3af' },
    { id: 'ocean', label: 'Océan', light: '#3b82f6', dark: '#60a5fa' },
    { id: 'forest', label: 'Forêt', light: '#22c55e', dark: '#4ade80' },
    { id: 'violet', label: 'Violet', light: '#8b5cf6', dark: '#a78bfa' },
    { id: 'sunrise', label: 'Aurore', light: '#f97316', dark: '#fb923c' },
    { id: 'rose', label: 'Rose', light: '#f43f5e', dark: '#fb7185' },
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
                'flex h-8 w-8 cursor-pointer items-center justify-center rounded-md transition-colors',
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
                <div className="absolute top-10 right-0 z-50 w-52 rounded-lg border bg-popover p-3 shadow-lg">
                    <p className="mb-2.5 text-xs font-medium text-muted-foreground">
                        Couleur du thème
                    </p>
                    <div className="grid grid-cols-3 gap-2">
                        {COLOR_THEMES.map((theme) => {
                            const isActive = colorTheme === theme.id;
                            const color =
                                mode === 'dark' ? theme.dark : theme.light;
                            return (
                                <button
                                    key={theme.id}
                                    onClick={() => {
                                        setColorTheme(theme.id);
                                        setOpen(false);
                                    }}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-1.5 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-accent',
                                        isActive && 'bg-accent font-medium',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'h-3.5 w-3.5 flex-shrink-0 rounded-full',
                                            isActive &&
                                                'ring-2 ring-foreground/30 ring-offset-1',
                                        )}
                                        style={{ backgroundColor: color }}
                                    />
                                    <span className="text-foreground">
                                        {theme.label}
                                    </span>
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
            {mode === 'dark' ? (
                <Sun className="h-4 w-4" />
            ) : (
                <Moon className="h-4 w-4" />
            )}
        </HeaderIconButton>
    );
}

function NotificationButton() {
    return (
        <HeaderIconButton onClick={() => {}} title="Notifications">
            <Bell className="h-4 w-4" />
        </HeaderIconButton>
    );
}

function MessagingButton() {
    const [open, setOpen] = useState(false);

    return (
        <>
            <HeaderIconButton
                onClick={() => setOpen(true)}
                title="Messagerie"
                active={open}
            >
                <MessageSquare className="h-4 w-4" />
            </HeaderIconButton>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent side="right" className="w-96 p-0">
                    <SheetHeader className="border-b px-5 py-4">
                        <SheetTitle className="flex items-center gap-2 text-base">
                            <MessageSquare className="h-4 w-4 text-primary" />
                            Messagerie
                        </SheetTitle>
                    </SheetHeader>

                    <div className="flex h-[calc(100%-65px)] flex-col items-center justify-center gap-3 px-6 text-center">
                        <div className="flex h-14 w-14 items-center justify-center rounded-full bg-muted">
                            <MessageSquare className="h-6 w-6 text-muted-foreground" />
                        </div>
                        <p className="text-sm font-medium text-foreground">
                            Messagerie instantanée
                        </p>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Le système de messagerie sera disponible
                            prochainement. Vous pourrez échanger directement
                            avec vos contacts depuis ce panneau.
                        </p>
                    </div>
                </SheetContent>
            </Sheet>
        </>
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
                <div className="absolute top-10 right-0 z-50 w-56 rounded-lg border bg-popover shadow-lg">
                    <div className="border-b px-3 py-2.5">
                        <p className="text-sm font-medium">Paramètres</p>
                    </div>
                    <div className="py-1">
                        <a
                            href="/admin"
                            onClick={() => setOpen(false)}
                            className="flex items-center gap-2.5 px-3 py-2 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            <Shield className="h-4 w-4 shrink-0" />
                            Administration
                            <span className="ml-auto rounded-full bg-orange-100 px-1.5 py-0.5 text-[9px] font-semibold text-orange-700">
                                dev
                            </span>
                        </a>
                    </div>
                </div>
            )}
        </div>
    );
}

// User Card

function getInitials(name: string): string {
    return name
        .split(' ')
        .map((n) => n[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function UserCard() {
    const { auth } = usePage().props;
    const user = auth?.user;

    if (!user) return null;

    const initials = getInitials(user.name);

    return (
        <div className="w-full rounded-lg border bg-card p-3">
            <div className="flex items-center gap-3">
                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                    {initials}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-foreground">
                        {user.name}
                    </p>
                    <p className="truncate text-xs text-muted-foreground">
                        {user.email}
                    </p>
                </div>
            </div>

            <div className="mt-2.5 flex gap-1.5">
                <Link
                    href="/profile"
                    className="flex flex-1 cursor-pointer items-center gap-1.5 rounded-md border border-border px-2 py-1.5 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                >
                    <Settings className="h-3.5 w-3.5 flex-shrink-0" />
                    <span>Profil</span>
                </Link>
                <button
                    onClick={() => router.post('/logout')}
                    title="Déconnexion"
                    className="flex items-center rounded-md border border-border px-2 py-1.5 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                >
                    <LogOut className="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    );
}

// Avatar compact (sidebar fermée)

function CompactUserAvatar({ open }: { open: boolean }) {
    const { auth } = usePage().props;
    const initials = auth?.user ? getInitials(auth.user.name) : '?';

    return (
        <div
            className={cn(
                'overflow-hidden transition-[max-height,opacity] duration-200 ease-in-out',
                open ? 'max-h-0 opacity-0' : 'max-h-16 opacity-100',
            )}
        >
            <div className="flex w-16 items-center justify-center py-3">
                <div
                    className="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                    title={auth?.user?.name}
                >
                    {initials}
                </div>
            </div>
        </div>
    );
}

// Panneau latéral complet (rail + nav collapsible)

function AppSidebarPanel({
    activeModule,
    carteActive,
    currentUrl,
    onModuleChange,
    open,
    width,
    onWidthChange,
}: {
    activeModule: Module;
    carteActive: boolean;
    currentUrl: string;
    onModuleChange: (m: Module) => void;
    open: boolean;
    width: number;
    onWidthChange: (w: number) => void;
}) {
    const mod = MODULES.find((m) => m.id === activeModule) ?? MODULES[0];
    const containerRef = useRef<HTMLDivElement>(null);

    const handleResizeStart = (e: React.MouseEvent) => {
        e.preventDefault();
        const startX = e.clientX;
        const startWidth = width;

        const onMouseMove = (ev: MouseEvent) => {
            const next = Math.min(
                SIDEBAR_MAX_WIDTH,
                Math.max(SIDEBAR_MIN_WIDTH, startWidth + ev.clientX - startX),
            );
            // Mise à jour directe du DOM — zéro re-render React pendant le drag
            if (containerRef.current) {
                containerRef.current.style.width = `${next}px`;
                containerRef.current.style.transition = 'none';
            }
        };

        const onMouseUp = (ev: MouseEvent) => {
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
            const finalWidth = Math.min(
                SIDEBAR_MAX_WIDTH,
                Math.max(SIDEBAR_MIN_WIDTH, startWidth + ev.clientX - startX),
            );
            // Réactive la transition et sync l'état React une seule fois
            if (containerRef.current) {
                containerRef.current.style.transition = '';
            }
            onWidthChange(finalWidth);
        };

        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
    };

    return (
        <div
            ref={containerRef}
            className="sticky top-0 z-10 flex h-svh flex-shrink-0 flex-col overflow-hidden border-r bg-sidebar print:hidden"
            style={{
                width: open ? `${width}px` : '4rem',
                transition: 'width 200ms ease-in-out',
            }}
        >
            {/* ── En-tête pleine largeur (aligné avec le header de la page h-14) ── */}
            <div className="relative flex h-14 flex-shrink-0 items-center border-b px-3">
                {/* SVG seul — visible quand fermé */}
                <Link
                    href={route('home')}
                    className={cn(
                        'absolute inset-0 flex items-center justify-center transition-opacity duration-200 ease-in-out',
                        open ? 'pointer-events-none opacity-0' : 'opacity-100',
                    )}
                    title="Carte d'accueil"
                >
                    <svg
                        width="30"
                        height="30"
                        viewBox="0 0 46 46"
                        fill="none"
                        aria-hidden="true"
                    >
                        <polygon
                            points="16,5 27,23 16,41 5,23"
                            fill="var(--primary)"
                            opacity="0.9"
                        />
                        <polygon
                            points="30,5 41,23 30,41 19,23"
                            fill="var(--primary)"
                            opacity="0.35"
                        />
                        <polygon
                            points="19,23 27,23 23,30 19,23"
                            fill="var(--primary)"
                            opacity="0.6"
                        />
                    </svg>
                </Link>
                {/* CimeoLogo pleine largeur — visible quand ouvert */}
                <Link
                    href={route('home')}
                    className={cn(
                        'flex w-full items-center transition-opacity duration-200 ease-in-out',
                        open ? 'opacity-100' : 'pointer-events-none opacity-0',
                    )}
                    title="Carte d'accueil"
                >
                    <CimeoLogo size={0.9} showSubtitle={false} />
                </Link>
            </div>

            {/* ── Zone principale : rail + panneau nav ── */}
            <div className="flex flex-1 overflow-hidden">
                {/* Rail — toujours visible */}
                <div className="flex w-16 flex-shrink-0 flex-col items-center gap-2 py-3">
                    {/* Bulles modules */}
                    {MODULES.map((m) => {
                        const isActive = activeModule === m.id && !carteActive;
                        return (
                            <button
                                key={m.id}
                                onClick={() => onModuleChange(m.id)}
                                title={m.label}
                                className={cn(
                                    'flex h-12 w-12 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl transition-colors duration-150',
                                    isActive
                                        ? 'bg-primary text-primary-foreground shadow-md'
                                        : 'text-muted-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                                )}
                            >
                                <m.icon className="h-4 w-4" />
                                <span className="w-full truncate text-center text-[8px] leading-none font-semibold">
                                    {m.label}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {/* Panneau nav — remplit l'espace restant (clipé par overflow-hidden du parent) */}
                <div className="flex flex-1 flex-col overflow-hidden border-l">
                    {/* Items de navigation */}
                    <nav className="flex-1 overflow-y-auto px-2 py-2">
                        <ul className="space-y-0.5">
                            {mod.items.map((item) => {
                                const active = isItemActive(item, currentUrl);
                                return (
                                    <li key={item.title}>
                                        {item.separator && (
                                            <div className="my-1.5 border-t border-border/60" />
                                        )}
                                        {item.soon ? (
                                            <div className="flex w-full cursor-not-allowed items-center gap-2 rounded-md px-3 py-2 text-sm text-muted-foreground opacity-50">
                                                <item.icon className="h-4 w-4 flex-shrink-0" />
                                                <span className="flex-1 truncate whitespace-nowrap">
                                                    {item.title}
                                                </span>
                                                <span className="rounded bg-muted px-1 py-0.5 text-[10px] font-medium">
                                                    soon
                                                </span>
                                            </div>
                                        ) : (
                                            <Link
                                                href={item.url}
                                                className={cn(
                                                    'flex items-center gap-2 rounded-md px-3 py-2 text-sm whitespace-nowrap transition-colors',
                                                    active
                                                        ? 'bg-sidebar-accent font-medium text-sidebar-accent-foreground'
                                                        : 'text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                                                )}
                                            >
                                                <item.icon className="h-4 w-4 flex-shrink-0" />
                                                <span className="truncate">
                                                    {item.title}
                                                </span>
                                            </Link>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                </div>
            </div>

            {/* ── Footer unifié ── */}
            <div className="flex-shrink-0 border-t">
                {/* Avatar compact — visible quand fermé */}
                <CompactUserAvatar open={open} />

                {/* UserCard pleine largeur — visible quand ouvert */}
                <div
                    className={cn(
                        'overflow-hidden transition-[max-height,opacity] duration-200 ease-in-out',
                        open ? 'max-h-40 opacity-100' : 'max-h-0 opacity-0',
                    )}
                >
                    <div className="p-3">
                        <UserCard />
                        <p className="mt-2 px-1 text-xs text-muted-foreground">
                            &copy; {new Date().getFullYear()} Cimeo
                        </p>
                    </div>
                </div>
            </div>

            {/* ── Poignée de redimensionnement ── */}
            {open && (
                <div
                    onMouseDown={handleResizeStart}
                    className="absolute top-0 right-0 z-20 h-full w-1 cursor-col-resize bg-transparent transition-colors hover:bg-primary/30 active:bg-primary/50"
                    title="Redimensionner le menu"
                />
            )}
        </div>
    );
}

// Layout principal

export default function AppSidebarLayout({ children }: AppSidebarLayoutProps) {
    const { url } = usePage();
    const isMobile = useIsMobile();

    const [activeModule, setActiveModule] = useState<Module>(() => {
        for (const mod of MODULES) {
            if (mod.items.some((item) => isItemActive(item, url)))
                return mod.id;
        }
        try {
            return (
                (localStorage.getItem('active_module') as Module) || 'vendeur'
            );
        } catch {
            return 'opportunites';
        }
    });

    const [carteActive, setCarteActive] = useState(
        () => (url.split('?')[0] || '/') === '/',
    );

    const [sidebarOpen, setSidebarOpen] = useState(() => {
        try {
            // Sur la carte d'accueil, le menu est fermé par défaut
            if ((url.split('?')[0] || '/') === '/') {
                return false;
            }
            if (typeof window !== 'undefined' && window.innerWidth < 768) {
                return false;
            }
            return localStorage.getItem('sidebar_open') !== 'false';
        } catch {
            return true;
        }
    });

    useEffect(() => {
        const onHome = (url.split('?')[0] || '/') === '/';
        // eslint-disable-next-line react-hooks/set-state-in-effect -- menu refait en I0
        setCarteActive(onHome);
        const matched = MODULES.find((mod) =>
            mod.items.some((item) => isItemActive(item, url)),
        );
        if (matched) {
            setTimeout(() => setActiveModule(matched.id), 0);
        }
        // Fermer le menu uniquement quand on arrive sur la carte (pas sur les modules)
        if (onHome || isMobile) {
            setSidebarOpen(false);
        }
    }, [url, isMobile]);

    const handleModuleChange = (module: Module) => {
        setActiveModule(module);
        setCarteActive(false);
        if (!sidebarOpen) {
            setSidebarOpen(true);
            try {
                localStorage.setItem('sidebar_open', 'true');
            } catch {
                /* */
            }
        }
        try {
            localStorage.setItem('active_module', module);
        } catch {
            // localStorage indisponible
        }
    };

    const [sidebarWidth, setSidebarWidth] = useState(() => {
        try {
            const saved = parseInt(
                localStorage.getItem('sidebar_width') ?? '',
                10,
            );
            return isNaN(saved) ? SIDEBAR_DEFAULT_WIDTH : saved;
        } catch {
            return SIDEBAR_DEFAULT_WIDTH;
        }
    });

    const toggleSidebar = () => {
        setSidebarOpen((o) => {
            const next = !o;
            try {
                localStorage.setItem('sidebar_open', String(next));
            } catch {
                /* */
            }
            return next;
        });
    };

    const handleWidthChange = (w: number) => {
        setSidebarWidth(w);
        try {
            localStorage.setItem('sidebar_width', String(w));
        } catch {
            /* */
        }
    };

    const currentModuleConfig =
        MODULES.find((m) => m.id === activeModule) ?? MODULES[0];
    const currentModuleLabel = currentModuleConfig.label;

    return (
        <div className="flex min-h-screen w-full">
            <AppSidebarPanel
                activeModule={activeModule}
                carteActive={carteActive}
                currentUrl={url}
                onModuleChange={handleModuleChange}
                open={sidebarOpen}
                width={sidebarWidth}
                onWidthChange={handleWidthChange}
            />
            <main className="flex-1 overflow-auto">
                <header className="sticky top-0 z-10 flex h-14 items-center gap-4 border-b bg-background px-4 print:hidden">
                    <button
                        onClick={toggleSidebar}
                        title="Ouvrir/fermer le menu"
                        className="flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                    >
                        <PanelLeft className="h-4 w-4" />
                    </button>
                    <Link
                        href={route('home')}
                        title="Carte d'accueil"
                        className={cn(
                            'flex h-8 w-8 items-center justify-center rounded-md transition-colors',
                            carteActive
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                        )}
                    >
                        <Map className="h-4 w-4" />
                    </Link>
                    {!carteActive && (
                        <div className="flex items-center gap-2">
                            <div className="flex h-7 w-7 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-sm">
                                <currentModuleConfig.icon className="h-4 w-4" />
                            </div>
                            <h1 className="text-lg font-semibold">
                                {currentModuleLabel}
                            </h1>
                        </div>
                    )}

                    <div className="ml-auto flex items-center gap-1">
                        <PaletteButton />
                        <DarkModeButton />
                        <div className="mx-1 h-5 w-px bg-border" />
                        <SettingsButton />
                        <NotificationButton />
                        <div className="mx-1 h-5 w-px bg-border" />
                        <MessagingButton />
                    </div>
                </header>
                <div className="p-6">{children}</div>
            </main>
        </div>
    );
}
