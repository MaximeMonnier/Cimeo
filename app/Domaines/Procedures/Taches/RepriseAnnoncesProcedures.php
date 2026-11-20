<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Regles\NatureJugement;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reprend les annonces de procédure écrites par l'ancien code (H7, #392 ; ADR-012) : colonnes
 * tirées du contenu, puis chaque annonce rendue à l'entreprise de son SIREN, sans copie ni doublon.
 * Deux parcours de toute la table, le second après le premier : il compare des `external_id` déjà
 * recalculés. Une ligne déjà reprise se relit à l'identique et n'est pas réécrite : une relance,
 * après une réparation améliorée, ne change que ce qu'elle répare. Hors de toute chaîne : lancée à
 * la main, à la bascule.
 */
final class RepriseAnnoncesProcedures extends Tache
{
    private const TAILLE_LOT = 1000;

    private const FAMILLES = [
        'Procédures collectives' => 'collective',
        'Ventes et cessions' => 'vente',
        'Modifications diverses' => 'modification',
        'Radiations' => 'radiation',
        'Dépôts des comptes' => 'dpc',
        'Créations' => 'creation',
        'Immatriculations' => 'immatriculation',
        'Procédures de conciliation' => 'conciliation',
        'Procédures de rétablissement professionnel' => 'retablissement_professionnel',
    ];

    private const LONGUEUR_FAMILLE = 20;

    /** Latin-1 accentué, Œ œ Ÿ, tirets et guillemets typographiques (U+2013 à U+2026), €. */
    private const CARACTERES_REPARES = '/^[\x{00A0}-\x{00FF}\x{0152}\x{0153}\x{0178}\x{2013}-\x{2026}\x{20AC}]+$/u';

    private const MOIS = [
        'janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'août' => 8, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11,
        'décembre' => 12, 'decembre' => 12,
    ];

    protected $signature = 'procedures:reprendre-annonces';

    protected $description = 'Reprend les annonces de procédure de l\'ancien code : colonnes tirées du contenu, entreprise de leur SIREN, sans copie ni doublon';

    /** @var array<string, int> */
    private array $comptes = [];

    /** @var list<int> */
    private array $entreprisesSansSiren = [];

    /** @var array<string, true> */
    private array $sirensEnAttente = [];

    protected function executer(): void
    {
        $this->comptes = array_fill_keys(['dates_non_lues', 'encodage_non_repare', 'rendues', 'en_attente', 'copies', 'doublons', 'partagees', 'sans_siren'], 0);
        $this->sirensEnAttente = [];
        $this->entreprisesSansSiren = Company::withTrashed()
            ->where(fn (Builder $requete): Builder => $requete->where('siren', '')->orWhereNull('siren'))
            ->pluck('id')
            ->all();

        $this->parcourirParCle(
            BodaccAnnouncement::query()->whereNotNull('content'),
            self::TAILLE_LOT,
            fn (EloquentCollection $annonces) => DB::transaction(fn () => $annonces->each($this->lireLeContenu(...))),
        );

        $this->parcourirParCle(
            BodaccAnnouncement::query()->select(['id', 'company_id', 'siren', 'external_id', 'content']),
            self::TAILLE_LOT,
            fn (EloquentCollection $annonces) => DB::transaction(fn () => $this->rangerLeLot($annonces)),
        );

        foreach ($this->comptes as $compte => $nombre) {
            $this->line("{$compte} : {$nombre}");
        }
    }

