@props(['nom', 'libelle', 'valeur' => null, 'type' => 'text', 'aide' => null])

@php $erreur = $errors->first($nom); @endphp
<div class="champ">
    <label for="{{ $nom }}">{{ $libelle }}</label>
    <input type="{{ $type }}" id="{{ $nom }}" name="{{ $nom }}" value="{{ $valeur }}"
           {{ $attributes->class(['invalide' => $erreur]) }}
           @if ($erreur) aria-invalid="true" aria-describedby="{{ $nom }}-erreur" @endif>
    @if ($erreur)
        <span class="message-erreur" id="{{ $nom }}-erreur">{{ $erreur }}</span>
    @elseif ($aide)
        <span class="aide">{{ $aide }}</span>
    @endif
</div>
