<?php

namespace App\Http\Requests;

use App\Actions\Utilisateurs\ModifierUtilisateur;
use App\Models\Utilisateur;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Formulaire « Inviter un utilisateur » (F-21). Les règles métier sont dans GererInvitations. */
class InviterUtilisateurRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Back-office éditeur : invitation dans une organisation cliente (route /admin/organisations/{organisation}/…)
        if ($this->route('organisation')) {
            return $this->user()->estSuperAdmin();
        }

        return $this->user()->can('viewAny', Utilisateur::class);
    }

    /** Organisation dans laquelle la personne est invitée. */
    private function organisationVisee(): int
    {
        return $this->route('organisation')?->id ?? $this->user()->organisation_id;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'prenom' => trim((string) $this->input('prenom')),
            'nom' => trim((string) $this->input('nom')),
        ]);
    }

    public function rules(): array
    {
        return [
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'agence_id' => ['nullable', 'integer', Rule::exists('agences', 'id')->where('organisation_id', $this->organisationVisee())],
            'role_portail' => ['required', 'string', Rule::in(ModifierUtilisateur::ROLES_ATTRIBUABLES)],
            'acces' => ['present', 'array'],
            'acces.*' => ['required', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'prenom.required' => __('Indiquez le prénom.'),
            'nom.required' => __('Indiquez le nom.'),
            'email.required' => __("Indiquez l'adresse e-mail."),
            'email.email' => __("Cette adresse e-mail n'est pas valide."),
            'agence_id.exists' => __("Cette agence n'appartient pas à votre organisation."),
            'role_portail.in' => __('Ce rôle ne peut pas être attribué.'),
            'acces.*.required' => __('Choisissez un rôle pour chaque outil coché.'),
        ];
    }
}
