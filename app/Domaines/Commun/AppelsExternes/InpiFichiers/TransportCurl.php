<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use CurlHandle;

/**
 * Le FTP de l'INPI par l'extension curl de PHP (ADR-015, § Fichiers de l'INPI) : FTP seul, sans
 * chiffrement, que le serveur refuse avant l'identification.
 */
final class TransportCurl implements TransportFtp
{
    private const CONNEXION_S = 30;

    /** Un transfert plus lent que 1 Ko/s pendant 2 minutes est tenu pour coupé. */
    private const DEBIT_MIN_OCTETS = 1024;

    private const LENTEUR_MAX_S = 120;

    /** Codes de curl d'un refus du serveur, qu'une relance ne changerait pas. */
    private const REFUS = [
        9, // CURLE_REMOTE_ACCESS_DENIED
        67, // CURLE_LOGIN_DENIED
        78, // CURLE_REMOTE_FILE_NOT_FOUND
    ];

    public function lister(string $adresse, string $utilisateur, string $motDePasse): string
    {
        $poignee = $this->poignee($adresse, $utilisateur, $motDePasse);
        curl_setopt($poignee, CURLOPT_RETURNTRANSFER, true);
        $corps = curl_exec($poignee);

        if (! is_string($corps)) {
            throw $this->echec($poignee);
        }

        return $corps;
    }

    public function telecharger(string $adresse, string $utilisateur, string $motDePasse, string $chemin): void
    {
        $flux = fopen($chemin, 'wb');

        if ($flux === false) {
            throw new TransportEnEchec("fichier local impossible à ouvrir : {$chemin}", true);
        }

        $poignee = $this->poignee($adresse, $utilisateur, $motDePasse);

        try {
            curl_setopt($poignee, CURLOPT_FILE, $flux);
            $reussi = curl_exec($poignee) === true;
        } finally {
            fclose($flux);
        }

        if (! $reussi) {
            throw $this->echec($poignee);
        }
    }

    private function poignee(string $adresse, string $utilisateur, string $motDePasse): CurlHandle
    {
        $poignee = curl_init($adresse);

        curl_setopt_array($poignee, [
            CURLOPT_PROTOCOLS => CURLPROTO_FTP,
            CURLOPT_USERPWD => "{$utilisateur}:{$motDePasse}",
            CURLOPT_CONNECTTIMEOUT => self::CONNEXION_S,
            CURLOPT_LOW_SPEED_LIMIT => self::DEBIT_MIN_OCTETS,
            CURLOPT_LOW_SPEED_TIME => self::LENTEUR_MAX_S,
        ]);

        return $poignee;
    }

    private function echec(CurlHandle $poignee): TransportEnEchec
    {
        return new TransportEnEchec(curl_error($poignee), in_array(curl_errno($poignee), self::REFUS, true));
    }
}
