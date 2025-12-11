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
import { Building2, FileText, Home, Settings, BookOpen, BarChart3, Target } from 'lucide-react';
import { ReactNode } from 'react';
import { route } from 'ziggy-js';

interface AppSidebarLayoutProps {
    children: ReactNode;
}

const menuItems = [
    {
        title: 'Dashboard',
        url: route('home'),
        icon: Home,
    },
    {
        title: 'Entreprises',
        url: route('show.entreprise'),
        icon: Building2,
    },
    {
        title: 'Opportunités',
        url: route('opportunites'),
        icon: Target,
    },
    {
        title: 'Analytics',
        url: route('analytics'),
        icon: BarChart3,
    },
    {
        title: 'Documentation',
        url: route('documentation'),
        icon: BookOpen,
    },
    {
        title: 'Annonces de toto',
        url: '/annonces',
        icon: FileText,
    },
    {
        title: 'Paramètres',
        url: '/settings',
        icon: Settings,
    },
];

function AppSidebar() {
    return (
        <Sidebar>
            <SidebarHeader>
                <div className="px-4 py-2">
                    <h2 className="text-lg font-semibold">M&A Platform</h2>
                </div>
            </SidebarHeader>
            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>Navigation</SidebarGroupLabel>
                    <SidebarGroupContent>
                        <SidebarMenu>
                            {menuItems.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton asChild>
                                        <a href={item.url}>
                                            <item.icon />
                                            <span>{item.title}</span>
                                        </a>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroupContent>
                </SidebarGroup>
            </SidebarContent>
            <SidebarFooter>
                <div className="px-4 py-2 text-xs text-muted-foreground">
                    &copy; 2025 M&A Platform
                </div>
            </SidebarFooter>
        </Sidebar>
    );
}

export default function AppSidebarLayout({ children }: AppSidebarLayoutProps) {
    return (
        <SidebarProvider>
            <div className="flex min-h-screen w-full">
                <AppSidebar />
                <main className="flex-1">
                    <header className="sticky top-0 z-10 flex h-14 items-center gap-4 border-b bg-background px-4">
                        <SidebarTrigger />
                        <h1 className="text-lg font-semibold">Dashboard</h1>
                    </header>
                    <div className="p-6">{children}</div>
                </main>
            </div>
        </SidebarProvider>
    );
}
