# -*- coding: utf-8 -*-
"""Génère le cahier des charges de l'outil Recouvrement (PDF) avec maquettes vectorielles et charte de couleurs.

Réutilise les outils de dessin et les styles du cahier des charges du portail (generer_cdc_portail.py).
Lancer : python docs/generer_cdc_recouvrement.py
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from reportlab.lib.colors import HexColor, white, black  # noqa: E402
from reportlab.lib.pagesizes import A4  # noqa: E402
from reportlab.lib.styles import ParagraphStyle  # noqa: E402
from reportlab.lib.units import mm  # noqa: E402
from reportlab.platypus import Frame, NextPageTemplate, PageBreak, PageTemplate, Paragraph, Spacer  # noqa: E402
from reportlab.platypus.tableofcontents import TableOfContents  # noqa: E402

from generer_cdc_portail import (APPS, B, C, Doc, H1, H2, H3, L, Mock, W, fig, m_swatches, m_typo, note,  # noqa: E402
                                 phone, ss, sw, tbl)

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "CDC_Recouvrement_Tahiry.pdf")

# ---------------------------------------------------------------- couleurs propres à l'outil
RC = {k: HexColor(v) for k, v in dict(
    orange="#EA580C", orange_fonce="#C2410C", orange_texte="#9A3412", orange_clair="#FFEDD5",
).items()}
# Tranches de retard : échelle de l'ambre au bordeaux (jamais l'orange de l'outil, réservé à son identité)
TRANCHES = [("1–30 j", "#FBBF24", C["ink"]), ("31–60 j", "#F59E0B", C["ink"]), ("61–90 j", "#EF4444", white),
            ("91–180 j", "#B91C1C", white), ("> 180 j", "#7F1D1D", white)]
ONGLETS = ["Tableau de bord", "Impayés", "Relances", "Promesses", "Rapports"]


def ar(n):
    return "{:,}".format(n).replace(",", " ") + " Ar"


def tranche(jours):
    for borne, t in zip((30, 60, 90, 180, 10 ** 6), TRANCHES):
        if jours <= borne:
            return t
    return TRANCHES[-1]


# ---------------------------------------------------------------- éléments communs des maquettes
def tool_shell(p, url, actif, user="RA"):
    """Navigateur + en-tête de l'outil (icône RC, onglets, sélecteur d'applications, avatar). Renvoie le haut du contenu."""
    p.browser(url)
    top = 18
    p.rect(0.6, top, p.w - 1.2, 30, fill=white)
    p.line(0.6, top + 30, p.w - 0.6, top + 30)
    p.icon(10, top + 7, 16, RC["orange"], "RC")
    p.text(31, top + 15, "Recouvrement", 8.5, "UI-B")
    p.text(31, top + 24, "par Tahiry", 5.6, "UI", C["muted"])
    tx = 104
    for t in ONGLETS:
        on = t == actif
        p.text(tx, top + 19, t, 6.6, "UI-SB" if on else "UI", RC["orange"] if on else C["text"])
        if on:
            p.rect(tx, top + 27, sw(t, "UI-SB", 6.6), 2, fill=RC["orange"])
        tx += sw(t, "UI-SB", 6.6) + 16
    p.text(p.w - 62, top + 17, "IMF Fanilo", 6, "UI", C["muted"], "right")
    p.circle(p.w - 45, top + 15, 9, fill=C["primary_light"])
    p.grid_icon(p.w - 50, top + 10, C["primary_dark"], 10)
    p.circle(p.w - 18, top + 15, 8, fill=C["primary"])
    p.text(p.w - 18, top + 17.4, user, 6, "UI-B", white, "center")
    return top + 30


def carte(p, x, y, w, h, titre=None):
    p.rect(x, y, w, h, fill=white, stroke=C["border"], r=6)
    if titre:
        p.text(x + 10, y + 15, titre, 7.4, "UI-B")


def kpi(p, x, y, w, libelle, valeur, detail, couleur=None):
    carte(p, x, y, w, 50)
    p.text(x + 10, y + 14, libelle, 6, "UI", C["muted"])
    p.text(x + 10, y + 31, valeur, 11.5, "UI-B", couleur if couleur is not None else C["ink"])
    p.text(x + 10, y + 42, detail, 5.6, "UI", C["muted"])


def badge_retard(p, x, y, jours):
    _, hx, texte = tranche(jours)
    lbl = "%d j" % jours
    w = sw(lbl, "UI-SB", 5.8) + 10
    p.rect(x, y, w, 10.5, fill=HexColor(hx), r=5.25)
    p.text(x + w / 2, y + 7.3, lbl, 5.8, "UI-SB", texte, "center")
    return w


def puce(p, x, y, couleur, r=3):
    p.circle(x, y, r, fill=couleur)


def icone_tel(p, cx, cy, couleur=white):
    """Combiné téléphonique dessiné (la police n'a pas le caractère ☏)."""
    p.line(cx - 3, cy - 3.5, cx - 3.5, cy + 0.5, couleur, 1.8)
    p.line(cx - 3.5, cy + 0.5, cx + 0.5, cy + 3.8, couleur, 1.8)
    p.line(cx - 3.6, cy - 4, cx - 1.6, cy - 3, couleur, 2.2)
    p.line(cx + 0.8, cy + 3.9, cx + 2.6, cy + 2.2, couleur, 2.2)


def bouton2(p, x, y, w, libelle, principal=True, size=6.4):
    """Bouton à la largeur donnée : vert Tahiry (action principale) ou blanc bordé."""
    if principal:
        p.button(x, y, w, 15, libelle, fill=C["primary"], size=size)
    else:
        p.button(x, y, w, 15, libelle, fill=white, stroke=C["border"], color=C["ink"], size=size)


def puce_filtre(p, x, y, libelle, actif=False, couleur=None):
    w = sw(libelle, "UI-SB" if actif else "UI", 6) + 14
    if actif:
        p.rect(x, y, w, 13, fill=C["primary_light"], stroke=C["primary"], r=6.5, lw=0.7)
    else:
        p.rect(x, y, w, 13, fill=white, stroke=C["border"], r=6.5)
    if couleur is not None:
        puce(p, x + 7, y + 6.5, couleur, 2.2)
        p.text(x + 11, y + 8.8, libelle, 6, "UI-SB" if actif else "UI", C["primary_dark"] if actif else C["text"])
        return w + 4
    p.text(x + w / 2, y + 8.8, libelle, 6, "UI-SB" if actif else "UI", C["primary_dark"] if actif else C["text"], "center")
    return w


DOSSIERS = [  # client, prêt, agence, agent, impayé, retard, dernière action, promesse
    ("Rasoanirina Lalao", "P-2025-0871", "Antsirabe", "Rado A.", 630000, 64, "Appel · il y a 2 j", "Rompue"),
    ("Rakotobe Jean", "P-2025-1102", "Analakely", "Fara R.", 1250000, 112, "Visite · il y a 9 j", ""),
    ("Andrianina Hery", "P-2026-0034", "Antsirabe", "Rado A.", 285000, 18, "SMS · hier", "05/12 · 285 000"),
    ("Razanamalala Voahangy", "P-2024-0950", "Toamasina", "Mamy T.", 3420000, 214, "Mise en demeure", ""),
    ("Randriamampionona Tiana", "P-2025-0412", "Analakely", "Fara R.", 470000, 41, "Aucune", ""),
    ("Ravelojaona Fidy", "P-2026-0118", "Antsirabe", "Rado A.", 190000, 9, "Appel · aujourd'hui", "03/12 · 190 000"),
    ("Rabemananjara Soa", "P-2025-0777", "Toamasina", "Mamy T.", 860000, 77, "Lettre 2 · il y a 4 j", ""),
    ("Rakotondrabe Mamy", "P-2025-0599", "Analakely", "Fara R.", 345000, 33, "Appel · il y a 6 j", "10/12 · 150 000"),
]


# ---------------------------------------------------------------- maquettes
def m_tableau_de_bord(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg", "Tableau de bord")
    p.text(14, y0 + 20, "Tableau de bord", 11, "UI-B")
    p.text(14, y0 + 31, "Import du 02/12/2026 à 07:30 · 1 284 dossiers en retard", 6.2, "UI", C["muted"])
    p.rect(p.w - 128, y0 + 10, 114, 16, fill=white, stroke=C["border"], r=4)
    p.text(p.w - 121, y0 + 20.5, "Agence : toutes", 6.3, "UI", C["text"])
    p.chevron(p.w - 26, y0 + 16)
    kw = (p.w - 28 - 18) / 4
    y = y0 + 40
    kpi(p, 14, y, kw, "Montant impayé", "182 450 000 Ar", "+3,2 % depuis l'import précédent", C["danger"])
    kpi(p, 14 + (kw + 6), y, kw, "PAR 30", "6,8 %", "Objectif interne : moins de 5 %", C["warning"])
    kpi(p, 14 + 2 * (kw + 6), y, kw, "PAR 90", "2,1 %", "−0,3 point depuis le 1er novembre")
    kpi(p, 14 + 3 * (kw + 6), y, kw, "Récupéré en décembre", "24 300 000 Ar", "63 paiements constatés", C["success"])
    # Répartition par tranche
    y = y0 + 98
    lw = 270
    carte(p, 14, y, lw, 168, "Répartition par tranche de retard")
    donnees = [(512, 41800000), (318, 46200000), (176, 31900000), (161, 38700000), (117, 23850000)]
    mx = max(m for _, m in donnees)
    for i, ((lbl, hx, _), (n, mt)) in enumerate(zip(TRANCHES, donnees)):
        yy = y + 32 + i * 26
        p.text(24, yy + 7, lbl, 6.4, "UI-SB", C["text"])
        p.rect(70, yy, 130 * mt / mx, 10, fill=HexColor(hx), r=2)
        p.text(lw + 4, yy + 4, ar(mt), 6.4, "UI-SB", C["ink"], "right")
        p.text(lw + 4, yy + 12, "%d dossiers" % n, 5.4, "UI", C["muted"], "right")
    p.text(24, y + 160, "Clic sur une tranche : liste des impayés filtrée.", 5.6, "UI-I", C["muted"])
    # À faire aujourd'hui
    x = 14 + lw + 8
    rw = p.w - x - 14
    carte(p, x, y, rw, 168, "À faire aujourd'hui")
    items = [(C["info"], "12 promesses arrivent à échéance", "dont 4 sur vos dossiers"),
             (C["danger"], "5 promesses rompues hier", "à relancer en priorité"),
             (C["warning"], "38 dossiers sans relance", "depuis plus de 7 jours"),
             (RC["orange"], "9 lettres de 2e relance", "à imprimer (30 jours de retard)"),
             (C["muted"], "47 dossiers régularisés", "sortis des impayés à l'import")]
    for i, (col, t, d) in enumerate(items):
        yy = y + 30 + i * 27
        puce(p, x + 14, yy + 3, col)
        p.text(x + 23, yy + 5, t, 6.6, "UI-SB", C["ink"])
        p.text(x + 23, yy + 14, d, 5.7, "UI", C["muted"])
        p.chev_right(x + rw - 16, yy + 1)
        if i < len(items) - 1:
            p.line(x + 10, yy + 20, x + rw - 10, yy + 20)


def m_impayes(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/impayes", "Impayés")
    p.text(14, y0 + 20, "Impayés", 11, "UI-B")
    p.text(14, y0 + 31, "1 284 dossiers · 182 450 000 Ar · triés par priorité (retard × montant)", 6.2, "UI", C["muted"])
    bouton2(p, p.w - 248, y0 + 12, 76, "+ Nouveau dossier", False)
    bouton2(p, p.w - 168, y0 + 12, 70, "Exporter Excel", False)
    bouton2(p, p.w - 92, y0 + 12, 78, "Affecter (3) →")
    y = y0 + 40
    p.rect(14, y, 150, 14, fill=white, stroke=C["border"], r=4)
    p.circle(23, y + 6.5, 2.6, stroke=C["muted"], lw=0.8)
    p.text(30, y + 9.3, "Nom, n° de client ou de prêt", 6, "UI", C["muted"])
    x = 172
    x += puce_filtre(p, x, y + 0.5, "Tous", True) + 4
    for lbl, hx, _ in TRANCHES:
        x += puce_filtre(p, x, y + 0.5, lbl, couleur=HexColor(hx)) + 3
    y += 20
    for i, t in enumerate(("Agence : toutes", "Agent : tous", "Sans action depuis : —", "Avec promesse : —")):
        p.rect(14 + i * 100, y, 94, 13, fill=C["bg"], stroke=C["border"], r=4)
        p.text(20 + i * 100, y + 8.8, t, 5.9, "UI", C["text"])
    # tableau
    y += 22
    cols = [(14, ""), (28, "Client / prêt"), (150, "Agence"), (200, "Agent"), (246, "Impayé"), (306, "Retard"),
            (340, "Dernière action"), (410, "Promesse")]
    p.rect(14, y, p.w - 28, 15, fill=C["bg"], r=3)
    for cx, t in cols:
        p.text(cx + 2, y + 10, t, 5.9, "UI-SB", C["muted"])
    p.rect(17, y + 4, 7, 7, fill=white, stroke=C["border"], r=1.5)
    y += 15
    for i, (nom, pret, ag, agent, mt, j, act, prom) in enumerate(DOSSIERS):
        yy = y + i * 24
        if i in (0, 2, 5):
            p.rect(14, yy, p.w - 28, 24, fill=C["primary_light"], alpha=0.35)
        p.rect(17, yy + 8.5, 7, 7, fill=C["primary"] if i in (0, 2, 5) else white,
               stroke=C["primary"] if i in (0, 2, 5) else C["border"], r=1.5)
        if i in (0, 2, 5):
            p.check(17.6, yy + 9.8, white, 0.9)
        p.text(30, yy + 10, nom, 6.4, "UI-SB")
        p.text(30, yy + 19, pret, 5.5, "UI", C["muted"])
        p.text(152, yy + 14, ag, 6, "UI", C["text"])
        p.text(202, yy + 14, agent, 6, "UI", C["text"])
        p.text(298, yy + 14, ar(mt), 6.2, "UI-SB", C["ink"], "right")
        badge_retard(p, 308, yy + 6.5, j)
        p.text(342, yy + 14, act, 5.8, "UI", C["danger"] if act == "Aucune" else C["text"])
        if prom == "Rompue":
            p.badge(410, yy + 6.5, "Rompue", C["danger_light"], C["danger"])
        elif prom:
            p.text(412, yy + 14, prom, 5.8, "UI", C["info"])
        p.line(14, yy + 24, p.w - 14, yy + 24)
    p.text(14, p.h - 8, "1–8 sur 1 284", 5.8, "UI", C["muted"])
    p.text(p.w - 14, p.h - 8, "‹ Précédent   1   2   3 …   Suivant ›", 5.8, "UI", C["muted"], "right")


def m_fiche(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/dossiers/P-2025-0871", "Impayés")
    p.text(14, y0 + 15, "← Impayés", 6.4, "UI-SB", C["primary"])
    photo_identite(p, 14, y0 + 20, 30)
    p.text(52, y0 + 31, "Rasoanirina Lalao", 12, "UI-B")
    x = 52 + sw("Rasoanirina Lalao", "UI-B", 12) + 8
    x += badge_retard(p, x, y0 + 22, 64) + 4
    p.badge(x, y0 + 22, "Promesse rompue", C["danger_light"], C["danger"])
    p.text(52, y0 + 44, "Client C-004512 · Prêt P-2025-0871 · Agence Antsirabe · Agent : Rado A.", 6.2, "UI", C["muted"])
    bouton2(p, p.w - 236, y0 + 6, 92, "Enregistrer une relance")
    bouton2(p, p.w - 140, y0 + 6, 72, "Noter une promesse", False)
    bouton2(p, p.w - 64, y0 + 6, 50, "Lettre", False)
    # colonne gauche
    y = y0 + 52
    lw = 178

    def lignes(x, y, rows, gras_derniere=False):
        for i, (k, v) in enumerate(rows):
            der = gras_derniere and i == len(rows) - 1
            p.text(x + 10, y + i * 12, k, 6, "UI-SB" if der else "UI", C["ink"] if der else C["muted"])
            p.text(x + lw - 10, y + i * 12, v, 6.2, "UI-B" if der else "UI-SB", C["danger"] if der else C["ink"], "right")

    carte(p, 14, y, lw, 54, "Client")
    lignes(14, y + 28, [("Téléphone", "034 12 345 67"), ("Adresse", "Lot IVB 12, Antsirabe")])
    y += 60
    carte(p, 14, y, lw, 78, "Prêt")
    lignes(14, y + 28, [("Montant prêté", ar(3000000)), ("Capital restant dû", ar(1420000)),
                        ("Échéance mensuelle", ar(285000)), ("Débloqué le", "15/03/2025")])
    y += 84
    carte(p, 14, y, lw, 78, "Impayé (import du 02/12)")
    lignes(14, y + 28, [("Capital", ar(520000)), ("Intérêts", ar(86000)), ("Pénalités", ar(24000)),
                        ("Total impayé", ar(630000))], True)
    # historique
    x = 14 + lw + 8
    rw = p.w - x - 14
    y = y0 + 52
    carte(p, x, y, rw, p.h - y - 10, "Historique du dossier")
    evts = [(C["danger"], "Promesse rompue", "Aucun paiement constaté à l'import du 01/12 (300 000 Ar promis le 28/11).",
             "Automatique · 01/12/2026"),
            (C["info"], "Appel · client joint · promesse", "Promet 300 000 Ar le 28/11 ; difficultés de vente au marché.",
             "Rado A. · 21/11/2026 10:15"),
            (RC["orange"], "Lettre de 2e relance imprimée", "Remise en main propre par l'agent.", "Rado A. · 14/11/2026"),
            (C["warning"], "Visite à domicile · client absent", "Voisin prévenu ; repasser le jeudi (jour de marché).",
             "Rado A. · 07/11/2026 15:40"),
            (C["success"], "Paiement constaté : 285 000 Ar", "Baisse de l'impayé entre deux imports.", "Import du 02/10/2026")]
    yy = y + 30
    for i, (col, t, d, qui) in enumerate(evts):
        puce(p, x + 16, yy + 2, col, 3.2)
        if i < len(evts) - 1:
            p.line(x + 16, yy + 6, x + 16, yy + 38, C["border"], 0.8)
        p.text(x + 26, yy + 4, t, 6.6, "UI-SB")
        p.para(x + 26, yy + 13, d, rw - 40, 5.9, "UI", C["text"], 7.5, 2)
        p.text(x + 26, yy + 29, qui, 5.5, "UI", C["muted"])
        yy += 42


def m_modale_relance(p):
    tool_shell(p, "recouvrement.tahiry.mg/dossiers/P-2025-0871", "Impayés")
    p.text(14, 70, "Rasoanirina Lalao", 12, "UI-B", alpha=0.3)
    for i in range(5):
        p.rect(14, 86 + i * 34, 178, 28, fill=C["bg"], r=4, alpha=0.7)
        p.rect(200, 86 + i * 34, p.w - 214, 28, fill=C["bg"], r=4, alpha=0.7)
    p.rect(0.6, 18, p.w - 1.2, p.h - 18.6, fill=C["ink"], alpha=0.35)
    w, h = 300, 284
    x, y = (p.w - w) / 2, 30
    p.rect(x + 2, y + 3, w, h, fill=black, r=8, alpha=0.15)
    p.rect(x, y, w, h, fill=white, stroke=C["border"], r=8)
    p.text(x + 14, y + 20, "Enregistrer une relance", 9.5, "UI-B")
    p.text(x + w - 16, y + 19, "×", 10, "UI", C["muted"])
    p.text(x + 14, y + 40, "Type de relance", 6.3, "UI-SB", C["text"])
    xx = x + 14
    for i, t in enumerate(("Appel", "Visite", "SMS (son téléphone)", "Courrier", "RDV agence")):
        xx += puce_filtre(p, xx, y + 45, t, i == 0) + 4
    p.text(x + 14, y + 74, "Résultat", 6.3, "UI-SB", C["text"])
    xx = x + 14
    for i, t in enumerate(("Client joint", "Injoignable", "Refus de payer", "Promesse de paiement")):
        xx += puce_filtre(p, xx, y + 79, t, i == 3) + 4
    p.rect(x + 14, y + 100, w - 28, 50, fill=C["primary_light"], r=5, alpha=0.5)
    p.text(x + 22, y + 112, "Promesse", 6.4, "UI-B", C["primary_dark"])
    p.field(x + 22, y + 120, 120, "", "", value="300 000 Ar", h=16)
    p.field(x + 150, y + 120, 120, "", "", value="12/12/2026", h=16)
    p.field(x + 14, y + 166, w - 28, "Commentaire", "Ce que le client a dit, prochaine étape…", h=34)
    p.rect(x + 14, y + 210, 126, 16, fill=white, stroke=C["border"], r=4)
    p.text(x + 22, y + 220.5, "+ Joindre une photo (visite, reçu)", 6.1, "UI-SB", C["primary"])
    vignette(p, x + 148, y + 208, 30, 20, "visite")
    p.text(x + 184, y + 220.5, "maison_client.jpg · 410 Ko", 5.6, "UI", C["muted"])
    p.text(x + 14, y + 242, "Date et auteur ajoutés automatiquement · non modifiable ensuite", 5.6, "UI-I", C["muted"])
    bouton2(p, x + w - 168, y + h - 26, 70, "Annuler", False)
    bouton2(p, x + w - 92, y + h - 26, 78, "Enregistrer")


def m_promesses(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/promesses", "Promesses")
    p.text(14, y0 + 20, "Promesses de paiement", 11, "UI-B")
    p.text(14, y0 + 31, "Statut mis à jour à chaque import (tolérance : 3 jours après la date promise)", 6.2, "UI", C["muted"])
    y = y0 + 40
    x = 14
    for i, (t, n) in enumerate((("Aujourd'hui", 12), ("À venir", 46), ("En retard", 7), ("Tenues", 128), ("Rompues", 31))):
        lbl = "%s  %d" % (t, n)
        p.text(x, y + 9, lbl, 6.8, "UI-SB" if i == 0 else "UI", C["primary_dark"] if i == 0 else C["text"])
        if i == 0:
            p.rect(x, y + 14, sw(lbl, "UI-SB", 6.8), 2, fill=C["primary"])
        x += sw(lbl, "UI-SB", 6.8) + 18
    p.line(14, y + 16, p.w - 14, y + 16)
    # liste
    rows = [("Andrianina Hery", "P-2026-0034", 285000, "05/12", "En cours", C["info_light"], C["info"]),
            ("Ravelojaona Fidy", "P-2026-0118", 190000, "03/12", "Aujourd'hui", C["warning_light"], C["warning"]),
            ("Rakotondrabe Mamy", "P-2025-0599", 150000, "10/12", "En cours", C["info_light"], C["info"]),
            ("Rasoanirina Lalao", "P-2025-0871", 300000, "28/11", "Rompue", C["danger_light"], C["danger"]),
            ("Rakotobe Jean", "P-2025-1102", 400000, "25/11", "Tenue", C["success_light"], C["success"]),
            ("Randriamampionona Tiana", "P-2025-0412", 120000, "22/11", "Tenue en partie", C["warning_light"], C["warning"])]
    lw = p.w - 28 - 132
    y += 24
    for i, (nom, pret, mt, d, st, bg, fg) in enumerate(rows):
        yy = y + i * 28
        carte(p, 14, yy, lw, 24)
        p.text(22, yy + 10, nom, 6.5, "UI-SB")
        p.text(22, yy + 19, pret + " · agent Rado A.", 5.5, "UI", C["muted"])
        p.text(190, yy + 14, ar(mt), 6.5, "UI-SB", C["ink"])
        p.text(250, yy + 14, "le " + d, 6.2, "UI", C["text"])
        p.badge(14 + lw - 10 - sw(st, "UI-SB", 5.8) - 9, yy + 7, st, bg, fg)
    # carte taux
    x = 14 + lw + 8
    carte(p, x, y, 124, 166, "Promesses de novembre")
    p.circle(x + 62, y + 70, 30, fill=C["success"])
    p.circle(x + 62, y + 70, 21, fill=white)
    p.text(x + 62, y + 74, "80 %", 10, "UI-B", C["success"], "center")
    p.text(x + 62, y + 112, "tenues (128 sur 159)", 6, "UI", C["muted"], "center")
    for i, (col, t) in enumerate(((C["success"], "Tenues : 128"), (C["danger"], "Rompues : 31"))):
        puce(p, x + 16, y + 132 + i * 13, col, 2.6)
        p.text(x + 24, y + 134.5 + i * 13, t, 6, "UI", C["text"])


def m_lettre(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/relances/lettres", "Relances")
    # aperçu A4
    lx, ly, lw, lh = 14, y0 + 10, 210, p.h - y0 - 20
    p.rect(lx + 2, ly + 2, lw, lh, fill=black, r=2, alpha=0.08)
    p.rect(lx, ly, lw, lh, fill=white, stroke=C["border"], r=2)
    p.rect(lx + 14, ly + 14, 26, 18, fill=C["primary_light"], r=3)
    p.text(lx + 27, ly + 26, "LOGO", 5.4, "UI-B", C["primary_dark"], "center")
    p.text(lx + 46, ly + 21, "IMF Fanilo", 7.2, "UI-B")
    p.text(lx + 46, ly + 29, "Agence d'Antsirabe · 034 00 000 00", 5.2, "UI", C["muted"])
    p.text(lx + lw - 14, ly + 46, "Antsirabe, le 02/12/2026", 5.6, "UI", C["text"], "right")
    p.text(lx + lw - 14, ly + 58, "Mme Rasoanirina Lalao", 5.8, "UI-SB", C["ink"], "right")
    p.text(lx + lw - 14, ly + 66, "Lot IVB 12, Antsirabe", 5.6, "UI", C["text"], "right")
    p.text(lx + 14, ly + 86, "Objet : MISE EN DEMEURE", 7, "UI-B", C["ink"])
    p.text(lx + 14, ly + 95, "Prêt n° P-2025-0871", 5.8, "UI", C["text"])
    txt = ("Madame, malgré nos relances du 14/11 et du 21/11, votre prêt présente à ce jour un impayé de "
           "630 000 Ar, soit 64 jours de retard. Nous vous mettons en demeure de régler cette somme sous "
           "8 jours à compter de la réception de ce courrier, ou de prendre contact avec votre agence pour "
           "convenir d'un échéancier.")
    p.para(lx + 14, ly + 110, txt, lw - 28, 5.6, "UI", C["text"], 8.2)
    for i in range(3):
        p.bars(lx + 14, ly + 168 + i * 9, [lw - 28 - (40 if i == 2 else 0)], C["border"], 3)
    p.text(lx + lw - 14, ly + lh - 34, "Le responsable d'agence", 5.6, "UI", C["text"], "right")
    p.text(lx + lw - 14, ly + lh - 14, "Signature", 5.4, "UI-I", C["muted"], "right")
    # panneau d'impression
    x = lx + lw + 14
    w = p.w - x - 14
    p.text(x, y0 + 20, "Lettres de relance", 11, "UI-B")
    p.text(x, y0 + 31, "Aperçu de la lettre en cours (champs remplis depuis le dossier)", 6, "UI", C["muted"])
    carte(p, x, y0 + 42, w, 150)
    p.text(x + 10, y0 + 58, "Modèle", 6.3, "UI-SB", C["text"])
    for i, (t, n) in enumerate((("1re relance (15 jours)", 22), ("2e relance (30 jours)", 9), ("Mise en demeure (60 jours)", 14))):
        yy = y0 + 66 + i * 20
        on = i == 2
        p.rect(x + 10, yy, w - 20, 16, fill=C["primary_light"] if on else white,
               stroke=C["primary"] if on else C["border"], r=4)
        p.circle(x + 20, yy + 8, 3, fill=C["primary"] if on else None, stroke=C["primary"] if on else C["muted"])
        p.text(x + 28, yy + 10.5, t, 6.2, "UI-SB" if on else "UI", C["primary_dark"] if on else C["text"])
        p.text(x + w - 18, yy + 10.5, "%d dossiers" % n, 5.8, "UI", C["muted"], "right")
    p.text(x + 10, y0 + 140, "14 lettres · une page par dossier · PDF", 6, "UI", C["text"])
    bouton2(p, x + 10, y0 + 152, w - 20, "Imprimer les 14 lettres (PDF)")
    p.para(x, y0 + 210, "Chaque impression est ajoutée à l'historique du dossier. Les modèles se modifient "
           "dans Paramètres (administrateur).", w, 5.8, "UI-I", C["muted"], 8)


def m_import(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/imports/nouveau", "Tableau de bord", user="HR")
    p.text(14, y0 + 20, "Importer l'état des impayés", 11, "UI-B")
    p.text(14, y0 + 31, "Fichier exporté du logiciel bancaire (CSV ou Excel) · rien n'est modifié avant validation",
           6.2, "UI", C["muted"])
    # étapes
    y = y0 + 42
    for i, t in enumerate(("1  Fichier", "2  Vérification", "3  Résultat")):
        x = 14 + i * 120
        on = i == 1
        fait = i == 0
        p.circle(x + 7, y + 7, 7, fill=C["primary"] if (on or fait) else C["border"])
        if fait:
            p.check(x + 3.8, y + 4.2, white, 1.1)
        else:
            p.text(x + 7, y + 9.3, t[0], 6.4, "UI-B", white if on else C["muted"], "center")
        p.text(x + 19, y + 9.5, t[3:], 6.8, "UI-SB" if on else "UI", C["ink"] if on else C["muted"])
        if i < 2:
            p.line(x + 80, y + 7, x + 112, y + 7, C["primary"] if fait else C["border"], 1)
    p.text(p.w - 14, y + 9.5, "etat_impayes_2026-12-02.xlsx · 1 287 lignes", 6, "UI", C["muted"], "right")
    # tuiles
    y += 24
    tuiles = [("1 196", "dossiers mis à jour", C["ink"]), ("41", "nouveaux en retard", C["warning"]),
              ("47", "régularisés (sortis)", C["success"]), ("63", "paiements constatés", C["success"]),
              ("12", "promesses tenues", C["info"]), ("3", "lignes à corriger", C["danger"])]
    tw = (p.w - 28 - 5 * 6) / 6
    for i, (n, t, col) in enumerate(tuiles):
        x = 14 + i * (tw + 6)
        carte(p, x, y, tw, 42)
        p.text(x + 8, y + 19, n, 11, "UI-B", col)
        p.text(x + 8, y + 32, t, 5.6, "UI", C["muted"])
    # erreurs
    y += 52
    carte(p, 14, y, p.w - 28, 104, "Lignes à corriger (ignorées si vous validez)")
    errs = [("Ligne 214", "P-2025-1340", "Numéro de prêt en double (déjà ligne 87)"),
            ("Ligne 602", "P-2026-0211", "Agence inconnue : « Antsirab » (agences : Analakely, Antsirabe, Toamasina)"),
            ("Ligne 1 041", "—", "Montant impayé illisible : « 1.250.000,00 Ar »")]
    for i, (l, pret, msg) in enumerate(errs):
        yy = y + 30 + i * 22
        p.badge(24, yy - 6, l, C["danger_light"], C["danger"])
        p.text(84, yy + 2, pret, 6.2, "UI-SB")
        p.text(140, yy + 2, msg, 6.2, "UI", C["text"])
        if i < 2:
            p.line(24, yy + 10, p.w - 24, yy + 10)
    p.text(24, y + 96, "Télécharger le rapport complet (CSV)", 6.2, "UI-SB", C["primary"])
    bouton2(p, p.w - 236, p.h - 26, 96, "Autre fichier", False)
    bouton2(p, p.w - 134, p.h - 26, 120, "Valider l'import (1 284)")


def m_rapports(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/rapports", "Rapports", user="FR")
    p.text(14, y0 + 20, "Rapports", 11, "UI-B")
    p.text(14, y0 + 31, "Période : novembre 2026 · toutes les agences", 6.2, "UI", C["muted"])
    bouton2(p, p.w - 92, y0 + 12, 78, "Exporter Excel", False)
    y = y0 + 42
    lw = 236
    carte(p, 14, y, lw, 200, "Montant récupéré par agent")
    agents = [("Rado A.", 6800000), ("Fara R.", 5900000), ("Mamy T.", 4100000), ("Lova R.", 3600000), ("Tiana H.", 2500000)]
    mx = agents[0][1]
    for i, (a, v) in enumerate(agents):
        yy = y + 34 + i * 30
        p.text(24, yy + 8, a, 6.4, "UI-SB", C["text"])
        p.rect(70, yy, 120 * v / mx, 11, fill=C["primary"], r=2)
        p.text(lw + 4, yy + 8, ar(v), 6.2, "UI-SB", C["ink"], "right")
        p.text(70, yy + 20, "%d relances · %d %% de promesses tenues" % (60 - i * 7, 86 - i * 4), 5.4, "UI", C["muted"])
    x = 14 + lw + 8
    rw = p.w - x - 14
    carte(p, x, y, rw, 200, "Évolution du PAR 30 et du PAR 90")
    gx, gy, gw, gh = x + 28, y + 30, rw - 44, 130
    for i in range(5):
        p.line(gx, gy + i * gh / 4, gx + gw, gy + i * gh / 4, C["border"], 0.4)
        p.text(gx - 4, gy + i * gh / 4 + 2, "%d %%" % (8 - i * 2), 5.2, "UI", C["muted"], "right")
    par30 = [7.4, 7.9, 7.6, 7.1, 6.9, 6.8]
    par90 = [2.6, 2.7, 2.5, 2.4, 2.2, 2.1]
    for serie, col in ((par30, C["warning"]), (par90, C["danger"])):
        pts = [(gx + i * gw / 5, gy + gh - v / 8 * gh) for i, v in enumerate(serie)]
        for (x1, y1), (x2, y2) in zip(pts, pts[1:]):
            p.line(x1, y1, x2, y2, col, 1.4)
        for px, py in pts:
            p.circle(px, py, 2, fill=col)
    for i, d in enumerate(("07/10", "14/10", "21/10", "04/11", "18/11", "02/12")):
        p.text(gx + i * gw / 5, gy + gh + 10, d, 5.2, "UI", C["muted"], "center")
    for i, (col, t) in enumerate(((C["warning"], "PAR 30"), (C["danger"], "PAR 90"))):
        puce(p, x + 30 + i * 60, y + 188, col, 2.6)
        p.text(x + 37 + i * 60, y + 190.5, t, 6, "UI", C["text"])


def m_mobile(p):
    # Téléphone 1 : tournée du jour
    pw_, ph_ = 168, p.h - 4
    x1 = 40
    phone(p, x1, 2, pw_, ph_)
    sx, sy, sw_ = x1 + 12, 26, pw_ - 24
    p.icon(sx, sy, 14, RC["orange"], "RC")
    p.text(sx + 19, sy + 10, "Ma file du jour", 8, "UI-B")
    p.text(sx, sy + 28, "14 dossiers · 3 promesses aujourd'hui", 5.8, "UI", C["muted"])
    for i, (nom, _, _, _, mt, j, _, _) in enumerate(DOSSIERS[:6]):
        yy = sy + 36 + i * 38
        p.rect(sx, yy, sw_, 33, fill=white, stroke=C["border"], r=5)
        photo_identite(p, sx + 5, yy + 5, 23)
        p.text(sx + 33, yy + 11, nom if len(nom) < 17 else nom[:15] + "…", 6.4, "UI-SB")
        p.text(sx + 33, yy + 21, ar(mt), 6, "UI", C["text"])
        badge_retard(p, sx + 33 + sw(ar(mt), "UI", 6) + 5, yy + 14.5, j)
        p.circle(sx + sw_ - 14, yy + 16.5, 9, fill=C["primary"])
        icone_tel(p, sx + sw_ - 14, yy + 16.5)
    # Téléphone 2 : relance rapide
    x2 = p.w - 40 - pw_
    phone(p, x2, 2, pw_, ph_)
    sx = x2 + 12
    p.text(sx, sy + 10, "← Rasoanirina Lalao", 7.2, "UI-B")
    badge_retard(p, sx, sy + 18, 64)
    p.text(sx + 34, sy + 26, "Impayé 630 000 Ar", 6, "UI", C["text"])
    p.text(sx, sy + 48, "Résultat de l'appel", 6.3, "UI-SB", C["text"])
    for i, t in enumerate(("Client joint", "Injoignable", "Refus", "Promesse")):
        on = i == 3
        yy = sy + 54 + i * 20
        p.rect(sx, yy, sw_, 16, fill=C["primary_light"] if on else white, stroke=C["primary"] if on else C["border"], r=4)
        p.text(sx + 8, yy + 10.5, t, 6.4, "UI-SB" if on else "UI", C["primary_dark"] if on else C["text"])
    p.field(sx, sy + 146, sw_ / 2 - 3, "Montant", "", value="300 000", h=15)
    p.field(sx + sw_ / 2 + 3, sy + 146, sw_ / 2 - 3, "Date", "", value="12/12", h=15)
    p.field(sx, sy + 182, sw_, "Commentaire", "Facultatif", h=26)
    p.rect(sx, sy + 220, sw_, 18, fill=white, stroke=C["primary"], r=4)
    p.text(sx + sw_ / 2, sy + 231.5, "Prendre une photo de la visite", 6.2, "UI-SB", C["primary"], "center")
    bouton2(p, sx, ph_ - 40, sw_, "Enregistrer")


def m_nouveau_dossier(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/impayes/nouveau", "Impayés")
    p.text(14, y0 + 20, "Impayés", 11, "UI-B", alpha=0.3)
    for i in range(9):
        p.rect(14, y0 + 40 + i * 26, p.w - 28, 20, fill=C["bg"], r=3, alpha=0.7)
    p.rect(0.6, 18, p.w - 1.2, p.h - 18.6, fill=C["ink"], alpha=0.35)
    w, h = 360, p.h - 44
    x, y = (p.w - w) / 2, 30
    p.rect(x + 2, y + 3, w, h, fill=black, r=8, alpha=0.15)
    p.rect(x, y, w, h, fill=white, stroke=C["border"], r=8)
    p.text(x + 14, y + 20, "Nouveau dossier", 9.5, "UI-B")
    p.text(x + 14, y + 31, "Pour une créance absente du logiciel bancaire ou à suivre avant le prochain import",
           5.9, "UI", C["muted"])
    p.text(x + w - 16, y + 19, "×", 10, "UI", C["muted"])
    c2 = (w - 28 - 8) / 2
    c3 = (w - 28 - 16) / 3

    def section(yy, titre):
        p.text(x + 14, yy, titre, 6.6, "UI-B", C["primary_dark"])
        p.line(x + 14 + sw(titre, "UI-B", 6.6) + 6, yy - 2, x + w - 14, yy - 2)

    yy = y + 48
    section(yy, "Débiteur")
    p.field(x + 14, yy + 10, c2, "Nom et prénom", "", value="Rakotomalala Nirina", h=15)
    p.field(x + 22 + c2, yy + 10, c2, "N° client (facultatif)", "C-004890", h=15)
    p.field(x + 14, yy + 38, c2, "Téléphone", "", value="034 55 210 87", h=15)
    p.field(x + 22 + c2, yy + 38, c2, "Adresse", "Quartier, ville", h=15)
    yy += 72
    section(yy, "Prêt")
    p.field(x + 14, yy + 10, c3, "N° de prêt", "", value="AV-2026-014", h=15)
    p.field(x + 22 + c3, yy + 10, c3, "Montant prêté", "", value="1 500 000 Ar", h=15)
    p.field(x + 30 + 2 * c3, yy + 10, c3, "Capital restant dû", "", value="900 000 Ar", h=15)
    yy += 44
    section(yy, "Impayé")
    p.field(x + 14, yy + 10, c3, "Capital", "", value="300 000 Ar", h=15)
    p.field(x + 22 + c3, yy + 10, c3, "Intérêts", "", value="45 000 Ar", h=15)
    p.field(x + 30 + 2 * c3, yy + 10, c3, "Pénalités", "0 Ar", h=15)
    p.field(x + 14, yy + 38, c2, "Plus ancienne échéance impayée", "", value="05/11/2026", h=15)
    p.rect(x + 22 + c2, yy + 42, c2, 15, fill=C["bg"], r=4)
    p.text(x + 30 + c2, yy + 52, "Retard calculé : 28 jours · total 345 000 Ar", 5.9, "UI-SB", C["text"])
    yy += 72
    section(yy, "Suivi")
    p.field(x + 14, yy + 10, c2, "Agence", "", value="Antsirabe", h=15)
    p.field(x + 22 + c2, yy + 10, c2, "Agent responsable", "", value="Rado A. (vous)", h=15)
    p.rect(x + 14, yy + 36, w - 28, 22, fill=C["info_light"], r=4)
    p.para(x + 22, yy + 45, "Agent : agence et agent remplis d'office. Les paiements de ce dossier s'enregistrent "
           "dans sa fiche ; si un import contient plus tard ce n° de prêt, l'import prend le relais.",
           w - 44, 5.6, "UI", C["info"], 7, 2)
    bouton2(p, x + w - 178, y + h - 26, 70, "Annuler", False)
    bouton2(p, x + w - 102, y + h - 26, 88, "Créer le dossier")


def m_fiche_manuelle(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/dossiers/AV-2026-014", "Impayés")
    p.text(14, y0 + 15, "← Impayés", 6.4, "UI-SB", C["primary"])
    p.text(14, y0 + 31, "Rakotomalala Nirina", 12, "UI-B")
    x = 14 + sw("Rakotomalala Nirina", "UI-B", 12) + 8
    x += badge_retard(p, x, y0 + 22, 28) + 4
    p.badge(x, y0 + 22, "Saisi à la main", C["bg"], C["text"])
    p.text(14, y0 + 42, "Prêt AV-2026-014 · Agence Antsirabe · créé par Rado A. le 03/12/2026", 6.2, "UI", C["muted"])
    bouton2(p, p.w - 250, y0 + 24, 94, "Enregistrer un paiement")
    bouton2(p, p.w - 152, y0 + 24, 50, "Modifier", False)
    bouton2(p, p.w - 98, y0 + 24, 84, "Marquer régularisé", False)
    # fenêtre de paiement ouverte
    lw = 200
    y = y0 + 54
    carte(p, 14, y, lw, 182, "Enregistrer un paiement")
    p.field(24, y + 30, lw - 20, "Montant", "", value="150 000 Ar", h=15, focus=True)
    p.field(24, y + 60, (lw - 28) / 2, "Date", "", value="03/12/2026", h=15)
    p.text(32 + (lw - 28) / 2, y + 60, "Moyen", 6.3, "UI-SB", C["text"])
    xx = 32 + (lw - 28) / 2
    for i, t in enumerate(("Espèces", "MVola")):
        xx += puce_filtre(p, xx, y + 66, t, i == 1) + 3
    p.field(24, y + 92, lw - 20, "Référence (facultatif)", "", value="MVola 26120314", h=15)
    p.rect(24, y + 118, lw - 20, 26, fill=C["success_light"], r=4)
    p.para(30, y + 128, "Impayé après paiement : 207 000 Ar. La promesse du 05/12 sera marquée tenue en partie.",
           lw - 32, 5.6, "UI", C["success"], 7, 2)
    bouton2(p, 24, y + 154, lw - 20, "Enregistrer le paiement")
    # historique
    x = 14 + lw + 8
    rw = p.w - x - 14
    carte(p, x, y, rw, p.h - y - 10, "Historique du dossier")
    evts = [(C["success"], "Paiement enregistré : 150 000 Ar (MVola)", "Réf. MVola 26120314 · impayé ramené à 207 000 Ar.",
             "Rado A. · 03/12/2026 16:20"),
            (C["muted"], "Dossier modifié", "Téléphone : 034 55 210 87 → 032 41 877 06 ; pénalités : 0 → 12 000 Ar.",
             "Fara R. (superviseur) · 03/12/2026 11:05"),
            (C["info"], "Appel · client joint · promesse", "Promet 200 000 Ar le 05/12 après la paie.",
             "Rado A. · 03/12/2026 09:40"),
            (C["muted"], "Dossier créé à la main", "Avance sur salaire hors logiciel bancaire.", "Rado A. · 03/12/2026 08:55")]
    yy = y + 30
    for i, (col, t, d, qui) in enumerate(evts):
        puce(p, x + 16, yy + 2, col, 3.2)
        if i < len(evts) - 1:
            p.line(x + 16, yy + 6, x + 16, yy + 38, C["border"], 0.8)
        p.text(x + 26, yy + 4, t, 6.6, "UI-SB")
        p.para(x + 26, yy + 13, d, rw - 40, 5.9, "UI", C["text"], 7.5, 2)
        p.text(x + 26, yy + 29, qui, 5.5, "UI", C["muted"])
        yy += 42


def photo_identite(p, x, y, t, rond=True):
    """Photo d'identité fictive (silhouette) découpée dans un cercle ou un carré arrondi."""
    c = p.c
    c.saveState()
    pth = c.beginPath()
    if rond:
        pth.circle(x + t / 2, p.h - y - t / 2, t / 2)
    else:
        pth.roundRect(x, p.h - y - t, t, t, t * 0.12)
    c.clipPath(pth, stroke=0, fill=0)
    p.rect(x, y, t, t, fill=HexColor("#CBD5E1"))
    p.circle(x + t / 2, y + t * 0.40, t * 0.19, fill=HexColor("#64748B"))
    p.circle(x + t / 2, y + t * 1.02, t * 0.42, fill=HexColor("#64748B"))
    c.restoreState()


def vignette(p, x, y, w, h, genre):
    """Aperçu d'une pièce jointe : photo, carte d'identité, document PDF, reçu ou photo de visite."""
    p.rect(x, y, w, h, fill=C["bg"], r=4)
    if genre == "photo":
        photo_identite(p, x + w / 2 - h * 0.4, y + h * 0.1, h * 0.8, rond=False)
    elif genre == "cin":
        p.rect(x + 10, y + 12, w - 20, h - 24, fill=white, stroke=C["border"], r=3)
        photo_identite(p, x + 15, y + 18, h - 36, rond=False)
        p.bars(x + 21 + h - 36, y + 21, [w - 50 - (h - 36), w - 60 - (h - 36), w - 56 - (h - 36)], C["border"], 2.5, 6)
    elif genre == "cin_verso":
        p.rect(x + 10, y + 12, w - 20, h - 24, fill=white, stroke=C["border"], r=3)
        p.bars(x + 16, y + 19, [w - 34, w - 44, w - 38, w - 50], C["border"], 2.5, 6)
    elif genre == "pdf":
        p.rect(x + w / 2 - 16, y + 8, 32, h - 16, fill=white, stroke=C["border"], r=2)
        p.bars(x + w / 2 - 11, y + 15, [22, 18, 22, 14], C["border"], 2, 5)
        p.rect(x + w / 2 - 12, y + h - 22, 24, 9, fill=C["danger"], r=2)
        p.text(x + w / 2, y + h - 15.6, "PDF", 5.5, "UI-B", white, "center")
    elif genre == "visite":
        p.rect(x, y, w, h, fill=HexColor("#BAE6FD"), r=4)
        p.rect(x, y + h * 0.68, w, h * 0.32, fill=HexColor("#86EFAC"))
        d = min(20, w * 0.32)
        p.rect(x + w / 2 - d * 0.8, y + h * 0.40, d * 1.6, h * 0.34, fill=HexColor("#FDE68A"))
        for (x1, y1, x2, y2) in ((x + w / 2 - d, y + h * 0.42, x + w / 2, y + h * 0.18),
                                 (x + w / 2, y + h * 0.18, x + w / 2 + d, y + h * 0.42)):
            p.line(x1, y1, x2, y2, HexColor("#B45309"), max(1, d / 9))
        p.rect(x + w / 2 - d * 0.2, y + h * 0.56, d * 0.4, h * 0.18, fill=HexColor("#92400E"))
    elif genre == "recu":
        p.rect(x + w / 2 - 18, y + 6, 36, h - 12, fill=white, stroke=C["border"], r=2)
        p.rect(x + w / 2 - 13, y + 11, 26, 7, fill=HexColor("#FDE047"), r=1.5)
        p.bars(x + w / 2 - 13, y + 23, [26, 20, 26, 16], C["border"], 2, 5)


def m_pieces(p):
    y0 = tool_shell(p, "recouvrement.tahiry.mg/dossiers/P-2025-0871/pieces", "Impayés")
    p.text(14, y0 + 15, "← Impayés", 6.4, "UI-SB", C["primary"])
    photo_identite(p, 14, y0 + 20, 30)
    p.text(52, y0 + 31, "Rasoanirina Lalao", 12, "UI-B")
    x = 52 + sw("Rasoanirina Lalao", "UI-B", 12) + 8
    badge_retard(p, x, y0 + 22, 64)
    p.text(52, y0 + 44, "Client C-004512 · Prêt P-2025-0871 · Agence Antsirabe · Agent : Rado A.", 6.2, "UI", C["muted"])
    bouton2(p, p.w - 112, y0 + 24, 98, "+ Ajouter une pièce")
    y = y0 + 58
    x = 14
    for i, t in enumerate(("Historique", "Pièces jointes (7)")):
        on = i == 1
        p.text(x, y + 9, t, 7, "UI-SB" if on else "UI", C["primary_dark"] if on else C["text"])
        if on:
            p.rect(x, y + 14, sw(t, "UI-SB", 7), 2, fill=C["primary"])
        x += sw(t, "UI-SB", 7) + 18
    p.line(14, y + 16, p.w - 14, y + 16)
    pieces = [("photo", "Photo d'identité", "actuelle · affichée sur la fiche", "Rado A. · 12/03/2025"),
              ("cin", "CIN recto", "image · 840 Ko", "Rado A. · 12/03/2025"),
              ("cin_verso", "CIN verso", "image · 790 Ko", "Rado A. · 12/03/2025"),
              ("pdf", "Contrat de prêt", "PDF · 4 pages · 1,2 Mo", "Hery R. · 15/03/2025"),
              ("visite", "Photo de la visite", "liée à la relance du 07/11", "Rado A. · 07/11/2026"),
              ("recu", "Reçu de paiement", "versement du 02/10", "Rado A. · 02/10/2026"),
              ("pdf", "Mise en demeure signée", "PDF · 1 page · 310 Ko", "Fara R. · 02/12/2026")]
    cw = (p.w - 28 - 3 * 8) / 4
    ch = 104
    for i, piece in enumerate(pieces + [None]):
        cx, cy = 14 + (i % 4) * (cw + 8), y + 24 + (i // 4) * (ch + 8)
        if piece is None:
            p.rect(cx, cy, cw, ch, fill=C["primary_light"], stroke=C["primary"], r=6, alpha=0.6)
            p.circle(cx + cw / 2, cy + 30, 11, fill=C["primary"])
            p.rect(cx + cw / 2 - 5.5, cy + 26, 11, 8, fill=white, r=1.5)
            p.circle(cx + cw / 2, cy + 30, 2.4, fill=C["primary"])
            p.text(cx + cw / 2, cy + 56, "Prendre une photo", 6.6, "UI-B", C["primary_dark"], "center")
            p.text(cx + cw / 2, cy + 66, "ou choisir un fichier", 6, "UI", C["primary_dark"], "center")
            p.text(cx + cw / 2, cy + 82, "JPEG, PNG, WebP ou PDF", 5.4, "UI", C["muted"], "center")
            p.text(cx + cw / 2, cy + 91, "5 Mo maximum par fichier", 5.4, "UI", C["muted"], "center")
            continue
        genre, t, d, qui = piece
        carte(p, cx, cy, cw, ch)
        vignette(p, cx + 6, cy + 6, cw - 12, 58, genre)
        p.text(cx + 8, cy + 75, t, 6.5, "UI-SB")
        p.text(cx + 8, cy + 85, d, 5.5, "UI", C["muted"])
        p.text(cx + 8, cy + 96, qui, 5.3, "UI", C["muted"])
    p.text(14, p.h - 8, "Fichiers privés : ouverts seulement depuis l'outil, par les personnes qui voient le dossier ; "
           "chaque ouverture est journalisée.", 5.8, "UI-I", C["muted"])


# ---------------------------------------------------------------- page de garde et pied de page
def on_cover(c, d):
    pw, ph = A4
    c.saveState()
    c.setFillColor(RC["orange"]); c.rect(0, ph - 150 * mm, pw, 150 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.setFillAlpha(0.10); c.circle(pw - 30 * mm, ph - 30 * mm, 70 * mm, fill=1, stroke=0)
    c.setFillColor(C["primary"]); c.setFillAlpha(0.25); c.circle(25 * mm, ph - 135 * mm, 45 * mm, fill=1, stroke=0)
    c.setFillAlpha(1)
    c.setFillColor(C["primary"]); c.rect(0, ph - 152 * mm, pw, 2 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.roundRect(22 * mm, ph - 42 * mm, 14 * mm, 14 * mm, 3.5 * mm, fill=1, stroke=0)
    c.setFillColor(RC["orange"]); c.setFont("UI-B", 15); c.drawCentredString(29 * mm, ph - 37.6 * mm, "RC")
    c.setFillColor(white); c.setFont("UI-B", 16); c.drawString(40 * mm, ph - 35 * mm, "Recouvrement")
    c.setFont("UI", 9); c.drawString(40 * mm, ph - 40.5 * mm, "par Tahiry")
    c.setFont("UI-SB", 9.5); c.setFillColor(HexColor("#FFEDD5"))
    c.drawString(22 * mm, ph - 72 * mm, "C A H I E R   D E S   C H A R G E S")
    c.setFillColor(white); c.setFont("UI-B", 36); c.drawString(22 * mm, ph - 90 * mm, "Outil Recouvrement")
    c.setFont("UI", 14)
    c.drawString(22 * mm, ph - 101 * mm, "Suivi des impayés, relances et promesses de paiement")
    c.drawString(22 * mm, ph - 108 * mm, "pour les institutions de microfinance et les banques")
    x = 22 * mm
    for lbl, hx, _ in TRANCHES:
        c.setFillColor(HexColor(hx)); c.roundRect(x, ph - 134 * mm, 24 * mm, 9 * mm, 2.5 * mm, fill=1, stroke=0)
        c.setFillColor(white if hx not in ("#FBBF24", "#F59E0B") else C["ink"]); c.setFont("UI-B", 9)
        c.drawCentredString(x + 12 * mm, ph - 130.6 * mm, lbl)
        x += 27 * mm
    rows = [("Projet", "Plateforme Tahiry : outil Recouvrement"),
            ("Document", "Cahier des charges fonctionnel de l'outil"),
            ("Version", "0.3 : proposition à valider (saisie à la main, photos et pièces jointes)"),
            ("Date", "3 décembre 2026"),
            ("Rédigé par", "À compléter"),
            ("Validé par", "À compléter")]
    y = 95 * mm
    c.setFillColor(C["ink"]); c.setFont("UI-B", 11); c.drawString(22 * mm, y, "Informations du document")
    y -= 8 * mm
    for k, v in rows:
        c.setStrokeColor(C["border"]); c.setLineWidth(0.5); c.line(22 * mm, y - 2.5 * mm, pw - 22 * mm, y - 2.5 * mm)
        c.setFillColor(C["muted"]); c.setFont("UI", 9); c.drawString(22 * mm, y, k)
        c.setFillColor(C["ink"]); c.setFont("UI-SB", 9.5); c.drawString(60 * mm, y, v)
        y -= 8.5 * mm
    c.setFillColor(C["muted"]); c.setFont("UI-I", 8)
    c.drawString(22 * mm, 18 * mm, "Les maquettes sont indicatives (données fictives) et seront affinées pendant le développement.")
    c.restoreState()


def on_page(c, d):
    pw, ph = A4
    c.saveState()
    c.setFillColor(RC["orange"]); c.roundRect(20 * mm, ph - 14.2 * mm, 4.5 * mm, 4.5 * mm, 1.1 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.setFont("UI-B", 5.5); c.drawCentredString(22.25 * mm, ph - 12.9 * mm, "RC")
    c.setFillColor(C["ink"]); c.setFont("UI-SB", 8)
    c.drawString(26.5 * mm, ph - 13 * mm, "Cahier des charges · Outil Recouvrement")
    c.setFillColor(C["muted"]); c.setFont("UI", 8); c.drawRightString(pw - 20 * mm, ph - 13 * mm, "v0.3 · décembre 2026")
    c.setStrokeColor(C["border"]); c.setLineWidth(0.6); c.line(20 * mm, ph - 16 * mm, pw - 20 * mm, ph - 16 * mm)
    c.line(20 * mm, 14 * mm, pw - 20 * mm, 14 * mm)
    c.setFont("UI", 7.5); c.drawString(20 * mm, 9.5 * mm, "Document confidentiel : diffusion restreinte")
    c.setFillColor(C["primary_dark"]); c.setFont("UI-SB", 8); c.drawRightString(pw - 20 * mm, 9.5 * mm, "Page %d" % d.page)
    c.restoreState()


A_VALIDER = '<font color="#C2410C"><b>[À valider]</b></font>'


# ---------------------------------------------------------------- contenu
def build():
    doc = Doc(OUT, pagesize=A4, leftMargin=20 * mm, rightMargin=20 * mm, topMargin=22 * mm, bottomMargin=20 * mm,
              title="Cahier des charges : outil Recouvrement", author="Tahiry", subject="Outil Recouvrement de Tahiry")
    fr = Frame(doc.leftMargin, doc.bottomMargin, doc.width, doc.height, id="f", leftPadding=0, rightPadding=0,
               topPadding=0, bottomPadding=0)
    doc.addPageTemplates([PageTemplate("cover", [fr], onPage=on_cover), PageTemplate("main", [fr], onPage=on_page)])
    S = [NextPageTemplate("main"), PageBreak()]

    S.append(Paragraph("Sommaire", ss["H1"].clone("toc_t")))
    toc = TableOfContents()
    toc.levelStyles = [ParagraphStyle("t0", fontName="UI-SB", fontSize=10, leading=17, textColor=C["ink"]),
                       ParagraphStyle("t1", fontName="UI", fontSize=8.8, leading=13.5, leftIndent=14, textColor=C["text"])]
    S += [toc, PageBreak()]

    # 1. Présentation
    S.append(H1("1. Présentation"))
    S.append(H2("1.1 Objectif"))
    S.append(B("Aider une institution de microfinance (IMF) ou une banque à <b>suivre et récupérer ses crédits en "
               "retard</b> : savoir chaque matin quels dossiers traiter, garder la trace de chaque relance et de chaque "
               "promesse du client, et mesurer les résultats par agence et par agent."))
    S += note("Recouvrement ne remplace pas le logiciel bancaire (Mifos, Musoni, Orango, Excel…). Les crédits et les "
              "paiements restent gérés dans ce logiciel ; Recouvrement en reçoit une copie à jour et y ajoute le suivi "
              "des relances.", "accent")
    S.append(H2("1.2 Périmètre"))
    S += tbl([["Inclus (V1)", "Hors V1"],
              ["Import de l'état des impayés (CSV, Excel)", "Connexion directe au logiciel bancaire (API)"],
              ["Création et modification de dossiers à la main, saisie des paiements", "Encaissement en ligne (MVola, Orange Money) depuis l'outil"],
              ["Photo d'identité du débiteur et pièces jointes (CIN, contrat, reçus, photos de visite)", "Lecture automatique des CIN (reconnaissance de texte)"],
              ["Liste des impayés, fiche dossier, affectation aux agents", "Envoi de SMS par l'outil (abandonné le 02/12/2026)"],
              ["Relances (appel, visite, courrier…), promesses de paiement", "Calcul des pénalités de retard (importées telles quelles)"],
              ["Lettres de relance en PDF, tableau de bord, rapports", "Contentieux et procédures judiciaires"],
              ["Connexion unique, droits et coupure d'accès par le portail (déjà en place)", "Application mobile native (le site s'adapte au téléphone)"]],
             [W * 0.5, W * 0.5])

    # 2. Utilisateurs
    S.append(H1("2. Utilisateurs et rôles"))
    S.append(B("Les rôles et l'agence de chaque personne sont attribués dans le portail Tahiry (écran Utilisateurs, "
               "rôles de l'outil <i>recouvrement</i>) et transmis à l'outil à chaque connexion."))
    S += tbl([["Rôle", "Ce qu'il fait"],
              ["Administrateur", "Tout, plus les paramètres (tranches, tolérance, escalade, modèles de lettres) et les imports"],
              ["Superviseur", "Voit tous les dossiers de ses agences, affecte les dossiers aux agents, voit les rapports"],
              ["Agent", "Voit ses dossiers, enregistre les relances et les promesses, imprime les lettres"],
              ["Lecture", "Consulte les dossiers et les rapports, sans rien modifier"]], [W * 0.22, W * 0.78])
    S.append(H2("2.1 Droits par écran"))
    ok, non, sien = "✓", "—", "ses dossiers"
    S += tbl([["Écran ou action", "Administrateur", "Superviseur", "Agent", "Lecture"],
              ["Tableau de bord", ok, "ses agences", sien, ok],
              ["Impayés, fiche dossier", ok, "ses agences", sien, ok],
              ["Enregistrer une relance ou une promesse", ok, ok, sien, non],
              ["Créer ou modifier un dossier saisi à la main", ok, "ses agences", "son agence", non],
              ["Enregistrer un paiement (dossier saisi à la main)", ok, "ses agences", sien, non],
              ["Voir la photo et les pièces jointes", ok, "ses agences", sien, ok],
              ["Ajouter une photo ou une pièce jointe", ok, "ses agences", sien, non],
              ["Supprimer une pièce jointe (avec motif)", ok, non, non, non],
              ["Affecter des dossiers", ok, "ses agences", non, non],
              ["Imprimer des lettres", ok, ok, sien, non],
              ["Rapports et exports", ok, "ses agences", non, ok],
              ["Importer l'état des impayés", ok, non, non, non],
              ["Paramètres", ok, non, non, non]], [W * 0.36, W * 0.16, W * 0.16, W * 0.16, W * 0.16])

    # 3. Données
    S.append(H1("3. Données : import et saisie à la main"))
    S.append(B("Les dossiers arrivent de deux façons : par <b>import</b> du logiciel bancaire (cas principal) ou par "
               "<b>saisie à la main</b> (section 3.3)."))
    S.append(B(A_VALIDER + " Proposition pour la V1 : l'administrateur importe chaque jour ou chaque semaine un "
               "fichier <b>CSV ou Excel</b> exporté du logiciel bancaire (« état des impayés »)."))
    S += L(["Chaque import <b>remplace l'état</b> des dossiers : un prêt absent du nouveau fichier est <b>régularisé</b> "
            "(sorti des impayés) ; un montant impayé qui baisse est enregistré comme <b>paiement constaté</b>.",
            "<b>Aperçu avant validation</b> et rapport d'erreurs ligne par ligne, comme l'import d'utilisateurs du portail : "
            "rien n'est modifié tant que l'administrateur n'a pas validé.",
            "Noms de colonnes souples (« N° prêt », « numero_pret », « Prêt »…), séparateur « ; » ou « , », fichiers Excel.",
            "Plus tard : connexion directe au logiciel bancaire (API), selon le logiciel du client."])
    S.append(H2("3.1 Colonnes attendues"))
    S += tbl([["Colonne", "Obligatoire", "Exemple"],
              ["Numéro de prêt", "Oui", "P-2025-0871"], ["Numéro et nom du client", "Oui", "C-004512 · Rasoanirina Lalao"],
              ["Agence", "Oui", "Antsirabe (doit exister dans le portail)"],
              ["Montant impayé (capital, intérêts, pénalités)", "Oui (au moins le total)", "520 000 / 86 000 / 24 000"],
              ["Date de la plus ancienne échéance impayée", "Oui", "29/09/2026 (donne les jours de retard)"],
              ["Téléphone, adresse", "Non", "034 12 345 67 · Lot IVB 12"],
              ["Produit, date de déblocage, montant prêté, capital restant dû", "Non", "Crédit commerce · 15/03/2025 · 3 000 000"],
              ["Agent de crédit", "Non", "Rado A. (sinon : affectation dans l'outil)"]], [W * 0.46, W * 0.18, W * 0.36])
    S += fig(Mock(W, 300, m_import), "Maquette 1 : vérification d'un import avant validation", title="3.2 Écran d'import",
             notes=["Les tuiles résument l'effet de l'import avant de le valider : rien n'est enregistré à ce stade.",
                    "Les lignes à corriger sont ignorées ; le rapport CSV permet de les corriger dans le fichier d'origine."])
    S.append(H2("3.3 Saisie à la main"))
    S.append(B("Un dossier peut aussi être créé à la main : petite IMF sans logiciel capable d'exporter, créance hors du "
               "logiciel bancaire (avance au personnel, dossier repris d'une autre agence), ou dossier urgent à suivre avant "
               "le prochain import."))
    S += L(["<b>Qui</b> : administrateur, superviseur (ses agences) et agent. Pour un agent, l'agence et l'agent "
            "responsable sont remplis d'office (lui-même).",
            "<b>Doublons</b> : création refusée si le numéro de prêt existe déjà dans l'organisation.",
            "<b>Modification</b> : un dossier saisi à la main se corrige (montants, téléphone, adresse, échéance) ; chaque "
            "modification est inscrite dans l'historique du dossier avec l'ancienne et la nouvelle valeur, l'auteur et la date.",
            "<b>Paiements</b> : sans import pour les constater, ils s'enregistrent dans la fiche (montant, date, moyen : "
            "espèces, MVola, Orange Money, Airtel Money, virement, chèque ; référence facultative). Ils réduisent "
            "l'impayé et servent à marquer les promesses tenues ou rompues.",
            "<b>Clôture</b> : bouton « Marquer comme régularisé » quand l'impayé est soldé (proposé automatiquement à zéro).",
            "<b>Passage à l'import</b> : si un import contient plus tard le même numéro de prêt, le dossier devient « suivi "
            "par import » : l'import fait foi pour les montants, l'historique (relances, promesses, paiements) est conservé.",
            "Les dossiers d'un import ne se modifient pas à la main : leurs montants viennent du logiciel bancaire."])
    S += fig(Mock(W, 392, m_nouveau_dossier), "Maquette 2 : création d'un dossier à la main (ici par un agent)",
             notes=["Jours de retard et total de l'impayé calculés pendant la saisie.",
                    "Le badge « Saisi à la main » distingue ces dossiers dans la liste et dans les filtres."])
    S += fig(Mock(W, 318, m_fiche_manuelle), "Maquette 3 : fiche d'un dossier saisi à la main : paiement, modification, historique",
             notes=["Le superviseur a corrigé le téléphone et les pénalités : l'historique garde l'ancienne et la nouvelle valeur.",
                    "Le paiement MVola réduit l'impayé et met à jour la promesse en cours."])
    S.append(H2("3.4 Photo d'identité et pièces jointes"))
    S.append(B("Chaque débiteur peut avoir une <b>photo d'identité</b>, et chaque dossier des <b>pièces jointes</b>. "
               "Elles ne viennent jamais de l'import : on les ajoute dans la fiche, depuis un ordinateur ou en prenant la "
               "photo directement avec le téléphone."))
    S += tbl([["Pièce", "Usage"],
              ["Photo d'identité", "Reconnaître le client lors d'une visite ; affichée sur la fiche et dans la file du jour. "
               "Une seule photo actuelle par débiteur (les précédentes restent dans l'historique)."],
              ["CIN (recto, verso)", "Vérifier l'identité ; joindre à une mise en demeure ou à un dossier de contentieux"],
              ["Contrat de prêt, garanties", "Montrer les engagements signés (PDF ou photo)"],
              ["Photo de visite", "Preuve de passage, jointe directement à la relance « Visite »"],
              ["Reçu, bordereau", "Preuve d'un paiement saisi à la main (reçu, capture MVola)"],
              ["Courrier signé", "Lettre de relance ou mise en demeure remise et signée par le client"]],
             [W * 0.26, W * 0.74])
    S += L(["<b>Formats</b> : JPEG, PNG, WebP ou PDF ; 5 Mo maximum par fichier. Sur téléphone, les photos sont réduites "
            "avant l'envoi (environ 1 600 pixels) pour passer en 3G.",
            "<b>Type de pièce</b> choisi à l'ajout (liste ci-dessus) ; une pièce peut être rattachée à une relance ou à un paiement.",
            "<b>Données personnelles</b> (loi malgache n° 2014-038) : stockage privé, jamais de lien public ; ouverture "
            "réservée aux personnes qui voient le dossier ; chaque ouverture et chaque téléchargement est journalisé.",
            "<b>Suppression</b> : administrateur seulement, avec un motif ; la trace reste dans l'historique.",
            A_VALIDER + " <b>Durée de conservation</b> : pièces supprimées automatiquement 5 ans après la régularisation "
            "du dossier (à aligner sur la politique de l'institution)."])
    S += fig(Mock(W, 372, m_pieces), "Maquette 4 : pièces jointes d'un dossier",
             notes=["La photo d'identité apparaît aussi dans l'en-tête de la fiche et dans la file du jour sur téléphone.",
                    "Un clic ouvre la pièce en grand (image) ou dans le lecteur PDF du navigateur."])

    # 4. Écrans
    S.append(PageBreak())
    S.append(H1("4. Écrans"))
    S.append(B("Les onglets de l'en-tête de l'outil (déjà en place) donnent accès aux écrans. Le sélecteur d'applications "
               "Tahiry, en haut à droite, permet de passer aux autres outils sans se reconnecter."))
    S += fig(Mock(W, 326, m_tableau_de_bord), "Maquette 5 : tableau de bord (page d'accueil de l'outil)",
             title="4.1 Tableau de bord",
             notes=["PAR 30 et PAR 90 : part du capital restant dû des prêts en retard de plus de 30 et 90 jours.",
                    "« À faire aujourd'hui » renvoie vers la liste filtrée correspondante.",
                    "Superviseur : ses agences seulement ; agent : ses propres dossiers."])
    S += fig(Mock(W, 362, m_impayes), "Maquette 6 : liste des impayés, triée par priorité", title="4.2 Impayés",
             notes=["Filtres par tranche de retard (couleurs de la charte), agence, agent, ancienneté de la dernière action.",
                    "Cases à cocher et « Affecter » : le superviseur attribue des dossiers à un agent, un par un ou par lot.",
                    "« + Nouveau dossier » : saisie à la main (section 3.3). Export Excel de la liste filtrée."])
    S += fig(Mock(W, 352, m_fiche), "Maquette 7 : fiche d'un dossier importé et son historique", title="4.3 Fiche d'un dossier",
             notes=["L'historique mélange les actions des agents, les lettres imprimées et les événements automatiques "
                    "(paiement constaté, promesse rompue) : on voit toute la vie du dossier au même endroit.",
                    "Le numéro de téléphone s'appelle d'un clic sur mobile. Onglet « Pièces jointes » : maquette 4."])
    S += fig(Mock(W, 322, m_modale_relance), "Maquette 8 : enregistrement d'une relance avec promesse et photo",
             title="4.4 Enregistrer une relance",
             notes=["Une relance est datée et signée automatiquement ; elle ne se modifie plus ensuite (traçabilité).",
                    "Choisir « Promesse de paiement » fait apparaître le montant et la date promis.",
                    "Une photo (visite, reçu) peut être jointe à la relance ; elle apparaît aussi dans les pièces jointes."])
    S += fig(Mock(W, 280, m_promesses), "Maquette 9 : promesses de paiement", title="4.5 Promesses",
             notes=["Une promesse est tenue si un paiement au moins égal au montant promis est constaté à l'import ou "
                    "enregistré à la main avant la date promise plus la tolérance (3 jours par défaut), rompue sinon.",
                    "Une promesse rompue remet le dossier en tête de la file de l'agent."])
    S += fig(Mock(W, 300, m_lettre), "Maquette 10 : impression des lettres de relance", title="4.6 Relances et lettres",
             notes=["Trois modèles : 1re relance, 2e relance, mise en demeure ; logo et coordonnées de l'institution repris du portail.",
                    "Impression par lot : un seul PDF, une page par dossier."])
    S += fig(Mock(W, 290, m_rapports), "Maquette 11 : rapports de performance", title="4.7 Rapports",
             notes=["Montant récupéré, nombre de relances et taux de promesses tenues par agent et par agence.",
                    "Évolution du PAR d'un import à l'autre ; export Excel."])
    S += fig(Mock(W, 330, m_mobile), "Maquette 12 : l'agent sur le terrain (téléphone, largeur 360 px)",
             title="4.8 Utilisation sur téléphone",
             notes=["Les agents travaillent souvent en déplacement : la file du jour et l'enregistrement d'une relance "
                    "doivent tenir sur un écran de téléphone, avec une connexion 3G.",
                    "Le bouton vert appelle le client ; le résultat de l'appel s'enregistre en trois touches.",
                    "La photo d'identité aide l'agent à reconnaître le client ; la photo de visite se prend avec l'appareil du téléphone."])
    S.append(H2("4.9 Paramètres (administrateur)"))
    S += L(["Tranches de retard, délai de tolérance des promesses, règles d'escalade.",
            "Modèles de lettres : texte avec champs (nom du client, montant, jours de retard, agence…).",
            "Historique des imports : date, auteur, fichier, résumé."])

    # 5. Règles
    S.append(PageBreak())
    S.append(H1("5. Règles de gestion"))
    S.append(H2("5.1 Escalade"))
    S.append(B(A_VALIDER + " Valeurs proposées, modifiables dans les paramètres :"))
    S += tbl([["Jours de retard", "Action proposée", "Qui"],
              ["1 à 14", "Appel ou SMS envoyé par l'agent depuis son téléphone", "Agent"],
              ["15", "Lettre de 1re relance", "Agent"],
              ["30", "Lettre de 2e relance et visite", "Agent"],
              ["60", "Mise en demeure", "Agent, validée par le superviseur"],
              ["90", "Dossier signalé au superviseur (décision : rééchelonnement, contentieux…)", "Superviseur"]],
             [W * 0.18, W * 0.57, W * 0.25])
    S.append(H2("5.2 Calculs"))
    S += L(["<b>Jours de retard</b> = date du jour − date de la plus ancienne échéance impayée.",
            "<b>PAR 30</b> = capital restant dû des prêts en retard de plus de 30 jours ÷ capital restant dû de tout le "
            "portefeuille importé (même calcul à 90 jours pour le PAR 90).",
            "<b>Priorité</b> = jours de retard × montant impayé, relevée si une promesse a été rompue.",
            "<b>Paiement constaté</b> = baisse du montant impayé entre deux imports (ou sortie du prêt des impayés) ; "
            "pour un dossier saisi à la main : paiement enregistré dans la fiche."])
    S.append(H2("5.3 Sécurité et traçabilité"))
    S += L(["Une organisation ne voit jamais les dossiers d'une autre (cloisonnement par le code organisation du portail).",
            "Agent : ses dossiers ; superviseur : ses agences ; administrateur et lecture : toute l'organisation.",
            "Toute action (relance, promesse, affectation, import, lettre, paiement, modification) est horodatée, "
            "attribuée et non modifiable ; un paiement saisi par erreur s'annule par une écriture d'annulation motivée.",
            "Photos et pièces jointes : stockage privé, ouverture journalisée, suppression motivée par un administrateur.",
            "Accès coupé immédiatement quand le portail désactive la personne ou l'abonnement (webhooks, déjà en place).",
            "Montants en Ariary entiers, dates en heure de Madagascar, interface en français (malagasy ensuite)."])

    # 6. Données
    S.append(H1("6. Modèle de données (base de l'outil)"))
    S += tbl([["Table", "Contenu"],
              ["imports", "Fichier, auteur, date, résumé (mis à jour, nouveaux, régularisés, erreurs)"],
              ["debiteurs", "Numéro client, nom, téléphone, adresse, photo d'identité actuelle (un débiteur peut avoir plusieurs prêts)"],
              ["dossiers", "Organisation, agence, prêt, débiteur, montants, jours de retard, agent affecté, statut (en retard, régularisé), "
               "origine (import ou saisie à la main), auteur de la création"],
              ["etats_dossiers", "Copie des montants à chaque import : sert aux paiements constatés et aux courbes du PAR"],
              ["relances", "Dossier, type, résultat, commentaire, auteur, date"],
              ["promesses", "Dossier, relance d'origine, montant, date promise, statut (en cours, tenue, tenue en partie, rompue)"],
              ["paiements", "Paiements des dossiers saisis à la main : montant, date, moyen, référence, auteur, annulation éventuelle"],
              ["modifications", "Modifications d'un dossier saisi à la main : champ, ancienne et nouvelle valeur, auteur, date"],
              ["lettres", "Dossier, modèle, auteur, date d'impression"],
              ["pieces", "Dossier ou débiteur, relance ou paiement éventuel, type, nom, taille, emplacement privé, auteur, date, "
               "suppression motivée"],
              ["consultations_pieces", "Qui a ouvert ou téléchargé quelle pièce, et quand"],
              ["affectations", "Historique des agents responsables de chaque dossier"],
              ["parametres", "Tranches, tolérance, escalade et modèles de lettres de l'organisation"]],
             [W * 0.2, W * 0.8])
    S.append(B("Comme le portail : tables et colonnes en français sans accents (<i>cree_le</i>, <i>organisation_code</i>), "
               "base MySQL dédiée <i>tahiry_recouvrement</i>, aucune donnée bancaire partagée avec les autres outils."))

    # 7. Charte
    S.append(PageBreak())
    S.append(H1("7. Charte graphique de l'outil"))
    S.append(B("Recouvrement suit la charte du portail Tahiry (police, composants, vert des actions) et y ajoute "
               "<b>sa couleur d'identité orange</b> et une <b>échelle de couleurs pour les tranches de retard</b>."))
    S.append(H2("7.1 Identité de l'outil"))
    S.append(m_swatches([("Orange RC", "#EA580C", "Icône « RC », onglet actif, en-tête"),
                         ("Orange foncé", "#C2410C", "Survol des éléments d'identité"),
                         ("Orange texte", "#9A3412", "Texte sur fond orange clair"),
                         ("Orange clair", "#FFEDD5", "Fond des mises en avant de l'outil")]))
    S.append(Spacer(1, 6))
    S += note("L'orange est réservé à l'identité de l'outil : il ne sert jamais à signaler un retard ou une erreur, pour ne "
              "pas être confondu avec les tranches de retard. Le texte blanc sur l'orange (#EA580C) ne respecte pas le "
              "contraste AA pour les petits textes : le réserver aux icônes et aux textes gras de 14 px ou plus.", "accent")
    S.append(H2("7.2 Actions (couleurs du portail Tahiry)"))
    S.append(m_swatches([("Vert Ravinala", "#0F766E", "Boutons principaux, liens, élément sélectionné"),
                         ("Vert profond", "#115E59", "Survol, texte sur fond vert clair"),
                         ("Vert clair", "#CCFBF1", "Fond d'élément sélectionné, filtres actifs"),
                         ("Blanc", "#FFFFFF", "Boutons secondaires (bordure #E2E8F0)")]))
    S.append(H2("7.3 Tranches de retard"))
    S.append(m_swatches([(lbl, hx, use) for (lbl, hx, _), use in zip(TRANCHES, (
        "Léger · texte foncé", "Confirmé · texte foncé", "Sérieux · texte blanc",
        "Grave · texte blanc", "Douteux · texte blanc"))], cols=5))
    S.append(Spacer(1, 6))
    S.append(B("Utilisées pour les badges de jours de retard, les filtres de la liste et le graphique du tableau de bord. "
               "L'échelle va du clair au foncé pour rester lisible par les personnes daltoniennes et en impression noir et blanc."))
    S.append(H2("7.4 Statuts"))
    S.append(m_swatches([("Promesse en cours", "#2563EB", "Information : promesse à venir"),
                         ("Promesse tenue", "#16A34A", "Succès : paiement constaté, régularisé"),
                         ("À surveiller", "#D97706", "Promesse du jour ou tenue en partie"),
                         ("Promesse rompue", "#DC2626", "Erreur : à relancer en priorité")]))
    S.append(H2("7.5 Couleurs neutres"))
    S.append(m_swatches([("Encre", "#0F172A", "Titres, montants"), ("Texte", "#334155", "Texte courant"),
                         ("Gris secondaire", "#64748B", "Libellés, dates, aides"), ("Bordure", "#E2E8F0", "Cartes, séparateurs"),
                         ("Fond", "#F8FAFC", "Fond de page, en-têtes de tableau"), ("Blanc", "#FFFFFF", "Cartes, fenêtres, champs")]))
    S.append(H2("7.6 Typographie"))
    S.append(B("Police <b>Inter</b> (comme le portail), chiffres tabulaires pour les montants alignés à droite. "
               "Montants toujours suivis de « Ar », séparateur de milliers : espace (« 1 250 000 Ar »)."))
    S += fig(Mock(W, 196, m_typo), "Figure 1 : échelle typographique (commune au portail et aux outils)")

    # 8. Lots
    S.append(H1("8. Découpage en lots"))
    S += tbl([["Lot", "Contenu", "Maquettes"],
              ["1", "Base de données de l'outil, import (aperçu, erreurs, régularisations, paiements constatés), création et "
                    "modification de dossiers à la main, saisie des paiements, écran Impayés, fiche dossier, "
                    "enregistrement des relances, cloisonnement par rôle et agence", "1, 2, 3, 6, 7, 8"],
              ["2", "Promesses (tenues ou rompues automatiquement à l'import), file de travail de l'agent, affectation "
                    "des dossiers, photo d'identité et pièces jointes (prise de photo au téléphone), version téléphone", "4, 9, 12"],
              ["3", "Lettres de relance en PDF (modèles, impression par lot), tableau de bord, rapports et exports Excel", "5, 10, 11"],
              ["4", "Paramètres (tranches, tolérance, escalade, modèles), traduction malagasy", "—"]],
             [W * 0.08, W * 0.72, W * 0.2])

    # 9. Questions
    S.append(H1("9. Questions à trancher"))
    S += tbl([["Question", "Proposition par défaut"],
              ["Quel logiciel bancaire utilisent les clients ? Exemple de fichier « état des impayés » disponible ?",
               "Format générique (section 3.1) et fichier d'exemple fourni avec l'outil"],
              ["Fréquence de l'import ?", "Chaque jour ouvré, avant 8 h"],
              ["Règles d'escalade et tolérance des promesses ?", "15 / 30 / 60 / 90 jours ; 3 jours de tolérance"],
              ["Pénalités de retard : affichées ou calculées ?", "Affichées telles qu'importées"],
              ["Modèles de lettres utilisés aujourd'hui par une IMF ?", "Trois modèles fournis, modifiables par l'administrateur"],
              ["Durée de conservation des photos et pièces jointes ?", "5 ans après la régularisation du dossier"],
              ["Le rôle Lecture peut-il voir les CIN et la photo ?", "Oui (consultation journalisée)"]],
             [W * 0.55, W * 0.45])

    S.append(H1("Annexe : glossaire"))
    S += tbl([["Terme", "Définition"],
              ["IMF", "Institution de microfinance"],
              ["Débiteur", "Client qui doit de l'argent à l'institution (le créancier)"],
              ["CIN", "Carte d'identité nationale malgache"],
              ["Dossier saisi à la main", "Dossier créé dans l'outil, sans import ; ses paiements s'enregistrent dans sa fiche"],
              ["Impayé", "Somme due et non payée à la date prévue (capital, intérêts, pénalités)"],
              ["PAR 30 / PAR 90", "Portfolio at risk : part du portefeuille en retard de plus de 30 / 90 jours"],
              ["Promesse de paiement", "Engagement du client à payer un montant à une date donnée"],
              ["Régularisé", "Prêt sorti de l'état des impayés : le client a rattrapé son retard"],
              ["Mise en demeure", "Lettre formelle exigeant le paiement sous un délai, avant une procédure"],
              ["Escalade", "Passage à une action plus ferme quand le retard augmente"]], [W * 0.26, W * 0.74])

    doc.multiBuild(S)
    print("OK ->", OUT)


if __name__ == "__main__":
    build()
