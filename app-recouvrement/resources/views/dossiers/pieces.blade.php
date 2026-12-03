@use('App\Support\Format')
@use('App\Models\Piece')

{{-- Onglet « Pièces jointes » de la fiche dossier (maquette 4) --}}
@if ($contexte->peutAgir())
    <form method="POST" action="{{ route('pieces.store', $dossier) }}" enctype="multipart/form-data" class="grille g3" style="align-items:end;margin-bottom:16px">
        @csrf
        <div class="champ">
            <label for="type-piece">Type de pièce</label>
            <select id="type-piece" name="type">
                @foreach (Piece::TYPES as $code => $libelle)
                    <option value="{{ $code }}" @selected(old('type', $dossier->debiteur->photo ? 'cin_recto' : 'photo_identite') === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="champ">
            <label for="fichier">Fichier ou photo (JPEG, PNG, WebP, PDF ; 5 Mo)</label>
            <input type="file" id="fichier" name="fichier" accept="image/*,application/pdf" capture="environment" data-reduire required @class(['invalide' => $errors->has('fichier')])>
        </div>
        <button class="bouton" type="submit">+ Ajouter la pièce</button>
    </form>
@endif

@if ($pieces->isEmpty())
    <p class="discret" style="text-align:center;padding:20px 0;margin:0">
        Aucune pièce jointe. Ajoutez la photo d'identité du client, sa CIN, le contrat ou un reçu.
    </p>
@else
    <div class="pieces">
        @foreach ($pieces as $piece)
            <div class="piece">
                <a class="apercu" href="{{ route('pieces.show', $piece) }}" target="_blank" rel="noopener" title="Ouvrir">
                    @if ($piece->miniature)
                        <img src="{{ route('pieces.miniature', $piece) }}" alt="{{ $piece->libelle() }}" loading="lazy">
                    @else
                        {{ $piece->estImage() ? 'IMAGE' : 'PDF' }}
                    @endif
                </a>
                <div class="texte">
                    <strong>{{ $piece->libelle() }}</strong>
                    <span class="discret">
                        @if ($piece->type === 'photo_identite') actuelle ·@endif
                        @if ($piece->relance_id) jointe à une relance ·@endif
                        @if ($piece->paiement_id) jointe à un paiement ·@endif
                        {{ $piece->tailleLisible() }}
                    </span>
                    <div class="discret">{{ $piece->auteur_nom }} · {{ Format::date($piece->cree_le) }}</div>
                    <div style="margin-top:6px;display:flex;gap:10px;flex-wrap:wrap">
                        <a href="{{ route('pieces.telecharger', $piece) }}">Télécharger</a>
                        @if ($contexte->peutSupprimerPiece())
                            <details>
                                <summary class="discret" style="cursor:pointer;color:var(--danger)">Supprimer</summary>
                                <form method="POST" action="{{ route('pieces.destroy', $piece) }}" style="margin-top:6px;display:flex;flex-direction:column;gap:6px">
                                    @csrf
                                    @method('DELETE')
                                    <input type="text" name="motif" required minlength="5" maxlength="255" placeholder="Motif" aria-label="Motif de la suppression">
                                    <button class="bouton danger petit" type="submit">Supprimer</button>
                                </form>
                            </details>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="discret" style="margin:14px 0 0">Les pièces sont privées : seules les personnes qui voient ce dossier peuvent les ouvrir, et chaque ouverture est enregistrée.</p>
@endif
