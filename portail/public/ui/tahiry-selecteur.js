/*!
 * <tahiry-selecteur> : sélecteur d'applications commun de la plateforme Tahiry (cahier des charges F-72, maquette 6).
 * Composant web sans dépendance, utilisable par le portail et par tous les outils, quelle que soit leur technologie.
 *
 * Utilisation (données fournies par la page, cas d'un outil qui a déjà appelé /api/me/apps côté serveur) :
 *   <script src="https://portail…/ui/tahiry-selecteur.js" defer></script>
 *   <tahiry-selecteur outil="recouvrement" organisation="IMF Fanilo" portail="https://portail…"
 *                     donnees='[{"code":"recouvrement","sigle":"RC","nom":"Recouvrement","couleur":"#ea580c",
 *                                "ouvrable":true,"url":"…"}]'></tahiry-selecteur>
 *
 * Utilisation (le composant appelle lui-même l'API du portail, cas d'une application 100 % navigateur) :
 *   const s = document.querySelector('tahiry-selecteur');
 *   s.setAttribute('api', 'https://portail…/api/me/apps');
 *   s.jeton = jetonAccesKeycloak;   // propriété JavaScript, jamais un attribut HTML
 *
 * Attributs : outil (code de l'outil courant), organisation, portail (adresse du portail), donnees (JSON), api.
 * Événement : « tahiry-selecteur-erreur » si l'API ne répond pas.
 */
