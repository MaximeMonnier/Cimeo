<?php

namespace App\Console\Commands\Concerns;

/**
 * Lecture en streaming d'un CSV contenu dans une archive ZIP, sans extraction disque.
 *
 * Les stocks SIRENE pèsent 1 à 3 Go compressés (10 à 40 Go décompressés) : les extraire
 * n'est pas envisageable. On lit donc la sortie de `unzip -p`, qui décompresse vers
 * stdout à la volée.
 *
 * Factorisé depuis `sirene:import-etablissements` et `sirene:import-unites-legales`,
 * qui en portaient deux copies identiques.
 *
 * ⚠️ `inpi:import-formalites` fait la même chose mais avec `proc_open` + `timeout`,
 * parce qu'il parcourt des milliers d'entrées DANS l'archive et doit pouvoir en
 * abandonner une qui bloque. Ici l'archive ne contient qu'un seul gros CSV : le besoin
 * est différent, ne pas fusionner les deux mécaniques.
 */
trait StreamsZippedCsv
{
    /**
     * Vérifie que `unzip` est disponible AVANT de commencer.
     *
     * Sans ce contrôle, l'absence du binaire produit un flux vide, que l'appelant
     * interprète en « fichier illisible » — un message qui envoie chercher au mauvais
     * endroit. Le paquet est déclaré explicitement dans `docker/Dockerfile` et
     * `docker/Dockerfile.prod` ; il n'y était auparavant que par dépendance transitive.
     */
    protected function ensureUnzipAvailable(): bool
    {
        exec('command -v unzip 2>/dev/null', $sortie, $code);

        if ($code !== 0 || empty($sortie)) {
            $this->error('La commande `unzip` est introuvable dans le conteneur.');
            $this->line('Elle est indispensable : les archives (1 à 3 Go) sont lues en streaming, jamais extraites.');
            $this->line('Ajoutez `unzip` au `apk add` de docker/Dockerfile.prod puis reconstruisez l\'image.');

            return false;
        }

        return true;
    }

    /**
     * Ouvre `unzip -p` en lecture.
     *
     * ⚠️ stdin est explicitement branché sur /dev/null : sous `docker exec -it`, `unzip`
     * hérite sinon du terminal et attend indéfiniment une saisie. Même piège que celui
     * documenté pour `inpi:import-formalites`.
     *
     * @return array{process: resource, pipe: resource}|null
     */
    protected function openZipStream(string $zipPath): ?array
    {
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];

        $process = proc_open(['unzip', '-p', $zipPath], $descriptors, $pipes);
        if (! is_resource($process)) {
            return null;
        }

        return ['process' => $process, 'pipe' => $pipes[1]];
    }

    protected function closeZipStream(array $handle): void
    {
        if (is_resource($handle['pipe'])) {
            fclose($handle['pipe']);
        }
        if (is_resource($handle['process'])) {
            proc_close($handle['process']);
        }
    }

    /**
     * Valeur d'une colonne du CSV, tronquée à la largeur de la colonne SQL.
     * Retourne null pour une chaîne vide — « non renseigné » ne doit pas devenir ''.
     */
    protected function col(array $row, array $idx, string $name, int $max): ?string
    {
        if (! isset($idx[$name])) {
            return null;
        }

        $value = trim((string) ($row[$idx[$name]] ?? ''));

        return $value !== '' ? substr($value, 0, $max) : null;
    }

    /**
     * Vérifie que les colonnes attendues existent dans l'en-tête.
     * Le dessin de fichier SIRENE peut évoluer d'un millésime à l'autre : mieux vaut
     * s'arrêter net que produire des colonnes silencieusement vides.
     */
    protected function ensureColumns(array $idx, array $requises): bool
    {
        foreach ($requises as $colonne) {
            if (! isset($idx[$colonne])) {
                $this->error("Colonne attendue absente du fichier : {$colonne}");
                $this->line('Le dessin de fichier SIRENE a peut-être changé — vérifiez la nomenclature INSEE.');

                return false;
            }
        }

        return true;
    }
}