    private function lireLeContenu(BodaccAnnouncement $annonce): void
    {
        $contenu = self::reparerLEncodage((string) $annonce->content);
        $lecture = self::lireContenu($contenu);
        $nature = $lecture['jugement']['nature'] ?? null;
        $complement = $lecture['jugement']['complementJugement'] ?? null;
        $dateEcrite = $lecture['jugement']['date'] ?? null;
        $dateJugement = is_string($dateEcrite) ? self::dateDuJugement($dateEcrite) : null;

        if (is_string($dateEcrite) && $dateEcrite !== '' && $dateJugement === null) {
            $this->comptes['dates_non_lues']++;
        }

        if (str_contains($contenu, 'Ã')) {
            $this->comptes['encodage_non_repare']++;
        }

        $annonce->fill([
            'content' => $contenu,
            'external_id' => md5(($annonce->announcement_type ?? 'Inconnu').($annonce->date?->format('Y-m-d') ?? 'N/A').$contenu),
            'famille_avis' => $lecture['famille'],
            'nature_jugement' => is_string($nature) ? mb_substr($nature, 0, 255) : null,
            'date_jugement' => $dateJugement,
            'complement_jugement' => is_string($complement) ? $complement : null,
            'category' => NatureJugement::effet(is_string($nature) ? $nature : null, is_string($complement) ? $complement : null)->categorie(),
        ]);

        if ($annonce->isDirty()) {
            $annonce->save();
            $this->traite();
        }
    }

    /**
     * Les lignes de même `external_id`, de toute la table, sont lues une fois par lot et tenues à
     * jour à chaque annonce rendue ou supprimée.
     *
     * @param  EloquentCollection<int, BodaccAnnouncement>  $annonces
     */
    private function rangerLeLot(EloquentCollection $annonces): void
    {
        /** @var array<string, array<int, BodaccAnnouncement>> $parExterne */
        $parExterne = [];

        BodaccAnnouncement::query()
            ->whereIn('external_id', $annonces->pluck('external_id')->filter()->unique()->all())
            ->get(['id', 'external_id', 'company_id', 'siren'])
            ->each(function (BodaccAnnouncement $ligne) use (&$parExterne): void {
                $parExterne[$ligne->external_id][$ligne->id] = $ligne;
            });

        $sirens = Company::withTrashed()
            ->whereIn('id', collect($parExterne)->flatten()->pluck('company_id')->merge($annonces->pluck('company_id'))->filter()->unique()->all())
            ->pluck('siren', 'id');
        $sirensLus = $annonces->filter(fn (BodaccAnnouncement $annonce): bool => $this->chezLEntrepriseSansSiren($annonce->company_id))
            ->mapWithKeys(fn (BodaccAnnouncement $annonce): array => [$annonce->id => self::sirenDuContenu((string) $annonce->content)])
            ->filter();
        $entreprises = Company::withTrashed()->whereIn('siren', $sirensLus->unique()->all())->pluck('id', 'siren');

        foreach ($annonces as $annonce) {
            $memes = collect($parExterne[$annonce->external_id] ?? [])->except($annonce->id);

            $garde = $this->chezLEntrepriseSansSiren($annonce->company_id)
                ? $this->rendre($annonce, $memes, $sirensLus->get($annonce->id), $entreprises, $sirens)
                : $this->garder($annonce, $memes, $sirens);

            if (! $garde) {
                unset($parExterne[$annonce->external_id][$annonce->id]);
                $annonce->delete();

                continue;
            }

            if ($annonce->external_id !== null) {
                $parExterne[$annonce->external_id][$annonce->id] = $annonce;
            }

            $sirenDeLEntreprise = $annonce->company_id !== null ? $sirens->get($annonce->company_id) : null;

            if ($sirenDeLEntreprise !== null && $annonce->siren !== $sirenDeLEntreprise) {
                $annonce->siren = $sirenDeLEntreprise;
            }

            if ($annonce->isDirty()) {
                $annonce->save();
                $this->traite();
            }
        }
    }

