import { clsx, type ClassValue } from "clsx"
import { twMerge } from "tailwind-merge"

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

export type ScoreLevel = 'excellent' | 'good' | 'medium' | 'low';

export const LEVEL_COLORS: Record<ScoreLevel, string> = {
    excellent: 'bg-green-100 text-green-800 border-green-200',
    good: 'bg-blue-100 text-blue-800 border-blue-200',
    medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
    low: 'bg-red-100 text-red-800 border-red-200',
};

export function getLevelBadgeClass(level: string): string {
    return LEVEL_COLORS[level as ScoreLevel] ?? LEVEL_COLORS.medium;
}
