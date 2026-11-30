<?php

namespace Tests\Support\AppelsExternes;

use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportEnEchec;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportFtp;
use Closure;

/**
 * Serveur FTP de l'INPI simulé : un listage, des fichiers par nom, et des échecs rendus dans
 * l'ordre avant la réponse. Garde chaque échange reçu.
 */
final class TransportFtpEssai implements TransportFtp
{
    /** @var list<array{string, string}> échange (`lister` ou `telecharger`) et adresse, dans l'ordre */
    public array $echanges = [];

    /** @var (Closure(): void)|null appelée au début de chaque téléchargement, pour regarder le disque à ce moment */
    public ?Closure $auTelechargement = null;

    /** @var list<TransportEnEchec> */
    private array $echecs = [];

    /**
     * @param  array<string, string>  $fichiers  contenu de chaque fichier du dossier, par nom
     */
    public function __construct(private readonly array $fichiers = []) {}

    /**
     * Le listage du dossier, au format `LIST` d'un serveur Unix, avec la taille de chaque fichier.
     */
    public function listage(): string
    {
        $lignes = [];

        foreach ($this->fichiers as $nom => $contenu) {
            $lignes[] = sprintf('-rw-r--r--    1 ftp      ftp      %10d Mar 24  2026 %s', strlen($contenu), $nom);
        }

        return implode("\r\n", $lignes)."\r\n";
    }

    public function echouerPuis(TransportEnEchec ...$echecs): self
    {
        $this->echecs = $echecs;

        return $this;
    }

    public function lister(string $adresse, string $utilisateur, string $motDePasse): string
    {
        $this->echanges[] = ['lister', $adresse];
        $this->echouerSiPrevu();

        return $this->listage();
    }

    public function telecharger(string $adresse, string $utilisateur, string $motDePasse, string $chemin): void
    {
        $this->echanges[] = ['telecharger', $adresse];

        if ($this->auTelechargement !== null) {
            ($this->auTelechargement)();
        }

        // Une coupure laisse un fichier entamé, que le client doit effacer.
        file_put_contents($chemin, 'entamé');
        $this->echouerSiPrevu();

        $nom = basename($adresse);

        if (! array_key_exists($nom, $this->fichiers)) {
            throw new TransportEnEchec("fichier absent : {$nom}", true);
        }

        file_put_contents($chemin, $this->fichiers[$nom]);
    }

    private function echouerSiPrevu(): void
    {
        $echec = array_shift($this->echecs);

        if ($echec !== null) {
            throw $echec;
        }
    }
}