    /**
     * @param  Collection<int, BodaccAnnouncement>  $memes
     * @param  Collection<string, int>  $entreprises  par SIREN, complétée des entreprises trouvées
     * @param  Collection<int, string>  $sirens  par entreprise, complétée des entreprises trouvées
     * @return bool faux : l'annonce est à supprimer
     */
    private function rendre(BodaccAnnouncement $annonce, Collection $memes, ?string $siren, Collection $entreprises, Collection $sirens): bool
    {
        if ($memes->contains(fn (BodaccAnnouncement $tenant): bool => ! $this->chezLEntrepriseSansSiren($tenant->company_id))) {
            $this->comptes['copies']++;

            return false;
        }

        try {
            $siren = $siren === null ? null : Rattachement::valider($siren);
        } catch (SirenInvalide) {
            $siren = null;
        }

        if ($siren === null) {
            $this->comptes['sans_siren']++;

            return false;
        }

        $entrepriseId = $entreprises->get($siren) ?? $this->rattacher($siren);
        $annonce->company_id = $entrepriseId;
        $annonce->siren = $siren;
        $this->comptes[$entrepriseId === null ? 'en_attente' : 'rendues']++;

        if ($entrepriseId !== null) {
            $entreprises->put($siren, $entrepriseId);
            $sirens->put($entrepriseId, $siren);
        }

        return true;
    }

    /**
     * Doublon chez le même tenant (entreprise, ou SIREN en attente) : le plus petit `id` reste.
     * Chez plusieurs entreprises réelles : celle du premier SIREN de la personne, sinon la plus ancienne copie.
     *
     * @param  Collection<int, BodaccAnnouncement>  $memes
     * @param  Collection<int, string>  $sirens
     * @return bool faux : l'annonce est à supprimer
     */
    private function garder(BodaccAnnouncement $annonce, Collection $memes, Collection $sirens): bool
    {
        $tenant = fn (BodaccAnnouncement $ligne): string => $ligne->company_id !== null ? "entreprise:{$ligne->company_id}" : "attente:{$ligne->siren}";

        if ($memes->contains(fn (BodaccAnnouncement $autre): bool => $tenant($autre) === $tenant($annonce) && $autre->id < $annonce->id)) {
            $this->comptes['doublons']++;

            return false;
        }

        $ailleurs = $annonce->company_id === null ? collect() : $memes->filter(fn (BodaccAnnouncement $autre): bool => $autre->company_id !== null
            && $autre->company_id !== $annonce->company_id
            && ! $this->chezLEntrepriseSansSiren($autre->company_id));

        if ($ailleurs->isEmpty()) {
            return true;
        }

        $premier = self::sirenDuContenu((string) $annonce->content);

        if ($premier !== null && $sirens->get($annonce->company_id) === $premier) {
            return true;
        }

        $chezLaBonne = $premier !== null && $ailleurs->contains(fn (BodaccAnnouncement $autre): bool => $sirens->get($autre->company_id) === $premier);
        $plusAncienne = $ailleurs->contains(fn (BodaccAnnouncement $autre): bool => $autre->id < $annonce->id);

        if ($chezLaBonne || $plusAncienne) {
            $this->comptes['partagees']++;

            return false;
        }

        return true;
    }

    /**
     * Un SIREN déjà mis en attente par ce passage ne se recherche plus.
     */
    private function rattacher(string $siren): ?int
    {
        if (isset($this->sirensEnAttente[$siren])) {
            return null;
        }

        $entrepriseId = Rattachement::entreprise($siren, 'procedures')?->id;

        if ($entrepriseId === null) {
            $this->sirensEnAttente[$siren] = true;
        }

        return $entrepriseId;
    }

    private function chezLEntrepriseSansSiren(?int $entrepriseId): bool
    {
        return $entrepriseId !== null && in_array($entrepriseId, $this->entreprisesSansSiren, true);
    }

    /**
     * Texte encodé deux fois (« procÃ©dure »), en entier ou par endroits : chaque suite d'au moins
     * deux caractères de U+0080 à U+00FF est relue comme des octets UTF-8, et remplacée seulement
     * si elle en forme de valides et ne donne que ce qu'un double encodage du français produit
     * (`CARACTERES_REPARES`). Un accent juste (« é ») n'est jamais touché, ni une majuscule
     * accentuée suivie d'une espace insécable (« OMAVAÏ ; »), qui forme aussi un UTF-8 valide.
     */
    public static function reparerLEncodage(string $texte): string
    {
        return (string) preg_replace_callback('/[\x{0080}-\x{00FF}]{2,}/u', function (array $suite): string {
            $octets = mb_convert_encoding($suite[0], 'ISO-8859-1', 'UTF-8');

            return mb_check_encoding($octets, 'UTF-8') && preg_match(self::CARACTERES_REPARES, $octets) === 1
                ? $octets
                : $suite[0];
        }, $texte);
    }

