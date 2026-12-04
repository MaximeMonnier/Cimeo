<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\Taches\Tache;

final class TacheDeChaineEssai extends Tache
{
    /** @var list<string> noms des tâches lancées, dans l'ordre */
    public static array $lancees = [];

    /**
     * @param  list<string>  $dependances
     */
    public function __construct(
        string $signature,
        private readonly array $dependances = [],
        private readonly ?string $echec = null,
        private readonly ?string $nomDeChaine = 'essai',
        private readonly int $nombreTraites = 1,
        private readonly bool $bloquante = true,
    ) {
        $this->signature = $signature;

        parent::__construct();
    }

    public function chaine(): ?string
    {
        return $this->nomDeChaine;
    }

    public function apres(): array
    {
        return $this->dependances;
    }

    public function echecBloquant(): bool
    {
        return $this->bloquante;
    }

    protected function executer(): void
    {
        self::$lancees[] = (string) $this->getName();

        $this->traite($this->nombreTraites);

        if ($this->echec !== null) {
            $this->echec($this->echec);
        }
    }
}
