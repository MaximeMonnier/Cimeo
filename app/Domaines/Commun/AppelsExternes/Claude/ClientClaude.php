<?php

namespace App\Domaines\Commun\AppelsExternes\Claude;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use Closure;
use Illuminate\Support\Facades\Storage;

/**
 * Lit et crée des lots de demandes de Claude par la porte des appels externes (ADR-011, ADR-014) :
 * un lot est créé, son état relevé, puis ses résultats lus ligne par ligne. Un lot de PDF coûte
 * de l'argent : sa création ne se renvoie pas (service `claude_creation`, un seul envoi).
 */
final class ClientClaude
{
    public const SERVICE = ClaudeConnecteur::SERVICE;

    /** Un seul envoi : un lot reçu par l'API mais dont la réponse s'est perdue serait payé deux fois. */
    public const SERVICE_CREATION = 'claude_creation';

    public function __construct(private readonly Porte $porte) {}

    /**
     * @param  non-empty-list<array{custom_id: string, params: array<string, mixed>}>  $demandes
     * @return string l'identifiant du lot
     *
     * @throws EchecAppelExterne
     */
    public function creerLot(array $demandes): string
    {
        $reponse = $this->porte->envoyer(self::SERVICE_CREATION, new ClaudeConnecteur, new CreerLot($demandes), [CreerLot::CHAMP_ATTENDU], []);
        $identifiant = $reponse->corps[CreerLot::CHAMP_ATTENDU];

        if (! is_string($identifiant) || ! LireLot::identifiantAdmis($identifiant)) {
            throw new EchecAppelExterne(self::SERVICE, $reponse->statut, 'identifiant de lot illisible');
        }

        return $identifiant;
    }

    /**
     * @return array{statut: string, resultats: string|null}|null null : l'API ignore ce lot (expiré ou retiré)
     *
     * @throws EchecAppelExterne
     */
    public function lot(string $lotId): ?array
    {
        if (! LireLot::identifiantAdmis($lotId)) {
            throw new EchecAppelExterne(self::SERVICE, null, 'identifiant de lot illisible');
        }

        $reponse = $this->porte->envoyer(self::SERVICE, new ClaudeConnecteur, new LireLot($lotId), [LireLot::CHAMP_ATTENDU]);

        if ($reponse->introuvable) {
            return null;
        }

        $statut = $reponse->corps[LireLot::CHAMP_ATTENDU];
        $adresse = $reponse->corps['results_url'] ?? null;

        if (! is_string($statut)) {
            throw new EchecAppelExterne(self::SERVICE, $reponse->statut, 'état de lot illisible');
        }

        return ['statut' => $statut, 'resultats' => is_string($adresse) && $adresse !== '' ? $adresse : null];
    }

    /**
     * Télécharge les résultats d'un lot terminé dans un fichier du disque `entreprises`, les lit
     * ligne par ligne, puis supprime le fichier, lu ou non jusqu'au bout.
     *
     * @param  Closure(array<array-key, mixed>): void  $traiter  appelée pour chaque ligne JSON lisible
     * @return int le nombre de lignes illisibles, ignorées
     *
     * @throws EchecAppelExterne
     */
    public function lireLesResultats(string $lotId, string $adresse, Closure $traiter): int
    {
        if (! LireLot::identifiantAdmis($lotId) || ! LireResultats::adresseAdmise($adresse)) {
            throw new EchecAppelExterne(self::SERVICE, null, 'adresse de résultats refusée');
        }

        $disque = Storage::disk(DisqueEntreprises::NOM);
        $chemin = "claude/lots/{$lotId}.jsonl";
        $illisibles = 0;

        $this->porte->telecharger(self::SERVICE, new ClaudeConnecteur, new LireResultats($adresse), $disque->path($chemin), LireResultats::TYPES_ACCEPTES);

        try {
            $fichier = fopen($disque->path($chemin), 'rb');

            if ($fichier === false) {
                throw new EchecAppelExterne(self::SERVICE, null, 'résultats illisibles');
            }

            try {
                while (($ligne = fgets($fichier)) !== false) {
                    if (trim($ligne) === '') {
                        continue;
                    }

                    $decodee = json_decode($ligne, true);

                    if (is_array($decodee)) {
                        $traiter($decodee);
                    } else {
                        $illisibles++;
                    }
                }
            } finally {
                fclose($fichier);
            }
        } finally {
            $disque->delete($chemin);
        }

        return $illisibles;
    }
}
