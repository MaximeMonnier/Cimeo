import { router, useForm } from '@inertiajs/react';
import {
    BookmarkPlus,
    Check,
    ChevronDown,
    Pencil,
    Settings2,
    Star,
    Trash2,
    X,
} from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { route } from 'ziggy-js';

import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { cn, formatDateShort } from '@/lib/utils';
import type { SavedSearch } from '@/types';

/**
 * Enregistrer / rejouer / gérer les recherches filtrées de la carte d'accueil (`/`).
 *
 * ⚠️ Ce composant ne connaît AUCUN filtre. Il reçoit la query string courante et la rejoue
 * telle quelle : ajouter un 6ᵉ filtre à `Carte.tsx` ne le touche pas. C'est la raison pour
 * laquelle l'état des filtres doit d'abord être lisible depuis l'URL — sans ça, il faudrait
 * lui passer les 10 critères un par un et les maintenir en double.
 *
 * ⚠️ Écritures via `router`/`useForm`, jamais `fetch` (ADR-001, `PATTERNS.md §5`) : le
 * backend répond par un `back()` et la prop `savedSearches` est rafraîchie par la réponse.
 * Effet de bord utile : Inertia porte le CSRF, il n'y a pas de 419 à gérer ici.
 *
 * ⚠️ **Renommer et supprimer vivent dans un PANNEAU, pas dans le menu déroulant.** Deux
 * raisons : un `menuitem` ne doit pas contenir de boutons imbriqués (le clavier ne sait plus
 * quoi cibler), et une suppression définitive n'a pas sa place derrière un survol. Le menu
 * ne fait qu'appliquer ; le panneau gère.
 */

interface Props {
    /** Recherches du visiteur, servies par `CarteController` (prop `savedSearches`). */
    searches: SavedSearch[];
    /** Query string des filtres courants, sans le `?` (ex. `familles[]=Restauration&age_min=60`). */
    currentQuery: string;
    /**
     * Y a-t-il au moins un filtre actif ? Enregistrer « aucun filtre » ne produirait qu'un
     * raccourci vers la page d'accueil telle qu'elle s'ouvre déjà.
     */
    hasActiveFilters: boolean;
    /** Nom pré-rempli, dérivé des filtres actifs par la page (elle seule connaît les libellés). */
    suggestedName: string;
    className?: string;
}

/** Rejoue une recherche : `route('home')` + sa query string. Jamais une URL stockée telle quelle. */
function urlFor(query: string): string {
    const base = route('home');

    return query ? `${base}?${query}` : base;
}

/**
 * Comparaison de noms alignée sur celle de MySQL.
 *
 * ⚠️ La colonne est en `utf8mb4_unicode_ci` : `updateOrCreate` sur `(session_id, name)` y est
 * INSENSIBLE À LA CASSE. Enregistrer « Restauration » quand « restauration » existe déjà met
 * à jour cette ligne au lieu d'en créer une — l'avertissement doit donc l'être aussi, sinon il
 * ne préviendrait pas du cas le plus courant.
 */
const sameName = (a: string, b: string) =>
    a.trim().toLocaleLowerCase('fr') === b.trim().toLocaleLowerCase('fr');