    /**
     * Le contenu de l'ancien code : libellés du type et de la famille, puis le jugement et les
     * personnes en JSON, chacun s'il existait, joints par « | ».
     *
     * @return array{famille: string|null, jugement: array<string, mixed>, personnes: array<string, mixed>}
     */
    public static function lireContenu(string $contenu): array
    {
        $morceaux = explode(' | ', $contenu);
        $libelles = [];

        while ($morceaux !== [] && ! str_starts_with(ltrim($morceaux[0]), '{')) {
            $libelles[] = array_shift($morceaux);
        }

        $objets = self::objets(implode(' | ', $morceaux));
        $libelle = count($libelles) >= 2 ? $libelles[1] : ($libelles[0] ?? null);

        return [
            'famille' => $libelle === null ? null : self::famille(trim($libelle)),
            'jugement' => self::premierObjetAvec($objets, 'nature'),
            'personnes' => self::premierObjetAvec($objets, 'personne'),
        ];
    }

    /**
     * @return string|null le premier `numeroIdentification` des personnes, espaces retirés
     */
    public static function sirenDuContenu(string $contenu): ?string
    {
        $personne = self::lireContenu(self::reparerLEncodage($contenu))['personnes']['personne'] ?? null;
        $premiere = is_array($personne) && array_is_list($personne) ? ($personne[0] ?? null) : $personne;
        $numero = is_array($premiere) ? ($premiere['numeroImmatriculation']['numeroIdentification'] ?? null) : null;
        $chiffres = is_string($numero) ? (string) preg_replace('/\s+/', '', $numero) : '';

        return $chiffres === '' ? null : $chiffres;
    }

    /**
     * « 2026-05-26 », ou en toutes lettres (« 2 décembre 2015 », « 1er juin 2016 ») ; sinon null.
     */
    public static function dateDuJugement(string $date): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $iso) === 1) {
            return checkdate((int) $iso[2], (int) $iso[3], (int) $iso[1]) ? $date : null;
        }

        if (preg_match('/^(\d{1,2})(?:er)?\s+(\p{L}+)\s+(\d{4})$/u', trim($date), $lettres) !== 1) {
            return null;
        }

        $mois = self::MOIS[mb_strtolower($lettres[2])] ?? null;

        return $mois !== null && checkdate($mois, (int) $lettres[1], (int) $lettres[3])
            ? sprintf('%04d-%02d-%02d', (int) $lettres[3], $mois, (int) $lettres[1])
            : null;
    }

    private static function famille(string $libelle): string
    {
        return mb_substr(self::FAMILLES[$libelle] ?? mb_strtolower($libelle), 0, self::LONGUEUR_FAMILLE);
    }

    /**
     * Le texte d'un JSON peut contenir « | » : on cherche la coupure qui donne deux objets.
     *
     * @return list<array<string, mixed>>
     */
    private static function objets(string $reste): array
    {
        if ($reste === '') {
            return [];
        }

        $entier = json_decode($reste, true);

        if (is_array($entier)) {
            return [$entier];
        }

        $position = -1;

        while (($position = strpos($reste, ' | ', $position + 1)) !== false) {
            $gauche = json_decode(substr($reste, 0, $position), true);
            $droite = json_decode(substr($reste, $position + 3), true);

            if (is_array($gauche) && is_array($droite)) {
                return [$gauche, $droite];
            }
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $objets
     * @return array<string, mixed>
     */
    private static function premierObjetAvec(array $objets, string $cle): array
    {
        foreach ($objets as $objet) {
            if (array_key_exists($cle, $objet)) {
                return $objet;
            }
        }

        return [];
    }
}
