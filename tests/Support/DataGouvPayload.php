<?php

namespace Tests\Support;

/**
 * Réponse de l'API de data.gouv.fr au jeu SIRENE (`LireJeuSirene`), à la structure réelle, lue le
 * 2026-11-20 : titres, formats, types, adresses et tailles recopiés tels quels ; `id`, `latest` et
 * `last_modified` d'une ressource sont inventés, et la fiche réduite à l'identité du jeu. Les
 * archives CSV ont le format `zip` ; seuls les dessins de fichier ont le format `csv`.
 */
final class DataGouvPayload
{
    public const BASE = 'https://static.data.gouv.fr/resources/base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret/';

    public const UNITES_LEGALES = self::BASE.'20261103-091933/stock-stockunitelegale-csv.zip';

    public const ETABLISSEMENTS = self::BASE.'20261103-093121/stock-stocketablissement-csv.zip';

    /**
     * @param  list<array<string, mixed>>|null  $ressources  null : les ressources du 2026-11-20
     * @return array<string, mixed>
     */
    public static function jeuSirene(?array $ressources = null): array
    {
        return [
            'id' => '5b7ffc618b4c4169d30727e0',
            'slug' => 'base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret',
            'title' => 'Base Sirene des entreprises et de leurs établissements (SIREN, SIRET)',
            'frequency' => 'monthly',
            'resources' => $ressources ?? self::ressources(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function ressources(): array
    {
        return [
            self::ressource('Sirene : Fichier StockUniteLegale - 01 novembre 2026', 'zip', self::UNITES_LEGALES, 984970049),
            self::ressource('Sirene : Fichier StockUniteLegale - 01 novembre 2026 (format parquet)', 'parquet', self::BASE.'20261103-095402/stock-stockunitelegale-parquet.parquet', 717824037),
            self::ressource('Sirene : Fichier StockEtablissement - 01 novembre 2026', 'zip', self::ETABLISSEMENTS, 2892689384),
            self::ressource('Sirene : Fichier StockEtablissement - 01 novembre 2026 (format parquet)', 'parquet', self::BASE.'20261103-101714/stock-stocketablissement-parquet.parquet', 2231588933),
            self::ressource('Sirene : Fichier StockEtablissementHistorique - 01 novembre 2026', 'zip', self::BASE.'20261103-093745/stock-stocketablissementhistorique-csv.zip', 1250810280),
            self::ressource('Sirene : Fichier StockEtablissementHistorique - 01 novembre 2026 (format parquet)', 'parquet', self::BASE.'20261103-102838/stock-stocketablissementhistorique-parquet.parquet', 882032833),
            self::ressource('Sirene : Fichier StockUniteLegaleHistorique - 01 novembre 2026', 'zip', self::BASE.'20261103-092430/stock-stockunitelegalehistorique-csv.zip', 1271584341),
            self::ressource('Sirene : Fichier StockUniteLegaleHistorique - 01 novembre 2026 (format parquet)', 'parquet', self::BASE.'20261103-100210/stock-stockunitelegalehistorique-parquet.parquet', 867456396),
            self::ressource('Sirene : Fichier StockEtablissementLiensSuccession - 01 novembre 2026', 'zip', self::BASE.'20261103-094725/stock-stocketablissementlienssuccession-csv.zip', 121154823),
            self::ressource('Sirene : Fichier StockDoublons - 01 novembre 2026', 'zip', self::BASE.'20261103-092922/stock-stockdoublons-csv.zip', 1117602),
            self::ressource('description-fichier-stockunitelegale-311.pdf', 'pdf', self::BASE.'20260129-104927/stockunitelegale-311-description-fichier-29-01-2026.pdf', 122938, 'documentation'),
            self::ressource('liste-csv-des-variables-du-dessin-du-fichier-stockunitelegale-311.csv', 'csv', self::BASE.'20260113-143438/stockunitelegale-311-dessin-de-fichier.csv', 3165, 'documentation'),
            self::ressource('liste-csv-des-variables-du-dessin-du-fichier-stocketablissement-311.csv', 'csv', self::BASE.'20260113-143513/stocketablissement-311-dessin-de-fichier.csv', 4875, 'documentation'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ressource(string $titre, string $format, string $adresse, int $taille, string $type = 'main'): array
    {
        $mime = ['zip' => 'application/zip', 'parquet' => 'application/vnd.apache.parquet', 'pdf' => 'application/pdf', 'csv' => 'text/csv'][$format] ?? 'application/octet-stream';

        return [
            'id' => md5($adresse),
            'title' => $titre,
            'format' => $format,
            'type' => $type,
            'mime' => $mime,
            'url' => $adresse,
            'filesize' => $taille,
            'latest' => 'https://www.data.gouv.fr/api/1/datasets/r/'.md5($adresse),
            'last_modified' => '2026-11-03T09:23:09.559000+00:00',
        ];
    }
}
