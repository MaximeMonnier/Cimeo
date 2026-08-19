import '../css/app.css';

import { ErrorBoundary } from '@/components/ErrorBoundary';
import { ToastProvider } from '@/components/ui/toast';
import { ThemeProvider } from '@/hooks/use-theme';
import { createInertiaApp } from '@inertiajs/react';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'Cimeo';

// Appliqué avant le premier rendu pour éviter le flash (FOUC)
function initializeTheme() {
    try {
        const mode = localStorage.getItem('theme') || 'light';
        const colorTheme = localStorage.getItem('color-theme') || 'neutral';
        document.documentElement.classList.toggle('dark', mode === 'dark');
        if (colorTheme !== 'neutral') {
            document.documentElement.setAttribute('data-theme', colorTheme);
        }
    } catch {}
}

initializeTheme();

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name) => {
        const pages = import.meta.glob('./pages/**/*.{tsx,jsx}');

        // Try with .tsx first, then .jsx
        for (const ext of ['.tsx', '.jsx']) {
            const path = `./pages/${name}${ext}`;
            if (pages[path]) {
                return (await pages[path]()) as any;
            }
        }

        throw new Error(`Page not found: ${name}`);
    },
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <StrictMode>
                <ErrorBoundary>
                    <ThemeProvider>
                        {/* Monté à la RACINE, pas dans un layout : une page qui ne passe pas par
                            `app-sidebar-layout` doit pouvoir notifier elle aussi. */}
                        <ToastProvider>
                            <App {...props} />
                        </ToastProvider>
                    </ThemeProvider>
                </ErrorBoundary>
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});
