<?php

namespace App\Http\Requests;

use App\Actions\Utilisateurs\ModifierUtilisateur;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Formulaire du panneau « Modifier l'utilisateur ». Les règles métier sont dans ModifierUtilisateur. */
class ModifierUtilisateurRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('utilisateur'));
    }

    public function rules(): array
    {
        return [
            'role_portail' => ['required', 'string', Rule::in(ModifierUtilisateur::ROLES_ATTRIBUABLES)],
            // { "recouvrement": "agent", "credit": "analyste" }
            'acces' => ['present', 'array'],
            'acces.*' => ['required', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'role_portail.required' => __('Choisissez un rôle.'),
            'role_portail.in' => __('Ce rôle ne peut pas être attribué.'),
            'acces.present' => __('La liste des accès est manquante.'),
            'acces.*.required' => __('Choisissez un rôle pour chaque outil coché.'),
        ];
    }
}
