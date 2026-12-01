{{ $objet }}

Bonjour {{ $prenom }},

L’abonnement « {{ $offre }} » de {{ $organisation }} prend fin le {{ $finLe }}{{ $joursRestants > 1 ? ", dans {$joursRestants} jours" : '' }}.

Sans renouvellement, vos outils restent accessibles pendant un délai de grâce de {{ $joursGrace }} jours, jusqu’au {{ $finAcces }}. Ils seront ensuite fermés pour tous les utilisateurs de votre organisation. Vos données sont conservées.

@if (count($outils))Outils concernés : {{ implode(', ', $outils) }}

@endif
Renouveler mon abonnement : {{ $lien }}

Si le renouvellement est déjà en cours, vous pouvez ignorer ce message.

--
Tahiry · Antananarivo, Madagascar. Message automatique, merci de ne pas y répondre.