export default function SavedSearches({
    searches,
    currentQuery,
    hasActiveFilters,
    suggestedName,
    className,
}: Props) {
    const [naming, setNaming] = useState(false);
    const [managing, setManaging] = useState(false);
    /** Recherche en cours de renommage (id), et son nom en cours de saisie. */
    const [editing, setEditing] = useState<{ id: number; name: string } | null>(
        null,
    );
    /** Suppression en deux temps : un clic arme, le second confirme. */
    const [confirmingDelete, setConfirmingDelete] = useState<number | null>(
        null,
    );
    const [rowError, setRowError] = useState<string | null>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    const form = useForm({ name: '', query: '' });

    /** Le nom saisi écrasera-t-il une recherche existante ? */
    const overwrites =
        form.data.name.trim() !== '' &&
        searches.some((s) => sameName(s.name, form.data.name));

    const openForm = () => {
        // Le nom suggéré est calculé ICI, pas pendant le rendu : la page dérive son libellé
        // des filtres actifs, et rien n'oblige à le recalculer à chaque frappe du tableau.
        form.clearErrors();
        form.setData({ name: suggestedName, query: currentQuery });
        setNaming(true);
        // Le champ n'existe pas encore au moment du clic — il est monté au rendu suivant.
        requestAnimationFrame(() => inputRef.current?.select());
    };

    const closeForm = () => {
        setNaming(false);
        form.reset();
        form.clearErrors();
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        // Relu au moment de l'envoi : les filtres ont pu changer pendant que le champ était ouvert.
        form.transform((data) => ({ ...data, query: currentQuery }));
        form.post(route('saved-searches.store'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: closeForm,
        });
    };

    const apply = (search: SavedSearch) => {
        // Visite pleine (pas de `preserveState`) : la page se remonte et relit ses filtres
        // depuis l'URL. C'est ce qui évite de propager 10 setters depuis ce composant.
        router.visit(urlFor(search.query));
    };

    const rename = (e: FormEvent) => {
        e.preventDefault();
        if (!editing || editing.name.trim() === '') return;

        setRowError(null);
        router.patch(
            route('saved-searches.update', editing.id),
            { name: editing.name.trim() },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setEditing(null),
                onError: (errors) =>
                    setRowError(
                        errors.name ?? 'Ce nom n’a pas pu être enregistré.',
                    ),
            },
        );
    };

    const remove = (id: number) => {
        setRowError(null);
        router.delete(route('saved-searches.destroy', id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setConfirmingDelete(null),
        });
    };

    return (
        <div className={cn('flex flex-col gap-2', className)}>
            <div className="flex flex-wrap items-center gap-2">
                {naming ? (
                    <form onSubmit={submit} className="flex items-start gap-2">
                        <div className="flex flex-col">
                            <Input
                                ref={inputRef}
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                onKeyDown={(e) =>
                                    e.key === 'Escape' && closeForm()
                                }
                                maxLength={60}
                                placeholder="Nom de la recherche"
                                aria-label="Nom de la recherche"
                                aria-invalid={!!form.errors.name}
                                className="h-9 w-56"
                            />
                            {form.errors.name && (
                                <p className="mt-1 text-xs text-destructive">
                                    {form.errors.name}
                                </p>
                            )}
                            {/* Prévenir AVANT l'envoi : le backend met à jour silencieusement
                                une recherche du même nom (updateOrCreate). */}
                            {!form.errors.name && overwrites && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Une recherche porte déjà ce nom — elle sera
                                    remplacée.
                                </p>
                            )}
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.data.name.trim()}
                        >
                            {form.processing
                                ? 'Enregistrement…'
                                : overwrites
                                  ? 'Remplacer'
                                  : 'Enregistrer'}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={closeForm}
                        >
                            Annuler
                        </Button>
                    </form>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={openForm}
                        disabled={!hasActiveFilters}
                        title={
                            hasActiveFilters
                                ? undefined
                                : 'Posez au moins un filtre pour enregistrer une recherche'
                        }
                    >
                        <BookmarkPlus aria-hidden="true" />
                        Enregistrer cette recherche
                    </Button>
                )}

                {searches.length > 0 && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button type="button" size="sm" variant="outline">
                                <Star aria-hidden="true" />
                                Mes recherches ({searches.length})
                                <ChevronDown aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-72">
                            <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                                Rejouer une recherche enregistrée
                            </DropdownMenuLabel>
                            {searches.map((search) => (
                                <DropdownMenuItem
                                    key={search.id}
                                    onSelect={() => apply(search)}
                                    className="flex-col items-start gap-0"
                                >
                                    <span className="w-full truncate">
                                        {search.name}
                                    </span>
                                    {formatDateShort(search.updated_at) && (
                                        <span className="text-xs text-muted-foreground">
                                            Modifiée le{' '}
                                            {formatDateShort(search.updated_at)}
                                        </span>
                                    )}
                                </DropdownMenuItem>
                            ))}
                            <DropdownMenuSeparator />
                            {/* Ouvre le panneau ci-dessous — ne navigue nulle part. */}
                            <DropdownMenuItem
                                onSelect={() => setManaging((v) => !v)}
                            >
                                <Settings2 aria-hidden="true" />
                                {managing
                                    ? 'Masquer la gestion'
                                    : 'Gérer mes recherches'}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>

            {/* ── Panneau de gestion ──────────────────────────────────────── */}
            {managing && searches.length > 0 && (
                <div className="rounded-md border bg-card p-2">
                    <div className="flex items-center justify-between px-1 pb-1">
                        <p className="text-xs font-medium text-muted-foreground">
                            Renommer ou supprimer une recherche
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setManaging(false);
                                setEditing(null);
                                setConfirmingDelete(null);
                                setRowError(null);
                            }}
                        >
                            Fermer
                        </Button>
                    </div>

                    {rowError && (
                        <p className="px-1 pb-1 text-xs text-destructive">
                            {rowError}
                        </p>
                    )}

                    <ul className="divide-y">
                        {searches.map((search) => (
                            <li
                                key={search.id}
                                className="flex flex-wrap items-center gap-2 py-1.5"
                            >
                                {editing?.id === search.id ? (
                                    <form
                                        onSubmit={rename}
                                        className="flex flex-1 items-center gap-2"
                                    >
                                        <Input
                                            autoFocus
                                            value={editing.name}
                                            onChange={(e) =>
                                                setEditing({
                                                    id: search.id,
                                                    name: e.target.value,
                                                })
                                            }
                                            onKeyDown={(e) =>
                                                e.key === 'Escape' &&
                                                setEditing(null)
                                            }
                                            maxLength={60}
                                            aria-label={`Nouveau nom de « ${search.name} »`}
                                            className="h-8 flex-1"
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="ghost"
                                            disabled={!editing.name.trim()}
                                            aria-label="Valider le nouveau nom"
                                        >
                                            <Check aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setEditing(null)}
                                            aria-label="Annuler le renommage"
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    </form>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => apply(search)}
                                            className="flex-1 truncate text-left text-sm underline-offset-4 hover:underline"
                                        >
                                            {search.name}
                                        </button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setEditing({
                                                    id: search.id,
                                                    name: search.name,
                                                })
                                            }
                                            aria-label={`Renommer « ${search.name} »`}
                                        >
                                            <Pencil aria-hidden="true" />
                                        </Button>
                                        {/* Deux temps : un clic arme, le second confirme.
                                            La suppression est définitive. */}
                                        {confirmingDelete === search.id ? (
                                            <>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        remove(search.id)
                                                    }
                                                >
                                                    Confirmer
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setConfirmingDelete(
                                                            null,
                                                        )
                                                    }
                                                >
                                                    Annuler
                                                </Button>
                                            </>
                                        ) : (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    setConfirmingDelete(
                                                        search.id,
                                                    )
                                                }
                                                aria-label={`Supprimer « ${search.name} »`}
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        )}
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
