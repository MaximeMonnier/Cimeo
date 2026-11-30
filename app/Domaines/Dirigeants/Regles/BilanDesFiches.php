<?php

namespace App\Domaines\Dirigeants\Regles;

/**
 * Ce que comptent les tâches qui relisent des fiches au RNE, à côté des fiches traitées et des
 * échecs de `Tache` : un seul décompte et un seul affichage pour les deux tâches.
 */
final class BilanDesFiches
{
    private int $sirenMalForme = 0;

    private int $introuvables = 0;

    private int $pouvoirsIgnores = 0;

    private int $sansOpposition = 0;

    public function sirenMalForme(): void
    {
        $this->sirenMalForme++;
    }

    /**
     * @param  FicheRne|null  $fiche  null : le RNE ignore ce SIREN
     */
    public function lue(?FicheRne $fiche): void
    {
        if ($fiche === null) {
            $this->introuvables++;

            return;
        }

        $this->pouvoirsIgnores += $fiche->pouvoirsIgnores;
        $this->sansOpposition += $fiche->oppositionLue ? 0 : 1;
    }

    /**
     * @return list<string>
     */
    public function lignes(): array
    {
        return [
            "SIREN mal formés : {$this->sirenMalForme}",
            "SIREN introuvables au RNE : {$this->introuvables}",
            "pouvoirs sans nom ignorés : {$this->pouvoirsIgnores}",
            "fiches sans diffusionCommerciale : {$this->sansOpposition}",
        ];
    }
}
