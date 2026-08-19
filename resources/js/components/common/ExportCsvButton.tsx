import { Button } from '@/components/ui/button';
import { Download } from 'lucide-react';

interface ExportCsvButtonProps {
    /** URL de l'endpoint d'export, filtres compris. */
    href: string;
    label?: string;
    disabled?: boolean;
    variant?: 'default' | 'outline';
    size?: 'default' | 'sm';
    className?: string;
}

/**
 * Bouton de téléchargement CSV — quatre pages en écrivaient chacune leur copie.
 *
 * `window.location.href` et non Inertia : la réponse est un fichier, pas une page
 * (idiome des exports du projet, cf. `PATTERNS.md` §5).
 */
export function ExportCsvButton({
    href,
    label = 'Export CSV',
    disabled = false,
    variant = 'outline',
    size = 'sm',
    className,
}: ExportCsvButtonProps) {
    return (
        <Button
            type="button"
            variant={variant}
            size={size}
            disabled={disabled}
            className={className}
            onClick={() => {
                window.location.href = href;
            }}
        >
            <Download className="h-4 w-4" aria-hidden="true" />
            {label}
        </Button>
    );
}
