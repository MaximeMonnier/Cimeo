import { cn } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';

export interface SegmentedOption<T extends string> {
    id: T;
    label: string;
    icon?: LucideIcon;
    /** Compteur affiché en secondaire — `null` quand la valeur n'est pas connue. */
    count?: number | null;
    disabled?: boolean;
    /** Info-bulle — sert surtout à DIRE pourquoi une option est désactivée. */
    title?: string;
}

interface SegmentedControlProps<T extends string> {
    options: SegmentedOption<T>[];
    value: T;
    onChange: (value: T) => void;
    /** Obligatoire : le groupe n'a pas d'intitulé visible, un lecteur d'écran doit le nommer. */
    ariaLabel: string;
    size?: 'sm' | 'default';
    className?: string;
}

/**
 * Sélecteur segmenté — le motif « pilules dans un cadre » de la carte d'accueil.
 *
 * Factorisé à la 3ᵉ occurrence (toggle Tableau/Carte, « Je regarde », périmètre d'export) : les
 * copies existantes divergeaient déjà en accessibilité — `aria-pressed` sur l'une, absent sur
 * l'autre, `type="button"` sur aucune des deux (dans un formulaire, un bouton sans type soumet).
 */
export function SegmentedControl<T extends string>({
    options,
    value,
    onChange,
    ariaLabel,
    size = 'default',
    className,
}: SegmentedControlProps<T>) {
    return (
        <div
            role="group"
            aria-label={ariaLabel}
            className={cn(
                'flex items-center rounded-lg border bg-background p-0.5',
                className,
            )}
        >
            {options.map((opt) => {
                const Icon = opt.icon;
                const active = value === opt.id;

                return (
                    <button
                        key={opt.id}
                        type="button"
                        onClick={() => onChange(opt.id)}
                        aria-pressed={active}
                        disabled={opt.disabled}
                        title={opt.title}
                        className={cn(
                            'flex items-center gap-1.5 rounded-md font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                            size === 'sm'
                                ? 'px-2.5 py-1 text-xs'
                                : 'px-3 py-1.5 text-sm',
                            active
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-accent',
                        )}
                    >
                        {Icon && (
                            <Icon
                                className={
                                    size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4'
                                }
                                aria-hidden="true"
                            />
                        )}
                        {opt.label}
                        {opt.count !== null && opt.count !== undefined && (
                            <span className="tabular-nums opacity-70">
                                {opt.count.toLocaleString('fr-FR')}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
