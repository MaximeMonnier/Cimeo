<?php

namespace App\Domaines\Commun\Tables;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Échange d'une table avec sa jumelle, remplie à côté : le chargement ne touche la table lue par les
 * écrans qu'une fois la jumelle complète (ADR-013, ADR-017). La jumelle a les colonnes et les index de
 * la table, noms d'index compris : ceux-ci passent de l'une à l'autre à chaque échange.
 */
final class EchangeDeTables
{
    public function __construct(
        private readonly string $table,
        private readonly string $jumelle,
    ) {}

    /**
     * Trois renommages : la jumelle devient la table, l'ancienne table devient la jumelle, que
     * l'appelant vide ensuite. Une jumelle vide est refusée : la table reste.
     *
     * @throws RuntimeException jumelle vide
     */
    public function echanger(): void
    {
        // Les deux tables se nomment par paramètre : aucun modèle ne porte une jumelle quelconque.
        if (! DB::table($this->jumelle)->exists()) {
            throw new RuntimeException("Table jumelle vide : {$this->jumelle}, échange refusé, table précédente gardée");
        }

        Schema::rename($this->table, $this->ancien());
        Schema::rename($this->jumelle, $this->table);
        Schema::rename($this->ancien(), $this->jumelle);
    }

    /**
     * Finit un échange coupé entre deux renommages : la jumelle, remplie en entier avant le
     * premier, devient la table s'il manque, et l'ancienne table redevient la jumelle.
     */
    public function reprendreEchange(): void
    {
        if (! Schema::hasTable($this->ancien())) {
            return;
        }

        if (! Schema::hasTable($this->table)) {
            Schema::rename($this->jumelle, $this->table);
        }

        Schema::rename($this->ancien(), $this->jumelle);
    }

    private function ancien(): string
    {
        return $this->table.'_ancien';
    }
}
