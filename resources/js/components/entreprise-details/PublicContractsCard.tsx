import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    Euro,
    XCircle,
} from 'lucide-react';

interface PublicContract {
    id: number;
    montant: number | null;
    duree_mois: number | null;
    date_notification: string | null;
    date_fin_estimee: string | null;
    objet: string | null;
    acheteur_siret: string | null;
    modification_id: number;
    is_active: boolean;
}

interface ContractsStats {
    total: number;
    actifs: number;
    montant_total: number;
}

interface Props {
    contracts: PublicContract[];
    stats: ContractsStats;
}

function fmt(amount: number | null): string {
    if (amount === null || amount === 0) return '—';
    if (amount >= 1_000_000) return `${(amount / 1_000_000).toFixed(1)} M€`;
    if (amount >= 1_000) return `${(amount / 1_000).toFixed(0)} k€`;
    return `${amount.toFixed(0)} €`;
}

function fmtDate(d: string | null): string {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('fr-FR', {
        year: 'numeric',
        month: 'short',
    });
}

export function PublicContractsCard({ contracts, stats }: Props) {
    if (contracts.length === 0) return null;

    const attributions = contracts.filter((c) => c.modification_id === 0);

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Building2 className="h-4 w-4 text-blue-600" />
                    Contrats publics (DECP)
                    <Badge variant="secondary" className="ml-auto">
                        {stats.actifs} actif{stats.actifs > 1 ? 's' : ''}
                    </Badge>
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                {/* KPIs */}
                <div className="grid grid-cols-3 gap-3 rounded-lg bg-muted/50 p-3 text-sm">
                    <div className="text-center">
                        <p className="text-xs text-muted-foreground">
                            Total marchés
                        </p>
                        <p className="font-semibold">{stats.total}</p>
                    </div>
                    <div className="text-center">
                        <p className="text-xs text-muted-foreground">
                            Marchés actifs
                        </p>
                        <p className="font-semibold text-green-600">
                            {stats.actifs}
                        </p>
                    </div>
                    <div className="text-center">
                        <p className="text-xs text-muted-foreground">
                            Valeur notifiée
                        </p>
                        <p className="font-semibold">
                            {fmt(stats.montant_total)}
                        </p>
                    </div>
                </div>

                {/* Liste des attributions (modification_id = 0) */}
                <div className="space-y-2">
                    {attributions.slice(0, 10).map((c) => (
                        <div
                            key={c.id}
                            className="flex items-start gap-3 rounded-md border p-2.5 text-sm"
                        >
                            <div className="mt-0.5 shrink-0">
                                {c.is_active ? (
                                    <CheckCircle2 className="h-4 w-4 text-green-500" />
                                ) : (
                                    <XCircle className="h-4 w-4 text-muted-foreground" />
                                )}
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate leading-tight font-medium">
                                    {c.objet || 'Objet non renseigné'}
                                </p>
                                <div className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
                                    {c.montant !== null && (
                                        <span className="flex items-center gap-1">
                                            <Euro className="h-3 w-3" />
                                            {fmt(c.montant)}
                                        </span>
                                    )}
                                    {c.date_notification && (
                                        <span className="flex items-center gap-1">
                                            <Calendar className="h-3 w-3" />
                                            {fmtDate(c.date_notification)}
                                        </span>
                                    )}
                                    {c.duree_mois !== null && (
                                        <span className="flex items-center gap-1">
                                            <Clock className="h-3 w-3" />
                                            {c.duree_mois} mois
                                        </span>
                                    )}
                                    {c.date_fin_estimee && (
                                        <span
                                            className={
                                                c.is_active
                                                    ? 'text-green-600'
                                                    : ''
                                            }
                                        >
                                            fin {fmtDate(c.date_fin_estimee)}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>
                    ))}
                    {attributions.length > 10 && (
                        <p className="pt-1 text-center text-xs text-muted-foreground">
                            + {attributions.length - 10} autres marchés
                        </p>
                    )}
                </div>

                <p className="text-xs text-muted-foreground">
                    Source : DECP — Données Essentielles de la Commande Publique
                    (data.gouv.fr)
                </p>
            </CardContent>
        </Card>
    );
}
