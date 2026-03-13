import { Link } from '@inertiajs/react';
import { AlertTriangle, Home, ArrowLeft, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';

interface Props {
    status: number;
}

const errorMessages: Record<number, { title: string; description: string }> = {
    404: {
        title: 'Page introuvable',
        description: "La page que vous recherchez n'existe pas ou a été déplacée.",
    },
    403: {
        title: 'Accès refusé',
        description: "Vous n'avez pas les droits pour accéder à cette ressource.",
    },
    500: {
        title: 'Erreur serveur',
        description: 'Une erreur interne est survenue. Veuillez réessayer dans quelques instants.',
    },
    503: {
        title: 'Service indisponible',
        description: 'La plateforme est temporairement indisponible pour maintenance.',
    },
};

export default function Error({ status }: Props) {
    const error = errorMessages[status] ?? {
        title: 'Une erreur est survenue',
        description: 'Une erreur inattendue est survenue.',
    };

    return (
        <div className="min-h-screen bg-background flex flex-col items-center justify-center p-6">
            <div className="max-w-md w-full text-center space-y-8">
                {/* Code d'erreur */}
                <div className="relative">
                    <span className="text-[10rem] font-extrabold leading-none text-muted/20 select-none tabular-nums">
                        {status}
                    </span>
                    <div className="absolute inset-0 flex items-center justify-center">
                        <div className="rounded-full bg-destructive/10 p-4">
                            <AlertTriangle className="h-10 w-10 text-destructive" />
                        </div>
                    </div>
                </div>

                {/* Message */}
                <div className="space-y-2">
                    <h1 className="text-2xl font-bold tracking-tight">{error.title}</h1>
                    <p className="text-muted-foreground">{error.description}</p>
                </div>

                {/* Actions */}
                <div className="flex flex-col sm:flex-row gap-3 justify-center">
                    <Button asChild variant="default">
                        <Link href="/">
                            <Home className="h-4 w-4 mr-2" />
                            Retour à l'accueil
                        </Link>
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() => window.history.back()}
                    >
                        <ArrowLeft className="h-4 w-4 mr-2" />
                        Page précédente
                    </Button>
                </div>

                {/* Suggestions pour le 404 */}
                {status === 404 && (
                    <div className="rounded-lg border bg-card p-4 text-left space-y-2">
                        <p className="text-sm font-medium flex items-center gap-2">
                            <Search className="h-4 w-4 text-muted-foreground" />
                            Vous cherchiez peut-être :
                        </p>
                        <ul className="space-y-1">
                            {[
                                { label: 'Dashboard', href: '/dashboard' },
                                { label: 'Entreprises', href: '/entreprises' },
                                { label: 'Opportunités M&A', href: '/opportunites' },
                                { label: 'Analytics', href: '/analytics' },
                            ].map(({ label, href }) => (
                                <li key={href}>
                                    <Link
                                        href={href}
                                        className="text-sm text-primary hover:underline"
                                    >
                                        {label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {/* Branding */}
                <p className="text-xs text-muted-foreground">
                    Plateforme M&A — Analyse d'opportunités
                </p>
            </div>
        </div>
    );
}
