import { Search, Loader2 } from 'lucide-react';
import { useState } from 'react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Input } from '@/components/ui/input';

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
}

interface SearchResponse {
    success: boolean;
    data: Company;
}

interface ErrorResponse {
    error: string;
    message?: string;
}

function Dashboard() {
    const [searchQuery, setSearchQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [company, setCompany] = useState<Company | null>(null);
    const [error, setError] = useState<string | null>(null);

    const handleSearch = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!searchQuery.trim()) {
            setError('Veuillez entrer un SIREN');
            return;
        }

        setLoading(true);
        setError(null);
        setCompany(null);

        console.log('Démarrage de la recherche pour le SIREN:', searchQuery.trim());

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            console.log('CSRF Token trouvé:', csrfToken ? 'Oui' : 'Non');

            const response = await fetch('/companies/search', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify({
                    siren: searchQuery.trim()
                })
            });

            console.log('Réponse reçue, status:', response.status);

            const data = await response.json() as SearchResponse | ErrorResponse;
            console.log('Données reçues:', data);

            if (!response.ok) {
                const errorData = data as ErrorResponse;
                const errorMessage = errorData.error || 'Une erreur est survenue';
                console.error('Erreur API:', errorMessage, errorData.message);
                setError(errorMessage + (errorData.message ? ': ' + errorData.message : ''));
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
                    <h2 className="text-2xl font-bold">Bienvenue sur votre Dashboard</h2>
                    <p className="text-muted-foreground">
                        Recherchez des entreprises par SIREN, nom ou secteur d'activité
                    </p>
                </div>

                {/* Barre de recherche */}
                <form onSubmit={handleSearch} className="flex w-full max-w-2xl gap-2">
                    <div className="relative flex-1">
                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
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
                            <h3 className="mb-4 text-2xl font-bold">{company.name}</h3>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div>
                                    <p className="text-sm text-muted-foreground">SIREN</p>
                                    <p className="font-medium">{company.siren}</p>
                                </div>
                                {company.activity && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">Activité</p>
                                        <p className="font-medium">{company.activity}</p>
                                    </div>
                                )}
                                {company.category && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">Catégorie</p>
                                        <p className="font-medium">{company.category}</p>
                                    </div>
                                )}
                                <div>
                                    <p className="text-sm text-muted-foreground">Effectifs</p>
                                    <p className="font-medium">{company.effectifs}</p>
                                </div>
                                {company.creation_date && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">Date de création</p>
                                        <p className="font-medium">{new Date(company.creation_date).toLocaleDateString('fr-FR')}</p>
                                    </div>
                                )}
                                {company.address && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">Adresse</p>
                                        <p className="font-medium">{company.address}</p>
                                    </div>
                                )}
                                {company.status && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">Statut</p>
                                        <p className="font-medium">{company.status}</p>
                                    </div>
                                )}
                                {company.ape_label && (
                                    <div className="md:col-span-2">
                                        <p className="text-sm text-muted-foreground">Label APE</p>
                                        <p className="font-medium">{company.ape_label}</p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Annonces BODACC */}
                        {company.annonces && company.annonces.length > 0 && (
                            <div className="rounded-lg border bg-card p-6 shadow-sm">
                                <h4 className="mb-4 text-xl font-semibold">Annonces BODACC ({company.annonces.length})</h4>
                                <div className="space-y-4">
                                    {company.annonces.map((annonce) => (
                                        <div key={annonce.id} className="rounded-lg border p-4">
                                            {annonce.title && (
                                                <h5 className="mb-2 font-medium">{annonce.title}</h5>
                                            )}
                                            {annonce.content && (
                                                <p className="mb-2 text-sm text-muted-foreground">{annonce.content}</p>
                                            )}
                                            {annonce.date && (
                                                <p className="text-xs text-muted-foreground">
                                                    Date: {new Date(annonce.date).toLocaleDateString('fr-FR')}
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Entreprises</h3>
                        <p className="text-muted-foreground">Gérez vos entreprises</p>
                    </div>
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Annonces</h3>
                        <p className="text-muted-foreground">Consultez les annonces BODACC</p>
                    </div>
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Statistiques</h3>
                        <p className="text-muted-foreground">Visualisez vos données</p>
                    </div>
                </div>
            </div>
        </AppSidebarLayout>
    );
}

export default Dashboard;
