/**
 * Déclaration globale pour la fonction `route()` de Ziggy (Laravel).
 * Ziggy l'injecte en global via app.blade.php — cette déclaration
 * permet à TypeScript de la reconnaître sans import explicite.
 */
import type { Router } from 'ziggy-js';

declare global {
    function route(): Router;
    function route(name: string, params?: Record<string, unknown> | unknown, absolute?: boolean): string;
}
