<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use Illuminate\Container\Attributes\Bind;

/**
 * Les deux échanges avec le serveur FTP de l'INPI : le listage d'un dossier et le téléchargement
 * d'un fichier. Séparés du client pour que les tests remplacent le réseau.
 */
#[Bind(TransportCurl::class)]
interface TransportFtp
{
    /**
     * @return string le listage brut du dossier (`LIST`)
     *
     * @throws TransportEnEchec
     */
    public function lister(string $adresse, string $utilisateur, string $motDePasse): string;

    /**
     * Écrit le fichier distant dans `$chemin`, écrasé s'il existe.
     *
     * @throws TransportEnEchec
     */
    public function telecharger(string $adresse, string $utilisateur, string $motDePasse, string $chemin): void;
}
