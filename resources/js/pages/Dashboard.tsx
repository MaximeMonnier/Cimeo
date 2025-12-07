import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Input } from '@/components/ui/input';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    Building2,
    Calendar,
    FileText,
    Loader2,
    Search,
    TrendingDown,
    AlertTriangle,
    Target,
    Clock
} from 'lucide-react';
import { useState, useEffect } from 'react';

interface Company {
    id: number;
    siren: string;
    name: string;
    activity: string | null;
    category: string | null;
    effectifs: number;
    creation_date: string | null;
    address: string | null;
    status: string | null;
    ape_label: string | null;
    annonces?: Array<{
        id: number;
        title: string | null;
        content: string | null;
        date: string | null;
    }>;
    annonces_count?: number;
}

interface SearchResponse {
    success: boolean;
    data: Company;
}

interface ErrorResponse {
    error: string;
    message?: string;
}

interface Stats {
    total: number;
    targets: number;
    by_status: {
        healthy: number;
        liquidation: number;
        judicial_recovery: number;
        collective_procedure: number;
        in_difficulty: number;
        unknown: number;
    };
    recent_scans: Company[];
    announcements: {
        total: number;
        collective_procedures: number;
    };
}

function Dashboard() {
    const [searchQuery, setSearchQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [company, setCompany] = useState<Company | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [stats, setStats] = useState<Stats | null>(null);
    const [statsLoading, setStatsLoading] = useState(true);

    useEffect(() => {
        const fetchStats = async () => {
            try {
                const response = await fetch('/api/companies/stats');
                const data = await response.json();
                setStats(data);
            } catch (err) {
                console.error('Erreur lors de la récupération des statistiques:', err);
            } finally {
                setStatsLoading(false);
            }
        };

        fetchStats();
    }, []);

    const handleSearch = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!searchQuery.trim()) {
            setError('Veuillez entrer un SIREN');
            return;
        }

        setLoading(true);
        setError(null);
        setCompany(null);

        console.log(
            'Démarrage de la recherche pour le SIREN:',
            searchQuery.trim(),
        );

        try {
            const csrfToken = document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content');
            console.log('CSRF Token trouvé:', csrfToken ? 'Oui' : 'Non');

            const response = await fetch('/companies/search', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify({
                    siren: searchQuery.trim(),
                }),
            });

            console.log('Réponse reçue, status:', response.status);

            const data = (await response.json()) as
                | SearchResponse
                | ErrorResponse;
            console.log('Données reçues:', data);

            if (!response.ok) {
                const errorData = data as ErrorResponse;
                const errorMessage =
                    errorData.error || 'Une erreur est survenue';
                console.error('Erreur API:', errorMessage, errorData.message);
                setError(
                    errorMessage +
                        (errorData.message ? ': ' + errorData.message : ''),
                );
                return;
            }

            const successData = data as SearchResponse;
            if (successData.success) {
                console.log('Entreprise trouvée:', successData.data);
                setCompany(successData.data);
            }
        } catch (err) {
            console.error('Erreur lors de la recherche:', err);
            setError('Une erreur est survenue lors de la recherche');
        } finally {
            setLoading(false);
        }
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                <div>
                    <h2 className="text-2xl font-bold">
                        Bienvenue sur votre Dashboard
                    </h2>
                    <p className="text-muted-foreground">
                        Recherchez des entreprises par SIREN, nom ou secteur
                        d'activité
                    </p>
                </div>

                {/* Barre de recherche */}
                <form
                    onSubmit={handleSearch}
                    className="flex w-full max-w-2xl gap-2"
                >
                    <div className="relative flex-1">
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="text"
                            placeholder="Entrez un SIREN (9 chiffres)"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="pl-10"
                            disabled={loading}
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={loading}
                        className="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:pointer-events-none disabled:opacity-50"
                    >
                        {loading ? (
                            <>
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                Recherche...
                            </>
                        ) : (
                            'Rechercher'
                        )}
                    </button>
                </form>

                {/* Messages d'erreur */}
                {error && (
                    <div className="rounded-lg border border-destructive bg-destructive/10 p-4 text-destructive">
                        <p className="font-medium">{error}</p>
                    </div>
                )}

                {/* Résultats de recherche */}
                {company && (
                    <div className="space-y-4">
                        <div className="rounded-lg border bg-card p-6 shadow-sm">
                            <h3 className="mb-4 text-2xl font-bold">
                                {company.name}
                            </h3>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        SIREN
                                    </p>
                                    <p className="font-medium">
                                        {company.siren}
                                    </p>
                                </div>
                                {company.activity && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Activité
                                        </p>
                                        <p className="font-medium">
                                            {company.activity}
                                        </p>
                                    </div>
                                )}
                                {company.category && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Catégorie
                                        </p>
                                        <p className="font-medium">
                                            {company.category}
                                        </p>
                                    </div>
                                )}
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        Effectifs
                                    </p>
                                    <p className="font-medium">
                                        {company.effectifs}
                                    </p>
                                </div>
                                {company.creation_date && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Date de création
                                        </p>
                                        <p className="font-medium">
                                            {new Date(
                                                company.creation_date,
                                            ).toLocaleDateString('fr-FR')}
                                        </p>
                                    </div>
                                )}
                                {company.address && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Adresse
                                        </p>
                                        <p className="font-medium">
                                            {company.address}
                                        </p>
                                    </div>
                                )}
                                {company.status && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Statut
                                        </p>
                                        <p className="font-medium">
                                            {company.status}
                                        </p>
                                    </div>
                                )}
                                {company.ape_label && (
                                    <div className="md:col-span-2">
                                        <p className="text-sm text-muted-foreground">
                                            Label APE
                                        </p>
                                        <p className="font-medium">
                                            {company.ape_label}
                                        </p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Annonces BODACC */}
                        {company.annonces && company.annonces.length > 0 && (
                            <div className="rounded-lg border bg-card p-6 shadow-sm">
                                <div className="mb-4 flex items-center gap-2">
                                    <FileText className="h-5 w-5 text-primary" />
                                    <h4 className="text-xl font-semibold">
                                        Annonces BODACC
                                    </h4>
                                    <span className="rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                        {company.annonces.length}
                                    </span>
                                </div>
                                <Accordion
                                    type="single"
                                    collapsible
                                    className="w-full"
                                >
                                    {company.annonces.map((annonce, index) => (
                                        <AccordionItem
                                            key={annonce.id}
                                            value={`item-${index}`}
                                        >
                                            <AccordionTrigger className="hover:no-underline">
                                                <div className="flex w-full items-center justify-between pr-4 text-left">
                                                    <div className="flex items-center gap-3">
                                                        <div className="flex h-8 w-8 items-center justify-center rounded-full bg-primary/10">
                                                            <span className="text-xs font-semibold text-primary">
                                                                {index + 1}
                                                            </span>
                                                        </div>
                                                        <div>
                                                            <h5 className="font-medium">
                                                                {annonce.title ||
                                                                    'Annonce BODACC'}
                                                            </h5>
                                                            {annonce.date && (
                                                                <div className="flex items-center gap-1 text-xs text-muted-foreground">
                                                                    <Calendar className="h-3 w-3" />
                                                                    {new Date(
                                                                        annonce.date,
                                                                    ).toLocaleDateString(
                                                                        'fr-FR',
                                                                        {
                                                                            day: 'numeric',
                                                                            month: 'long',
                                                                            year: 'numeric',
                                                                        },
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            </AccordionTrigger>
                                            <AccordionContent>
                                                <div className="space-y-3 pt-2 pl-11">
                                                    {annonce.content && (
                                                        <div className="rounded-md bg-muted/50 p-4">
                                                            <p className="text-sm leading-relaxed whitespace-pre-line">
                                                                {
                                                                    annonce.content
                                                                }
                                                            </p>
                                                        </div>
                                                    )}
                                                    <div className="flex flex-wrap gap-2 pt-2">
                                                        <div className="inline-flex items-center gap-1 rounded-md bg-secondary px-3 py-1 text-xs">
                                                            <Building2 className="h-3 w-3" />
                                                            <span>
                                                                Type:{' '}
                                                                {annonce.title}
                                                            </span>
                                                        </div>
                                                        {annonce.date && (
                                                            <div className="inline-flex items-center gap-1 rounded-md bg-secondary px-3 py-1 text-xs">
                                                                <Calendar className="h-3 w-3" />
                                                                <span>
                                                                    Parution:{' '}
                                                                    {new Date(
                                                                        annonce.date,
                                                                    ).toLocaleDateString(
                                                                        'fr-FR',
                                                                    )}
                                                                </span>
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            </AccordionContent>
                                        </AccordionItem>
                                    ))}
                                </Accordion>
                            </div>
                        )}
                    </div>
                )}

                {/* KPI Cards */}
                {statsLoading ? (
                    <div className="flex items-center justify-center py-8">
                        <Loader2 className="h-8 w-8 animate-spin text-primary" />
                    </div>
                ) : stats ? (
                    <>
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                            <div className="rounded-lg border bg-card p-6 shadow-sm">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-full bg-primary/10 p-3">
                                        <Building2 className="h-6 w-6 text-primary" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Total Entreprises
                                        </p>
                                        <p className="text-3xl font-bold">{stats.total}</p>
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-lg border bg-destructive/10 p-6 shadow-sm">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-full bg-destructive/20 p-3">
                                        <TrendingDown className="h-6 w-6 text-destructive" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Liquidations
                                        </p>
                                        <p className="text-3xl font-bold text-destructive">
                                            {stats.by_status.liquidation}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-lg border bg-orange-500/10 p-6 shadow-sm">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-full bg-orange-500/20 p-3">
                                        <AlertTriangle className="h-6 w-6 text-orange-500" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Redressements
                                        </p>
                                        <p className="text-3xl font-bold text-orange-500">
                                            {stats.by_status.judicial_recovery}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-lg border bg-blue-500/10 p-6 shadow-sm">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-full bg-blue-500/20 p-3">
                                        <Target className="h-6 w-6 text-blue-500" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Cibles Identifiées
                                        </p>
                                        <p className="text-3xl font-bold text-blue-500">
                                            {stats.targets}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Recent Scans */}
                        {stats.recent_scans.length > 0 && (
                            <div className="rounded-lg border bg-card p-6 shadow-sm">
                                <div className="mb-4 flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-primary" />
                                    <h3 className="text-lg font-semibold">
                                        Dernières entreprises synchronisées
                                    </h3>
                                </div>
                                <div className="space-y-3">
                                    {stats.recent_scans.map((scan) => (
                                        <a
                                            key={scan.id}
                                            href={`/entreprise/${scan.siren}`}
                                            className="flex items-center justify-between rounded-lg border p-4 transition-colors hover:bg-muted/50"
                                        >
                                            <div className="flex items-center gap-3">
                                                <Building2 className="h-5 w-5 text-primary" />
                                                <div>
                                                    <p className="font-medium">{scan.name}</p>
                                                    <p className="text-sm text-muted-foreground">
                                                        SIREN: {scan.siren}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <span className="inline-flex items-center rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                                    {scan.annonces_count || scan.annonces?.length || 0} annonces
                                                </span>
                                            </div>
                                        </a>
                                    ))}
                                </div>
                            </div>
                        )}
                    </>
                ) : null}
            </div>
        </AppSidebarLayout>
    );
}

export default Dashboard;
