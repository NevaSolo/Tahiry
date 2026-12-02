<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;

/** Annonce masquée par un utilisateur (table annonces_fermees, F-15). */
class AnnonceFermee extends Model
{
    use HorodatageFrancais;

    protected $table = 'annonces_fermees';

    protected $fillable = ['annonce_id', 'utilisateur_id'];
}
