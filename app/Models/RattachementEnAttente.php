<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SIREN sans entreprise, vu par un domaine du code réécrit.
 *
 * @see \App\Domaines\Commun\Rattachement\Rattachement
 */
class RattachementEnAttente extends Model
{
    protected $table = 'rattachements_en_attente';

    protected $fillable = [
        'identite_essai_le',
    ];

    /**
     * L'entreprise de ce SIREN, retirée comprise, si elle est apparue depuis la mise en attente.
     *
     * @return BelongsTo<Company, $this>
     */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'siren', 'siren')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'premiere_vue_le' => 'datetime',
            'derniere_vue_le' => 'datetime',
            'identite_essai_le' => 'datetime',
        ];
    }
}
