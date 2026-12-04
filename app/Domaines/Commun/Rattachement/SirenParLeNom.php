<?php

namespace App\Domaines\Commun\Rattachement;

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Regles\NomEntreprise;

/**
 * Trouve le SIREN d'une entreprise nommée dans une annonce ou un article, qui n'en porte pas
 * (ADR-017) : le stock SIRENE au code postal d'abord, puis la Recherche d'entreprises. Un seul
 * candidat dont un nom normalisé égale le nom cherché rattache ; deux ou plus, aucun rattachement.
 */
final class SirenParLeNom
{
    public const PAR_STOCK = 'stock_nom_code_postal';

    public const PAR_RECHERCHE = 'recherche_nom';

    public const CONFIANCE_STOCK = 90;

    public const CONFIANCE_RECHERCHE = 70;

    /** Résultats de la Recherche d'entreprises lus : le candidat se cherche parmi les plus pertinents. */
    private const RESULTATS = 5;

    /** Clé du département de la Corse dans les cartes (`Departement::CODES`) : la Recherche d'entreprises ne la connaît pas (2A, 2B). */
    private const CORSE = '20';

    public function __construct(private readonly Porte $porte) {}

    /**
     * @param  ?string  $departement  clé des cartes (`Departement::CODES`), ou null
     * @return array{siren: string, methode: string, confiance: int}|null null : aucun candidat, plusieurs, ou demande refusée
     *
     * @throws EchecAppelExterne panne du service : à l'appelant de s'arrêter (règle 5 de l'ADR-010)
     */
    public function chercher(string $nom, ?string $codePostal, ?string $departement): ?array
    {
        if (NomEntreprise::nom($nom) === '') {
            return null;
        }

        if ($codePostal !== null) {
            $auStock = NomEntreprise::sirens($nom, StockAuCodePostal::candidats($codePostal));

            if ($auStock !== []) {
                return count($auStock) === 1
                    ? ['siren' => $auStock[0], 'methode' => self::PAR_STOCK, 'confiance' => self::CONFIANCE_STOCK]
                    : null;
            }
        }

        $siren = $this->parLaRecherche($nom, $departement);

        return $siren === null ? null : ['siren' => $siren, 'methode' => self::PAR_RECHERCHE, 'confiance' => self::CONFIANCE_RECHERCHE];
    }

    /**
     * @throws EchecAppelExterne
     */
    private function parLaRecherche(string $nom, ?string $departement): ?string
    {
        try {
            $resultats = ChercherEntreprises::resultats($this->porte, $nom, self::RESULTATS, $departement === self::CORSE ? null : $departement);
        } catch (EchecAppelExterne $echec) {
            // Un refus de la demande (4xx) ne dit rien du service : pas de candidat, la recherche suivante continue.
            if ($echec->statut !== null && $echec->statut >= 400 && $echec->statut < 500 && ! $echec->estUnePanne()) {
                return null;
            }

            throw $echec;
        }

        return NomEntreprise::sirenUnique($nom, array_map(
            fn (array $resultat): array => [
                'siren' => (string) $resultat['siren'],
                'noms' => [
                    self::texte($resultat['nom_raison_sociale'] ?? null),
                    self::texte($resultat['nom_complet'] ?? null),
                    self::texte($resultat['sigle'] ?? null),
                ],
            ],
            array_filter($resultats, fn (array $resultat): bool => preg_match('/^\d{9}$/', (string) ($resultat['siren'] ?? '')) === 1),
        ));
    }

    private static function texte(mixed $valeur): ?string
    {
        return is_string($valeur) ? $valeur : null;
    }
}
