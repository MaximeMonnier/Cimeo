<?php

namespace App\Http\Controllers\ModuleEntreprisesActives;

use App\Http\Controllers\Controller;
use App\Http\Requests\EntreprisesActivesRequest;
use App\Repository\CompanyRepository;
use App\Repository\SireneRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Module « Entreprises actives » — page unique.
 *
 * Affiche le marché actif tel que l'INSEE le publie : les entreprises en activité
 * (sociétés, entrepreneurs individuels et sociétés civiles, ADR-013), chargées du
 * fichier mensuel SIRENE. Volontairement SANS scoring, sans
 * signal de détection et sans code couleur — ce module ne qualifie rien, il
 * donne à voir.
 *
 * Toutes les données arrivent en props Inertia (ADR-001) ; les changements de
 * filtre passent par `router.visit()` avec `only: [...]` côté front.
 */
class EntreprisesActivesController extends Controller
{
    /**
     * Clés de filtre que le paramètre `back` de la fiche a le droit de rejouer.
     *
     * ⚠️ Miroir exact des règles d'`EntreprisesActivesRequest` : c'est ce qui empêche la fiche
     * de renvoyer vers n'importe quoi (§`backUrl()`).
     */
    private const BACK_KEYS = [
        'search', 'page', 'per_page', 'sort_by', 'sort_dir', 'famille', 'departement',
        'naf', 'categorie_entreprise', 'effectif_min', 'effectif_max', 'creee_apres',
    ];

    public function __construct(
        private SireneRepository $repository,
        private CompanyRepository $companyRepository,
    ) {}

    public function index(EntreprisesActivesRequest $request): Response
    {
        $filters = $request->filters();

        return Inertia::render('ModuleEntreprisesActives/Index', [
            'entreprises' => $this->repository->getEntreprisesActives(
                $filters,
                (int) $request->input('per_page', 25),
                (int) $request->input('page', 1),
            ),
            'filters' => $filters,
            'familles' => $this->repository->getDistinctFamilles(),
            'departements' => $this->repository->getDistinctDepartements(),
            'derniere_maj' => $this->repository->getDerniereMiseAJour(),
        ]);
    }

    /**
     * Fiche de détail d'une entreprise active.
     *
     * Deux lectures seulement, toutes deux sur clé unique/indexée : l'identité SIRENE
     * (`getEntrepriseActive`) et la présence de ce SIREN dans les modules qui qualifient
     * (`getPlatformPresence`). Aucun cache — les deux sont sous la milliseconde.
     *
     * ⚠️ La prop `presence` ne porte que des booléens et un nom : la fiche signale qu'une
     * qualification existe ailleurs et y renvoie, elle ne la reproduit pas. Ne pas y ajouter
     * de score, de niveau ni de couleur de santé — ce module ne qualifie rien.
     */
    public function show(Request $request, string $siren): Response
    {
        $entreprise = $this->repository->getEntrepriseActive($siren);

        if (! $entreprise) {
            abort(404);
        }

        return Inertia::render('ModuleEntreprisesActives/Detail', [
            'entreprise' => $entreprise,
            'presence' => $this->companyRepository->getPlatformPresence($siren),
            'back_url' => $this->backUrl($request->query('back')),
        ]);
    }

    /**
     * Reconstruit l'URL de retour vers la liste, filtres/tri/page compris.
     *
     * La fiche reçoit l'état de la liste dans `?back=<query string>` plutôt que de s'en remettre
     * à l'historique du navigateur : ainsi le retour marche aussi sur un lien partagé, un onglet
     * ouvert par Ctrl+clic ou un simple rechargement.
     *
     * ⚠️ La valeur reçue n'est JAMAIS réutilisée telle quelle. On n'en garde que les clés connues
     * (`BACK_KEYS`) et on reconstruit l'URL avec `route()`, qui ne peut désigner que notre propre
     * liste — une chaîne arbitraire deviendrait sinon une redirection ouverte. Les valeurs non
     * scalaires (tableaux imbriqués) sont écartées.
     */
    private function backUrl(?string $raw): string
    {
        if (! $raw) {
            return route('entreprises-actives.index');
        }

        parse_str($raw, $params);

        $safe = [];
        foreach (self::BACK_KEYS as $key) {
            if (! array_key_exists($key, $params)) {
                continue;
            }

            $value = $params[$key];

            if (is_scalar($value)) {
                $safe[$key] = (string) $value;
            } elseif (is_array($value)) {
                $flat = array_values(array_filter($value, 'is_scalar'));
                if ($flat) {
                    $safe[$key] = array_map('strval', $flat);
                }
            }
        }

        return route('entreprises-actives.index', $safe);
    }
}
