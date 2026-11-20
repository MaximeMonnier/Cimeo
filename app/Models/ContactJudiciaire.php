<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactJudiciaire extends Model
{
    protected $table = 'contacts_judiciaires';

    protected $fillable = [
        'company_id',
        'bodacc_announcement_id',
        'role',
        'nom',
        'designation',
        'date',
    ];

    protected $casts = [
        'date' => 'date',
    ];
}
