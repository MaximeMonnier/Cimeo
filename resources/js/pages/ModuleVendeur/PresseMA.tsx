import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Newspaper, Rss, Zap } from 'lucide-react';

export default function PresseMA() {
    return (
        <AppSidebarLayout title="Presse M&A">
            <div className="space-y-6">

                {/* En-tête */}
                <div>
                    <h2 className="text-2xl font-bold tracking-tight">Presse M&A</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Veille des grandes opérations M&A via les flux RSS de la presse économique
                    </p>
                </div>

                {/* Placeholder */}
                <div className="flex min-h-96 flex-col items-center justify-center gap-6 rounded-xl border-2 border-dashed border-border bg-card/50 px-8 py-16 text-center">
                    <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-muted">
                        <Newspaper className="h-8 w-8 text-muted-foreground" />
                    </div>

                    <div className="space-y-2">
                        <h3 className="text-lg font-semibold">Bientôt disponible</h3>
                        <p className="max-w-md text-sm text-muted-foreground leading-relaxed">
                            Ce module agrégera en temps réel les grandes opérations M&A
                            publiées par la presse économique française.
                        </p>
                    </div>

                    {/* Sources prévues */}
                    <div className="w-full max-w-sm space-y-2">
                        <p className="text-xs font-medium text-muted-foreground uppercase tracking-wide mb-3">
                            Sources prévues
                        </p>
                        {[
                            'Les Échos',
                            'La Tribune',
                            'BFM Business',
                            "L'Usine Nouvelle",
                            'Challenges',
                        ].map(source => (
                            <div key={source} className="flex items-center gap-2 rounded-md border bg-background px-3 py-2">
                                <Rss className="h-3.5 w-3.5 text-orange-500 flex-shrink-0" />
                                <span className="text-sm text-foreground">{source}</span>
                            </div>
                        ))}
                    </div>

                    <div className="flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-4 py-2">
                        <Zap className="h-4 w-4 text-primary" />
                        <span className="text-sm font-medium text-primary">
                            Extraction NLP via Claude Haiku — ~0,001 €/article
                        </span>
                    </div>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
