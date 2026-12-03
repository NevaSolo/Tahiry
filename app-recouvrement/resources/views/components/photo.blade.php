@props(['debiteur', 'taille' => 40])

@php
    $photo = $debiteur->relationLoaded('photo') ? $debiteur->photo : null;
    $initiales = collect(preg_split('/\s+/', trim($debiteur->nom)))->filter()->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->take(2)->join('');
@endphp

@if ($photo?->miniature)
    <img class="photo" src="{{ route('pieces.miniature', $photo) }}" alt="Photo de {{ $debiteur->nom }}"
         width="{{ $taille }}" height="{{ $taille }}" style="width:{{ $taille }}px;height:{{ $taille }}px" loading="lazy">
@else
    <span class="photo" aria-hidden="true" style="width:{{ $taille }}px;height:{{ $taille }}px;font-size:{{ max(10, (int) ($taille * 0.36)) }}px">{{ $initiales }}</span>
@endif
