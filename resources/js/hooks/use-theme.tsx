import { createContext, ReactNode, useContext, useEffect, useState } from 'react';

export type ColorTheme = 'neutral' | 'ocean' | 'forest' | 'violet' | 'sunrise' | 'rose';
export type ThemeMode = 'light' | 'dark';

interface ThemeContextValue {
    colorTheme: ColorTheme;
    mode: ThemeMode;
    setColorTheme: (theme: ColorTheme) => void;
    setMode: (mode: ThemeMode) => void;
    toggleMode: () => void;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);

function applyTheme(mode: ThemeMode, colorTheme: ColorTheme) {
    const root = document.documentElement;
    root.classList.toggle('dark', mode === 'dark');
    if (colorTheme === 'neutral') {
        root.removeAttribute('data-theme');
    } else {
        root.setAttribute('data-theme', colorTheme);
    }
}

export function ThemeProvider({ children }: { children: ReactNode }) {
    const [colorTheme, setColorThemeState] = useState<ColorTheme>(() => {
        try {
            return (localStorage.getItem('color-theme') as ColorTheme) || 'neutral';
        } catch {
            return 'neutral';
        }
    });

    const [mode, setModeState] = useState<ThemeMode>(() => {
        try {
            return (localStorage.getItem('theme') as ThemeMode) || 'light';
        } catch {
            return 'light';
        }
    });

    useEffect(() => {
        applyTheme(mode, colorTheme);
    }, [mode, colorTheme]);

    const setColorTheme = (theme: ColorTheme) => {
        setColorThemeState(theme);
        try {
            localStorage.setItem('color-theme', theme);
        } catch {}
    };

    const setMode = (m: ThemeMode) => {
        setModeState(m);
        try {
            localStorage.setItem('theme', m);
        } catch {}
    };

    const toggleMode = () => setMode(mode === 'light' ? 'dark' : 'light');

    return (
        <ThemeContext.Provider value={{ colorTheme, mode, setColorTheme, setMode, toggleMode }}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useTheme(): ThemeContextValue {
    const ctx = useContext(ThemeContext);
    if (!ctx) throw new Error('useTheme must be used inside ThemeProvider');
    return ctx;
}
