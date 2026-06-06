import type { ScoreLevel } from '@/types';
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export const LEVEL_COLORS: Record<ScoreLevel, string> = {
    excellent: 'bg-green-100 text-green-800 border-green-200',
    good: 'bg-blue-100 text-blue-800 border-blue-200',
    medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
    low: 'bg-red-100 text-red-800 border-red-200',
};

export function getLevelBadgeClass(level: string): string {
    return LEVEL_COLORS[level as ScoreLevel] ?? LEVEL_COLORS.medium;
}

/** Date courte fr (YYYY-MM-DD → JJ/MM/AAAA), tolérante aux valeurs invalides/nulles. */
export function formatDateShort(d?: string | null): string | null {
    if (!d) return null;
    const t = Date.parse(d);
    return Number.isNaN(t) ? null : new Date(t).toLocaleDateString('fr-FR');
}

/**
 * Formate un montant en euros, en notation compacte lisible :
 *   1 250 000 → « 1,3 M€ » · 450 000 → « 450 k€ » · 8 500 → « 8 500 € ».
 * Retourne null pour les valeurs nulles/non finies (laisse l'appelant afficher « — »).
 */
export function formatEuro(value: number | null | undefined): string | null {
    if (value == null || !Number.isFinite(value)) return null;
    const abs = Math.abs(value);
    if (abs >= 1_000_000) {
        return `${(value / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M€`;
    }
    if (abs >= 1_000) {
        return `${Math.round(value / 1_000).toLocaleString('fr-FR')} k€`;
    }
    return `${Math.round(value).toLocaleString('fr-FR')} €`;
}
