import { cn } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';
import { useId } from 'react';
import Select from 'react-select';
import CreatableSelect from 'react-select/creatable';

/**
 * Filtres à liste déroulante cherchable — habillage `react-select` unique du projet.
 *
 * ⚠️ Pourquoi `react-select` et pas le `Select` de Shadcn (`components/ui/select.tsx`) : ces filtres
 * ont besoin de **recherche à la frappe** et de **multi-sélection**, que la primitive Radix ne
 * fournit pas. Le `ui/select` reste le bon choix pour un choix simple et court.
 *
 * ⚠️ Ce fichier existe pour supprimer une duplication réelle : l'objet de style était **recopié
 * trois fois** — `Carte.tsx` et `ModuleEntreprisesActives/Index.tsx` (identiques au caractère près)
 * et `FiltersPanel.tsx` (divergent : 40 px au lieu de 38, pas de `backgroundColor`, `menu` z-index
 * 100 au lieu d'un portail, et **recréé à chaque rendu** car déclaré dans le corps du composant).
 * Ne pas réintroduire de `styles={...}` local : passer par ces composants.
 */

/** Option d'un filtre — `value` part au backend, `label` s'affiche. */
export type FilterOption = { value: string; label: string };

/**
 * Style aligné sur le thème (tokens OKLch de `app.css`, donc suit le mode sombre).
 *
 * ⚠️ Constante de module, pas une valeur recalculée dans le composant : react-select compare ses
 * props par identité — un objet recréé à chaque rendu lui fait refaire son travail de style pour
 * rien (c'est ce que faisait `FiltersPanel`).
 */
const RS_STYLES = {
    control: (base: object) => ({
        ...base,
        minHeight: '38px',
        backgroundColor: 'hsl(var(--background))',
        borderColor: 'hsl(var(--input))',
        '&:hover': { borderColor: 'hsl(var(--input))' },
    }),
    menuPortal: (base: object) => ({ ...base, zIndex: 9999 }),
};

/**
 * Menu rendu dans `document.body`.
 *
 * ⚠️ Indispensable sur la carte d'accueil : sans portail, le menu est rogné par le conteneur de la
 * carte Leaflet. Généralisé ici — un menu qui déborde de son parent est un risque partout, et
 * `FiltersPanel` s'en remettait à un `z-index: 100` qui ne protège pas d'un `overflow: hidden`.
 *
 * ⚠️ Garde SSR : `document` n'existe pas au rendu serveur.
 */
const RS_PORTAL = typeof document !== 'undefined' ? document.body : undefined;

/** Props communes aux deux variantes. */
type BaseProps = {
    /** Libellé au-dessus du champ. Omis → le champ est rendu seul (l'appelant gère son label). */
    label?: string;
    /** Icône `lucide-react` accolée au libellé. Sans effet si `label` est absent. */
    icon?: LucideIcon;
    placeholder?: string;
    /** Message quand la recherche ne ramène rien — à formuler dans le vocabulaire du filtre. */
    emptyMessage?: string;
    disabled?: boolean;
    /** Classe du conteneur (largeur, colonne de grille, marge…). */
    className?: string;
};

/**
 * Le libellé est associé au champ par `htmlFor`/`inputId` — sans quoi cliquer dessus ne fait rien
 * et un lecteur d'écran annonce un champ anonyme. Aucun des trois appelants ne le faisait.
 */
function FilterLabel({
    id,
    label,
    icon: Icon,
}: {
    id: string;
    label: string;
    icon?: LucideIcon;
}) {
    return (
        <label
            htmlFor={id}
            className="mb-1 flex items-center gap-1.5 text-xs font-semibold text-foreground"
        >
            {Icon && <Icon className="h-3.5 w-3.5" aria-hidden="true" />}{' '}
            {label}
        </label>
    );
}

/**
 * Filtre à choix unique. Générique sur l'option : les tranches (effectifs, âge) portent leurs bornes
 * (`{value, label, min, max}`) et le composant les rend telles quelles à `onChange`, sans cast côté
 * appelant.
 */
export function FilterSelect<T extends FilterOption>({
    options,
    value,
    onChange,
    label,
    icon,
    placeholder,
    emptyMessage = 'Aucun résultat',
    disabled,
    className,
}: BaseProps & {
    options: T[];
    value: T | null;
    /** `null` = filtre effacé (le champ est toujours effaçable). */
    onChange: (option: T | null) => void;
}) {
    const id = useId();

    return (
        <div className={cn(className)}>
            {label && <FilterLabel id={id} label={label} icon={icon} />}
            <Select
                inputId={id}
                isClearable
                isDisabled={disabled}
                options={options}
                value={value}
                onChange={(opt) => onChange(opt ?? null)}
                placeholder={placeholder}
                noOptionsMessage={() => emptyMessage}
                classNamePrefix="react-select"
                styles={RS_STYLES}
                menuPortalTarget={RS_PORTAL}
            />
        </div>
    );
}

/**
 * Filtre multi-sélection. L'état exposé est une **liste de `value`**, pas d'options : toutes les
 * pages stockaient déjà des `string[]` et refaisaient le même aller-retour
 * (`options.filter(o => sel.includes(o.value))` en entrée, `opts.map(o => o.value)` en sortie).
 */
export function FilterMultiSelect({
    options,
    values,
    onChange,
    label,
    icon,
    placeholder,
    emptyMessage = 'Aucun résultat',
    disabled,
    className,
    creatable = false,
    createLabel,
    labelFor,
}: BaseProps & {
    options: FilterOption[];
    values: string[];
    onChange: (values: string[]) => void;
    /** Autorise la saisie d'une valeur hors liste (ex. un code NAF précis : « 62.01Z »). */
    creatable?: boolean;
    /** Libellé de l'entrée « créer » proposée à la frappe. */
    createLabel?: (input: string) => string;
    /**
     * Libellé d'une valeur retenue. Nécessaire avec `creatable` : une valeur saisie librement n'est
     * dans aucune option, donc sans ceci sa puce afficherait le code nu.
     */
    labelFor?: (value: string) => string;
}) {
    const id = useId();

    const byValue = new Map(options.map((o) => [o.value, o.label]));
    const selected = values.map((v) => ({
        value: v,
        label: labelFor?.(v) ?? byValue.get(v) ?? v,
    }));

    const shared = {
        inputId: id,
        isMulti: true as const,
        isDisabled: disabled,
        options,
        value: selected,
        onChange: (opts: readonly FilterOption[]) =>
            onChange(opts.map((o) => o.value.trim())),
        placeholder,
        noOptionsMessage: () => emptyMessage,
        classNamePrefix: 'react-select',
        styles: RS_STYLES,
        menuPortalTarget: RS_PORTAL,
    };

    return (
        <div className={cn(className)}>
            {label && <FilterLabel id={id} label={label} icon={icon} />}
            {creatable ? (
                <CreatableSelect {...shared} formatCreateLabel={createLabel} />
            ) : (
                <Select {...shared} />
            )}
        </div>
    );
}
