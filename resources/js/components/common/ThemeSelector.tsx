import { type ColorTheme, useTheme } from '@/hooks/use-theme';
import { Moon, Sun } from 'lucide-react';

interface ThemeOption {
    id: ColorTheme;
    label: string;
    light: string;
    dark: string;
}

const THEMES: ThemeOption[] = [
    { id: 'neutral', label: 'Neutre',  light: '#6b7280', dark: '#9ca3af' },
    { id: 'ocean',   label: 'Océan',   light: '#3b82f6', dark: '#60a5fa' },
    { id: 'forest',  label: 'Forêt',   light: '#22c55e', dark: '#4ade80' },
    { id: 'violet',  label: 'Violet',  light: '#8b5cf6', dark: '#a78bfa' },
    { id: 'sunrise', label: 'Aurore',  light: '#f97316', dark: '#fb923c' },
    { id: 'rose',    label: 'Rose',    light: '#f43f5e', dark: '#fb7185' },
];

export function ThemeSelector() {
    const { colorTheme, mode, setColorTheme, toggleMode } = useTheme();

    return (
        <div className="flex items-center justify-between gap-2 px-1">
            {/* Swatches couleur */}
            <div className="flex items-center gap-1.5">
                {THEMES.map((theme) => {
                    const isActive = colorTheme === theme.id;
                    const swatchColor = mode === 'dark' ? theme.dark : theme.light;
                    return (
                        <button
                            key={theme.id}
                            onClick={() => setColorTheme(theme.id)}
                            title={theme.label}
                            className={`h-5 w-5 cursor-pointer rounded-full transition-all duration-150 ${
                                isActive
                                    ? 'scale-110 ring-2 ring-offset-2 ring-offset-sidebar ring-foreground/40'
                                    : 'opacity-60 hover:opacity-100 hover:scale-105'
                            }`}
                            style={{ backgroundColor: swatchColor }}
                        />
                    );
                })}
            </div>

            {/* Toggle dark/light */}
            <button
                onClick={toggleMode}
                title={mode === 'dark' ? 'Passer en mode clair' : 'Passer en mode sombre'}
                className="flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
            >
                {mode === 'dark' ? (
                    <Sun className="h-4 w-4" />
                ) : (
                    <Moon className="h-4 w-4" />
                )}
            </button>
        </div>
    );
}
