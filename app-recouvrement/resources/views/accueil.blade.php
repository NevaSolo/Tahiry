@extends('layouts.outil')

@section('titre', 'Impayés')

@section('contenu')
    <div class="carte">
        <p style="display:inline-block;margin:0 0 14px;padding:3px 10px;border-radius:999px;background:var(--succes-clair);color:var(--succes);font-size:12px;font-weight:600">
            Connexion unique réussie
        </p>
        <h1>Bonjour, {{ $utilisateur['nom'] }}</h1>
        <p style="margin:0 0 22px;color:var(--secondaire);font-size:14px">
            Vous êtes arrivé dans l'outil Recouvrement sans ressaisir votre mot de passe.
        </p>

        <table style="width:100%;border-collapse:collapse;font-size:14px">
            @foreach ([
                'E-mail' => $utilisateur['email'],
                'Organisation (jeton Keycloak)' => implode(', ', $utilisateur['organisations']) ?: '—',
                'Rôle dans l\'outil (jeton Keycloak)' => implode(', ', $utilisateur['roles']) ?: '—',
                'Rôle dans l\'outil (portail)' => $roleOutil ?? '—',
                'Droit d\'accès vérifié auprès du portail' => 'Oui : outil souscrit et attribué',
                'Jeton d\'accès valable jusqu\'à' => \Illuminate\Support\Carbon::createFromTimestamp($jetonExpireLe)->setTimezone(config('app.timezone'))->format('H:i:s'),
            ] as $libelle => $valeur)
                <tr style="border-top:1px solid var(--bordure)">
                    <td style="padding:10px 0;color:var(--secondaire)">{{ $libelle }}</td>
                    <td style="padding:10px 0;color:var(--encre);font-weight:600;text-align:right">{{ $valeur }}</td>
                </tr>
            @endforeach
        </table>

        <p style="margin:22px 0 0;font-size:13px;color:var(--secondaire)">
            Les écrans de recouvrement (impayés, relances, promesses, rapports) arrivent dans les prochains lots.
            La grille en haut à droite permet de passer aux autres outils Tahiry.
        </p>
    </div>
@endsection
