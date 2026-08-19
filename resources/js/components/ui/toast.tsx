import { cn } from '@/lib/utils';
import { cva, type VariantProps } from 'class-variance-authority';
import { X } from 'lucide-react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';

/**
 * Notifications transitoires — écrit à la main plutôt qu'installé.
 *
 * ⚠️ Ni Radix ni Headless UI ne fournissent de toast ici : `@radix-ui/react-toast` n'est PAS dans
 * les 16 paquets Radix du projet, et Headless UI n'a pas ce composant. Un toast n'ayant besoin
 * d'aucune primitive (pas de focus à piéger, pas de portail obligatoire), la règle du projet
 * s'applique — un wrapper dans `components/ui/`, pas une dépendance de plus.
 */

const toastVariants = cva(
    'pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border p-4 shadow-lg transition-all',
    {
        variants: {
            variant: {
                default: 'border-border bg-card text-card-foreground',
                destructive:
                    'border-destructive/40 bg-card text-card-foreground dark:border-destructive/60',
            },
        },
        defaultVariants: { variant: 'default' },
    },
);

type ToastVariant = NonNullable<VariantProps<typeof toastVariants>['variant']>;

interface ToastInput {
    title?: string;
    description: string;
    variant?: ToastVariant;
}

interface ToastItem extends ToastInput {
    id: number;
    variant: ToastVariant;
}

/** Un message d'erreur se lit plus lentement qu'une confirmation. */
const DURATION: Record<ToastVariant, number> = {
    default: 5000,
    destructive: 9000,
};

const ToastContext = createContext<((toast: ToastInput) => void) | null>(null);

/**
 * ⚠️ Hors `ToastProvider`, renvoie un no-op au lieu de lever : un bouton d'export ne doit pas
 * faire tomber une page parce que sa notification n'a nulle part où s'afficher.
 */
export function useToast(): (toast: ToastInput) => void {
    return useContext(ToastContext) ?? noop;
}

const noop = () => {};

export function ToastProvider({ children }: { children: ReactNode }) {
    const [toasts, setToasts] = useState<ToastItem[]>([]);
    // ⚠️ Compteur en ref et incrémenté dans le HANDLER : une clé tirée pendant le rendu
    // (`Date.now()`, `Math.random()`) est proscrite côté front du projet.
    const nextId = useRef(0);
    const timers = useRef<number[]>([]);

    const dismiss = useCallback((id: number) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    }, []);

    const push = useCallback(
        (input: ToastInput) => {
            const id = ++nextId.current;
            const variant = input.variant ?? 'default';
            setToasts((prev) => [...prev, { ...input, id, variant }]);
            timers.current.push(
                window.setTimeout(() => dismiss(id), DURATION[variant]),
            );
        },
        [dismiss],
    );

    // Seule synchronisation externe du composant : les minuteries encore en vol au démontage.
    useEffect(
        () => () => {
            timers.current.forEach(window.clearTimeout);
            timers.current = [];
        },
        [],
    );

    return (
        <ToastContext.Provider value={push}>
            {children}
            <div
                // z-index au-dessus de Leaflet (ses contrôles montent à 1000).
                className="pointer-events-none fixed right-4 bottom-4 z-[2000] flex flex-col gap-2"
                role="region"
                aria-label="Notifications"
            >
                {toasts.map((t) => (
                    <div
                        key={t.id}
                        data-slot="toast"
                        className={cn(toastVariants({ variant: t.variant }))}
                        // `alert` interrompt la lecture d'écran, `status` attend une pause :
                        // une erreur qui bloque une action justifie l'interruption, pas une info.
                        role={t.variant === 'destructive' ? 'alert' : 'status'}
                    >
                        <div className="min-w-0 flex-1 space-y-1">
                            {t.title && (
                                <p
                                    className={cn(
                                        'text-sm font-medium',
                                        t.variant === 'destructive' &&
                                            'text-destructive',
                                    )}
                                >
                                    {t.title}
                                </p>
                            )}
                            <p className="text-sm text-muted-foreground">
                                {t.description}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => dismiss(t.id)}
                            aria-label="Fermer la notification"
                            className="rounded-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            <X className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>
        </ToastContext.Provider>
    );
}
