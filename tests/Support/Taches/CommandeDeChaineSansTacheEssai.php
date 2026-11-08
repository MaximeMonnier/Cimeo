<?php

namespace Tests\Support\Taches;

use Illuminate\Console\Command;

final class CommandeDeChaineSansTacheEssai extends Command
{
    protected $signature = 'essai:sans-tache';

    public bool $lancee = false;

    public function chaine(): string
    {
        return 'essai';
    }

    public function handle(): int
    {
        $this->lancee = true;

        return self::SUCCESS;
    }
}
