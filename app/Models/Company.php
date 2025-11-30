<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\BodaccAnnouncement;

class Company extends Model
{
    protected $fillable = [
        'siren',
        'name',
        'activity',
        'category',
        'effectifs',
        'creation_date',
        'address',
        'status',
        'ape_label'
    ];

    public function annonces()
    {
        return $this->hasMany(BodaccAnnouncement::class);
    }
}