(function () {
    'use strict';

    if (window.customElements.get('tahiry-selecteur')) {
        return;
    }

    var STYLE =
        ':host{--primaire:#0f766e;--primaire-clair:#ccfbf1;--primaire-fonce:#115e59;--encre:#0f172a;--texte:#334155;' +
        '--secondaire:#64748b;--bordure:#e2e8f0;--fond:#f8fafc;position:relative;display:inline-block;' +
        "font-family:inherit;font-family:'Inter','Segoe UI',Roboto,sans-serif;line-height:1.3}" +
        '*{box-sizing:border-box}' +
        '.bouton{display:flex;align-items:center;justify-content:center;width:38px;height:38px;border:0;border-radius:50%;' +
        'background:transparent;cursor:pointer;padding:0}' +
        '.bouton:hover,.bouton[aria-expanded="true"]{background:var(--primaire-clair)}' +
        '.bouton:focus-visible{outline:2px solid var(--primaire);outline-offset:2px}' +
        '.grille{display:grid;grid-template-columns:repeat(3,4px);gap:3px}' +
        '.grille i{display:block;width:4px;height:4px;border-radius:1px;background:var(--primaire-fonce)}' +
        '.panneau{position:absolute;right:0;top:46px;z-index:1000;width:300px;max-width:calc(100vw - 24px);padding:14px;' +
        'background:#fff;border:1px solid var(--bordure);border-radius:10px;box-shadow:0 12px 32px rgba(15,23,42,.14)}' +
        '.panneau[hidden]{display:none}' +
        '.titre{display:flex;justify-content:space-between;align-items:baseline;gap:8px;margin:0 0 10px}' +
        '.titre strong{color:var(--encre);font-size:14px}' +
        '.titre span{color:var(--secondaire);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
        '.outils{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;margin:0;padding:0;list-style:none}' +
        '.outils a{position:relative;display:flex;flex-direction:column;align-items:center;gap:6px;padding:10px 4px;' +
        'border-radius:8px;color:var(--encre);font-size:11px;font-weight:600;text-align:center;text-decoration:none}' +
        '.outils a:hover,.outils a:focus-visible,.outils a[aria-current="page"]{background:var(--fond);outline:none}' +
        '.outils a.verrouille{color:var(--secondaire);font-weight:500}' +
        '.outils a.verrouille .icone{opacity:.4}' +
        '.icone{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:9px;' +
        'color:#fff;font-size:12px;font-weight:700}' +
        '.cadenas{position:absolute;top:6px;right:14px;width:10px;height:10px;color:var(--secondaire)}' +
        '.pied{display:flex;justify-content:space-between;margin-top:10px;padding-top:10px;border-top:1px solid var(--bordure);font-size:13px}' +
        '.pied a{color:var(--primaire);font-weight:600;text-decoration:none}' +
        '.pied a:hover{text-decoration:underline}' +
        '.message{margin:6px 0;color:var(--secondaire);font-size:13px;text-align:center}';

    var CADENAS =
        '<svg class="cadenas" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">' +
        '<rect x="4.5" y="10.5" width="15" height="10.5" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg>';

    function echapper(texte) {
        return String(texte == null ? '' : texte).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /**
     * N'accepte que des URL http(s) ou des chemins relatifs « /… » (pas « //… », qui mènerait vers un autre site),
     * et des couleurs #RRGGBB : les données viennent d'une API, on refuse tout « javascript: » ou équivalent.
     */
    function urlSure(url) {
        var u = String(url || '');
        return /^https?:\/\//i.test(u) || /^\/(?!\/)/.test(u) ? u : '#';
    }
    function couleurSure(couleur) {
        return /^#[0-9a-f]{6}$/i.test(String(couleur || '')) ? couleur : '#64748b';
    }

    var compteur = 0;

    class TahirySelecteur extends HTMLElement {
        static get observedAttributes() {
            return ['donnees', 'api', 'outil', 'organisation', 'portail'];
        }

        constructor() {
            super();
            this._id = 'tahiry-selecteur-' + ++compteur;
            this._outils = null;
            this._erreur = null;
            this._jeton = null;
            this.attachShadow({ mode: 'open' });
            this._surClicDocument = this._surClicDocument.bind(this);
            this._surTouche = this._surTouche.bind(this);
        }

        /** Jeton d'accès Keycloak pour le mode « api ». Propriété uniquement (jamais un attribut visible dans le HTML). */
        set jeton(valeur) {
            this._jeton = valeur || null;
            if (this.isConnected && this.getAttribute('api')) this._charger();
        }

        connectedCallback() {
            this._lireDonnees();
            this._rendre();
            document.addEventListener('click', this._surClicDocument);
            document.addEventListener('keydown', this._surTouche);
            if (!this._outils && this.getAttribute('api')) this._charger();
        }

        disconnectedCallback() {
            document.removeEventListener('click', this._surClicDocument);
            document.removeEventListener('keydown', this._surTouche);
        }

        attributeChangedCallback(nom) {
            if (!this.shadowRoot.firstChild) return;
            if (nom === 'donnees') this._lireDonnees();
            if (nom === 'api') this._charger();
            this._rendre();
        }

        _lireDonnees() {
            var brut = this.getAttribute('donnees');
            if (!brut) return;
            try {
                var donnees = JSON.parse(brut);
                this._outils = Array.isArray(donnees) ? donnees : donnees.donnees || [];
                if (donnees.portail && !this.getAttribute('portail')) this._portail = donnees.portail;
                this._erreur = null;
            } catch (e) {
                this._outils = [];
                this._erreur = 'Liste des outils illisible.';
            }
        }

        _charger() {
            var api = this.getAttribute('api');
            if (!api) return;
            var entetes = { Accept: 'application/json' };
            if (this._jeton) entetes.Authorization = 'Bearer ' + this._jeton;
            var moi = this;

            fetch(api, { headers: entetes, credentials: 'omit' })
                .then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (donnees) {
                    moi._outils = donnees.donnees || [];
                    if (donnees.portail) moi._portail = donnees.portail;
                    moi._erreur = null;
                    moi._rendre();
                })
                .catch(function (e) {
                    moi._erreur = 'Outils indisponibles pour le moment.';
                    moi._rendre();
                    moi.dispatchEvent(new CustomEvent('tahiry-selecteur-erreur', { detail: { message: e.message }, bubbles: true, composed: true }));
                });
        }

        _ouvert() {
            var p = this.shadowRoot.querySelector('.panneau');
            return p && !p.hidden;
        }

        _basculer(ouvrir) {
            var p = this.shadowRoot.querySelector('.panneau');
            var b = this.shadowRoot.querySelector('.bouton');

            // Petit écran : panneau sur toute la largeur, sous le bouton (sinon il déborderait de l'écran)
            if (ouvrir && window.innerWidth <= 480) {
                var r = b.getBoundingClientRect();
                p.style.cssText = 'position:fixed;left:12px;right:12px;width:auto;top:' + Math.round(r.bottom + 8) + 'px';
            } else {
                p.style.cssText = '';
            }

            p.hidden = !ouvrir;
            b.setAttribute('aria-expanded', String(ouvrir));
            if (ouvrir) {
                var premier = p.querySelector('a');
                if (premier) premier.focus();
            }
        }

        _surClicDocument(e) {
            if (this._ouvert() && !e.composedPath().includes(this)) this._basculer(false);
        }

        _surTouche(e) {
            if (!this._ouvert()) return;
            if (e.key === 'Escape') {
                this._basculer(false);
                this.shadowRoot.querySelector('.bouton').focus();
                return;
            }
            // Flèches : déplacement dans la grille des outils
            var liens = Array.prototype.slice.call(this.shadowRoot.querySelectorAll('.outils a'));
            var i = liens.indexOf(this.shadowRoot.activeElement);
            var pas = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 3, ArrowUp: -3 }[e.key];
            if (pas && i >= 0 && liens[i + pas]) {
                e.preventDefault();
                liens[i + pas].focus();
            }
        }

        _rendre() {
            var ouvert = this._ouvert();
            var courant = this.getAttribute('outil');
            var portail = this.getAttribute('portail') || this._portail;
            var organisation = this.getAttribute('organisation');
            var contenu;

            if (this._erreur) {
                contenu = '<p class="message">' + echapper(this._erreur) + '</p>';
            } else if (!this._outils) {
                contenu = '<p class="message">Chargement…</p>';
            } else {
                contenu =
                    '<ul class="outils">' +
                    this._outils
                        .map(function (o) {
                            var verrouille = !o.ouvrable;
                            return (
                                '<li><a href="' + echapper(urlSure(o.url)) + '"' +
                                (o.code === courant ? ' aria-current="page"' : '') +
                                (verrouille ? ' class="verrouille" title="Voir la fiche dans le portail"' : ' title="Ouvrir"') + '>' +
                                (verrouille ? CADENAS : '') +
                                '<span class="icone" style="background:' + couleurSure(o.couleur) + '">' + echapper(o.sigle) + '</span>' +
                                echapper(o.nom) +
                                '</a></li>'
                            );
                        })
                        .join('') +
                    '</ul>';
            }

            this.shadowRoot.innerHTML =
                '<style>' + STYLE + '</style>' +
                '<button class="bouton" type="button" aria-haspopup="true" aria-expanded="' + ouvert + '" aria-controls="' + this._id + '"' +
                ' aria-label="Vos outils Tahiry" title="Vos outils Tahiry">' +
                '<span class="grille" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span></button>' +
                '<div class="panneau" id="' + this._id + '" role="dialog" aria-label="Vos outils Tahiry"' + (ouvert ? '' : ' hidden') + '>' +
                '<p class="titre"><strong>Vos outils Tahiry</strong>' + (organisation ? '<span>' + echapper(organisation) + '</span>' : '') + '</p>' +
                contenu +
                (portail ? '<div class="pied"><a href="' + echapper(urlSure(portail)) + '">Ouvrir le portail →</a></div>' : '') +
                '</div>';

            var moi = this;
            this.shadowRoot.querySelector('.bouton').addEventListener('click', function () {
                moi._basculer(!moi._ouvert());
            });
        }
    }

    window.customElements.define('tahiry-selecteur', TahirySelecteur);
})();
