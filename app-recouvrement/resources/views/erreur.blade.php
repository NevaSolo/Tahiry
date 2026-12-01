@extends('layouts.outil')

@section('titre', $titre)

@section('contenu')
    <div class="carte" style="max-width:520px;margin:40px auto;text-align:center">
        <h1>{{ $titre }}</h1>
        <p style="margin:12px 0 24px;color:var(--texte)">{{ $message }}</p>
        <a href="{{ config('services.portail.url') }}/"
           style="display:inline-block;padding:10px 18px;border-radius:4px;background:var(--primaire);color:#fff">
            Retour au portail
        </a>
    </div>
@endsection
