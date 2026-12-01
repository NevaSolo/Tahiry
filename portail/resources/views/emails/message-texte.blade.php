{{ $objet }}

Bonjour {{ $prenom }},

@foreach ($paragraphes as $paragraphe)
{{ $paragraphe }}

@endforeach
@foreach ($details ?? [] as $libelle => $valeur)
{{ $libelle }} : {{ $valeur }}
@endforeach
@if (! empty($details))

@endif
@if (! empty($encadre))
{{ $encadre }}

@endif
@if (! empty($bouton))
{{ $bouton['libelle'] }} : {{ $bouton['lien'] }}

@endif
--
Tahiry · Antananarivo, Madagascar. {{ $mention }} Message automatique, merci de ne pas y répondre.
