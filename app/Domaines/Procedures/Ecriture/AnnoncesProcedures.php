<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Domaines\Procedures\Regles\NatureJugement;
use App\Models\BodaccAnnouncement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Seul code du domaine qui écrit les colonnes de `bodacc_announcements` (règle 1 de l'ADR-010),
 * hors de la reprise unique de la bascule (`Taches/RepriseAnnoncesProcedures`).
 */
final class AnnoncesProcedures
{
    public const ECRITE = 'ecrite';

    public const SANS_SIREN = 'sans_siren';

    /**
     * @param  array<string, mixed>  $champs  les champs d'une annonce de la famille `collective`
     * @return self::ECRITE|self::SANS_SIREN
     *
     * @throws SirenInvalide
     */
    public static function ecrire(array $champs): string
    {
        $siren = LectureAnnonce::siren($champs);

        if ($siren === null) {
            return self::SANS_SIREN;
        }

        $entrepriseId = Rattachement::entreprise($siren, 'procedures')?->id;
        $procedure = LectureAnnonce::procedure($champs);

        $ligne = BodaccAnnouncement::query()
            ->where('external_id', $procedure['external_id'])
            ->where(function (Builder $requete) use ($entrepriseId, $siren): void {
                $requete->where(fn (Builder $enAttente): Builder => $enAttente->whereNull('company_id')->where('siren', $siren))
                    ->when($entrepriseId !== null, fn (Builder $suite): Builder => $suite->orWhere('company_id', $entrepriseId));
            })
            ->orderBy('id')
            ->first() ?? new BodaccAnnouncement;

        $effet = NatureJugement::effet($procedure['nature_jugement'], $procedure['complement_jugement']);

        $ligne->fill($procedure + ['siren' => $siren, 'company_id' => $entrepriseId, 'category' => $effet->categorie()])->save();

        return self::ECRITE;
    }

    /**
     * @return int le nombre d'annonces rendues à l'entreprise
     */
    public static function rattacher(string $siren, int $entrepriseId): int
    {
        return BodaccAnnouncement::query()
            ->where('siren', $siren)
            ->whereNull('company_id')
            ->update(['company_id' => $entrepriseId, 'updated_at' => Date::now()]);
    }
}
