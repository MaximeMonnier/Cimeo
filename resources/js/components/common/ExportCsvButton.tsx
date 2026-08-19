import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast';
import { Download, Loader2 } from 'lucide-react';
import { useState } from 'react';

interface ExportCsvButtonProps {
    /** URL de l'endpoint d'export, filtres compris. */
    href: string;
    label?: string;
    disabled?: boolean;
    variant?: 'default' | 'outline';
    size?: 'default' | 'sm';
    className?: string;
}

/** Nom de fichier porté par l'en-tête HTTP, sinon un repli neutre. */
function filenameFrom(disposition: string | null): string {
    return disposition?.match(/filename="?([^";]+)"?/)?.[1] ?? 'export.csv';
}

/**
 * Bouton de téléchargement CSV — quatre pages en écrivaient chacune leur copie.
 *
 * ⚠️ Passe par `fetch` et non par `window.location.href` (l'idiome d'origine) : un export peut
 * être REFUSÉ par le serveur (plafond de lignes, sélection vide), et une navigation afficherait
 * alors une page d'erreur brute à la place du tableau. Ici la réponse est inspectée — un CSV se
 * télécharge, un JSON devient une notification. Exception assumée à ADR-001, qui régit le
 * chargement des données de page, pas les téléchargements.
 */
export function ExportCsvButton({
    href,
    label = 'Export CSV',
    disabled = false,
    variant = 'outline',
    size = 'sm',
    className,
}: ExportCsvButtonProps) {
    const [busy, setBusy] = useState(false);
    const toast = useToast();

    const download = async () => {
        setBusy(true);
        try {
            const res = await fetch(href, {
                headers: { Accept: 'text/csv, application/json' },
            });

            // Le serveur refuse en JSON et rend le CSV en flux : le type de contenu tranche.
            if (!res.ok || res.headers.get('content-type')?.includes('json')) {
                const raw = await res.text();
                let message = `L'export a échoué (erreur ${res.status}).`;
                try {
                    message = (JSON.parse(raw).message as string) || message;
                } catch {
                    // Réponse HTML (419 session expirée, 500…) — le message générique suffit.
                }
                toast({
                    title: 'Export impossible',
                    description: message,
                    variant: 'destructive',
                });
                return;
            }

            const url = URL.createObjectURL(await res.blob());
            const a = document.createElement('a');
            a.href = url;
            a.download = filenameFrom(res.headers.get('content-disposition'));

            // ⚠️ Ancre INSÉRÉE dans le document, et URL révoquée en différé. Chromium tolère une
            // ancre détachée et une révocation immédiate — pas les autres moteurs : Safari
            // n'enclenche pas le téléchargement, Firefox peut l'annuler si l'objet disparaît avant
            // qu'il ait fini de le lire. Un test qui ne tourne que sous Chromium ne voit rien.
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
        } catch {
            toast({
                title: 'Export impossible',
                description:
                    'Le serveur n’a pas répondu — vérifiez votre connexion, puis réessayez.',
                variant: 'destructive',
            });
        } finally {
            setBusy(false);
        }
    };

    return (
        <Button
            type="button"
            variant={variant}
            size={size}
            disabled={disabled || busy}
            className={className}
            onClick={download}
        >
            {busy ? (
                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
            ) : (
                <Download className="h-4 w-4" aria-hidden="true" />
            )}
            {busy ? 'Export en cours…' : label}
        </Button>
    );
}
