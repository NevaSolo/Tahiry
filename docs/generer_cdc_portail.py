# -*- coding: utf-8 -*-
"""Génère le cahier des charges du Portail Tahiry (PDF) avec maquettes vectorielles."""
import os
from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib.colors import HexColor, white, black
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.lib.fonts import addMapping
from reportlab.platypus import (BaseDocTemplate, PageTemplate, Frame, Paragraph, Spacer,
                                PageBreak, Table, TableStyle, Flowable, KeepTogether,
                                NextPageTemplate, CondPageBreak)
from reportlab.platypus.tableofcontents import TableOfContents
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.enums import TA_CENTER

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "CDC_Portail_Tahiry.pdf")

# ---------------------------------------------------------------- polices
FD = r"C:\Windows\Fonts"
def reg(name, f, fb):
    p = os.path.join(FD, f)
    pdfmetrics.registerFont(TTFont(name, p if os.path.exists(p) else os.path.join(FD, fb)))
reg("UI", "segoeui.ttf", "arial.ttf")
reg("UI-B", "segoeuib.ttf", "arialbd.ttf")
reg("UI-SB", "seguisb.ttf", "arialbd.ttf")
reg("UI-I", "segoeuii.ttf", "ariali.ttf")
reg("UI-BI", "segoeuiz.ttf", "arialbi.ttf")
addMapping("UI", 0, 0, "UI"); addMapping("UI", 1, 0, "UI-B")
addMapping("UI", 0, 1, "UI-I"); addMapping("UI", 1, 1, "UI-BI")
sw = pdfmetrics.stringWidth

# ---------------------------------------------------------------- palette
C = {k: HexColor(v) for k, v in dict(
    primary="#0F766E", primary_dark="#115E59", primary_light="#CCFBF1",
    accent="#E07A2E", accent_dark="#9A4A12", accent_light="#FDEBDC",
    ink="#0F172A", text="#334155", muted="#64748B", border="#E2E8F0",
    bg="#F8FAFC", chrome="#EEF2F6",
    success="#16A34A", success_light="#DCFCE7", warning="#D97706", warning_light="#FEF3C7",
    danger="#DC2626", danger_light="#FEE2E2", info="#2563EB", info_light="#DBEAFE",
).items()}
C["white"] = white

APPS = [  # nom, code, couleur, description, actif (pour la démo IMF Fanilo)
    ("Recouvrement", "RC", "#EA580C", "Relances, promesses et suivi des impayés", True),
    ("Analyse crédit IA", "AC", "#2563EB", "Dossiers et ratios analysés par l'IA", True),
    ("Rapprochement", "RB", "#0891B2", "Relevés bancaires multi-banques", True),
    ("Conformité KYC", "KY", "#7C3AED", "Identité et listes de sanctions", False),
    ("Réclamations", "RL", "#CA8A04", "Tickets clients et délais de traitement", False),
    ("Paie Karama", "PK", "#16A34A", "Paie conforme IRSA, CNaPS, OSTIE", False),
]
APP_SAISIE = ("Saisie IA Kaonty", "SK", "#DB2777")

# ---------------------------------------------------------------- outils de dessin
def wrap(text, font, size, maxw):
    words, lines, cur = text.split(), [], ""
    for w in words:
        t = (cur + " " + w).strip()
        if sw(t, font, size) <= maxw:
            cur = t
        else:
            if cur:
                lines.append(cur)
            cur = w
    if cur:
        lines.append(cur)
    return lines


class P:
    """Peintre en coordonnées 'depuis le haut' (y vers le bas)."""
    def __init__(s, c, w, h):
        s.c, s.w, s.h = c, w, h

    def rect(s, x, y, w, h, fill=None, stroke=None, r=0, lw=0.6, alpha=None):
        c = s.c; c.saveState()
        if fill is not None: c.setFillColor(fill)
        if stroke is not None: c.setStrokeColor(stroke); c.setLineWidth(lw)
        if alpha is not None:
            c.setFillAlpha(alpha); c.setStrokeAlpha(alpha)
        Y = s.h - y - h
        f, st = (1 if fill is not None else 0), (1 if stroke is not None else 0)
        if r: c.roundRect(x, Y, w, h, r, stroke=st, fill=f)
        else: c.rect(x, Y, w, h, stroke=st, fill=f)
        c.restoreState()

    def text(s, x, y, t, size=7, font="UI", color=None, align="left", alpha=None):
        c = s.c; c.saveState()
        c.setFont(font, size); c.setFillColor(color if color is not None else C["ink"])
        if alpha is not None: c.setFillAlpha(alpha)
        Y = s.h - y
        if align == "center": c.drawCentredString(x, Y, t)
        elif align == "right": c.drawRightString(x, Y, t)
        else: c.drawString(x, Y, t)
        c.restoreState()

    def para(s, x, y, t, maxw, size=6.5, font="UI", color=None, lead=None, maxlines=99):
        lead = lead or size * 1.35
        for i, ln in enumerate(wrap(t, font, size, maxw)[:maxlines]):
            s.text(x, y + i * lead, ln, size, font, color if color is not None else C["muted"])
        return y + min(len(wrap(t, font, size, maxw)), maxlines) * lead

    def line(s, x1, y1, x2, y2, color=None, lw=0.6, dash=None, alpha=None):
        c = s.c; c.saveState()
        c.setStrokeColor(color if color is not None else C["border"]); c.setLineWidth(lw)
        if alpha is not None: c.setStrokeAlpha(alpha)
        if dash: c.setDash(*dash)
        c.line(x1, s.h - y1, x2, s.h - y2)
        c.restoreState()

    def circle(s, x, y, r, fill=None, stroke=None, lw=0.7, alpha=None):
        c = s.c; c.saveState()
        if fill is not None: c.setFillColor(fill)
        if stroke is not None: c.setStrokeColor(stroke); c.setLineWidth(lw)
        if alpha is not None: c.setFillAlpha(alpha); c.setStrokeAlpha(alpha)
        c.circle(x, s.h - y, r, stroke=1 if stroke is not None else 0, fill=1 if fill is not None else 0)
        c.restoreState()

    def bars(s, x, y, widths, color=None, h=3, gap=6, alpha=None):
        for i, w in enumerate(widths):
            s.rect(x, y + i * gap, w, h, fill=color if color is not None else C["border"], r=1.5, alpha=alpha)

    def icon(s, x, y, size, color, label, alpha=None):
        col = HexColor(color) if isinstance(color, str) else color
        s.rect(x, y, size, size, fill=col, r=size * 0.26, alpha=alpha)
        fs = size * 0.40
        s.text(x + size / 2, y + size / 2 + fs * 0.36, label, fs, "UI-B", white, "center")

    def button(s, x, y, w, h, label, fill=None, color=None, stroke=None, size=7):
        s.rect(x, y, w, h, fill=fill, stroke=stroke, r=4)
        s.text(x + w / 2, y + h / 2 + size * 0.36, label, size, "UI-SB",
               color if color is not None else white, "center")

    def badge(s, x, y, label, fill, color, size=5.8):
        w = sw(label, "UI-SB", size) + 9
        s.rect(x, y, w, 10.5, fill=fill, r=5.25)
        s.text(x + w / 2, y + 7.3, label, size, "UI-SB", color, "center")
        return w

    def field(s, x, y, w, label, ph, h=18, focus=False, error=None, value=None):
        if label: s.text(x, y, label, 6.3, "UI-SB", C["text"])
        bc = C["danger"] if error else (C["primary"] if focus else C["border"])
        s.rect(x, y + 4, w, h, fill=white, stroke=bc, r=4, lw=1.1 if (focus or error) else 0.7)
        if value: s.text(x + 7, y + 4 + h / 2 + 2.3, value, 6.5, "UI", C["ink"])
        else: s.text(x + 7, y + 4 + h / 2 + 2.3, ph, 6.5, "UI", C["muted"])
        if error: s.text(x, y + h + 12, error, 5.8, "UI", C["danger"])

    def check(s, x, y, color=None, lw=1.1):
        col = color if color is not None else C["success"]
        s.line(x, y + 3, x + 2.2, y + 5.4, col, lw); s.line(x + 2.2, y + 5.4, x + 6.5, y + 0.5, col, lw)

    def lock(s, x, y, color=None):
        col = color if color is not None else C["muted"]
        s.circle(x + 3, y + 3.2, 2.1, stroke=col, lw=0.9)
        s.rect(x, y + 3.5, 6, 4.8, fill=col, r=1)

    def chevron(s, x, y, color=None):
        col = color if color is not None else C["muted"]
        s.line(x, y, x + 2.5, y + 2.5, col, 0.8); s.line(x + 2.5, y + 2.5, x + 5, y, col, 0.8)

    def chev_right(s, x, y, color=None):
        col = color if color is not None else C["muted"]
        s.line(x, y, x + 2.5, y + 2.5, col, 0.8); s.line(x + 2.5, y + 2.5, x, y + 5, col, 0.8)

    def arrow(s, x1, y1, x2, y2, color=None, lw=0.9, dash=None, head=4):
        import math
        col = color if color is not None else C["muted"]
        s.line(x1, y1, x2, y2, col, lw, dash)
        a = math.atan2(y2 - y1, x2 - x1)
        for d in (2.6, -2.6):
            s.line(x2, y2, x2 - head * math.cos(a - d / 6), y2 - head * math.sin(a - d / 6), col, lw)

    def grid_icon(s, x, y, color=None, size=10):
        col = color if color is not None else C["text"]
        st = size / 3
        for i in range(3):
            for j in range(3):
                s.rect(x + i * st, y + j * st, st * 0.62, st * 0.62, fill=col, r=0.6)

    def browser(s, url):
        s.rect(0, 0, s.w, s.h, fill=C["chrome"], stroke=C["border"], r=6)
        s.rect(0.6, 18, s.w - 1.2, s.h - 18.6, fill=white)
        for i, col in enumerate(("#F87171", "#FBBF24", "#34D399")):
            s.circle(11 + i * 8, 9, 2.5, fill=HexColor(col))
        s.rect(60, 4, s.w - 120, 10, fill=white, r=5)
        s.lock(66, 5.2, C["success"])
        s.text(76, 11.6, "https://" + url, 6, "UI", C["muted"])


class Mock(Flowable):
    def __init__(self, w, h, fn):
        Flowable.__init__(self); self.w, self.h, self.fn = w, h, fn
    def wrap(self, aw, ah):
        return self.w, self.h
    def draw(self):
        self.fn(P(self.canv, self.w, self.h))


W = 482  # largeur utile

PORTAL_MENU = ["Accueil", "Mes outils", "Utilisateurs", "Abonnements", "Facturation",
               "Journal d'audit", "Support", "Paramètres"]
ADMIN_MENU = ["Tableau de bord", "Organisations", "Catalogue d'outils", "Plans & abonnements",
              "Factures", "Demandes de démo", "Journal d'audit", "Paramètres"]


def shell(p, url, active, items=PORTAL_MENU, org="IMF Fanilo", user="HR", admin=False):
    p.browser(url)
    top = 18
    p.rect(0.6, top, p.w - 1.2, 28, fill=white)
    p.line(0.6, top + 28, p.w - 0.6, top + 28)
    p.icon(10, top + 6, 16, C["primary"], "T")
    p.text(31, top + 18, "Tahiry", 10, "UI-B", C["ink"])
    if admin:
        p.badge(70, top + 9, "Super-admin", C["accent_light"], C["accent_dark"])
    p.rect(150, top + 6, 170, 16, fill=C["bg"], stroke=C["border"], r=8)
    p.circle(160, top + 13.5, 2.8, stroke=C["muted"], lw=0.8)
    p.line(162, top + 15.5, 164, top + 17.5, C["muted"], 0.8)
    p.text(169, top + 16.8, "Rechercher un outil, un utilisateur…", 6, "UI", C["muted"])
    bx = p.w - 30 - sw(org, "UI-SB", 7) - 22
    p.circle(bx, top + 14, 4.5, stroke=C["muted"], lw=0.8)
    p.circle(bx + 3.5, top + 10.5, 2, fill=C["danger"])
    p.text(p.w - 30, top + 16.8, org, 7, "UI-SB", C["ink"], "right")
    p.circle(p.w - 16, top + 14, 8, fill=C["primary"])
    p.text(p.w - 16, top + 16.4, user, 6, "UI-B", white, "center")
    sb = top + 28
    p.rect(0.6, sb, 104, p.h - sb - 0.6, fill=C["bg"])
    p.line(104.6, sb, 104.6, p.h - 0.6)
    y = sb + 12
    for it in items:
        if it == active:
            p.rect(6, y - 2, 92, 16, fill=C["primary_light"], r=4)
            col, f = C["primary_dark"], "UI-SB"
        else:
            col, f = C["text"], "UI"
        p.rect(13, y + 2.5, 7, 7, fill=col, r=2.2, alpha=0.75 if it == active else 0.3)
        p.text(26, y + 9.3, it, 6.8, f, col)
        y += 19
    return 116, sb


# ---------------------------------------------------------------- maquettes
def m_login(p):
    p.browser("portail.tahiry.mg/connexion")
    p.rect(0.6, 18, 200, p.h - 18.6, fill=C["primary"])
    c = p.c; c.saveState()
    pth = c.beginPath(); pth.rect(0.6, 0.6, 200, p.h - 18.6); c.clipPath(pth, stroke=0, fill=0)
    p.circle(190, 40, 55, fill=C["accent"], alpha=0.22)
    p.circle(10, p.h - 10, 45, fill=white, alpha=0.07)
    c.restoreState()
    p.icon(24, 48, 26, white, "T")
    p.text(37, 65.5, "T", 11, "UI-B", C["primary"], "center")
    p.text(58, 66, "Tahiry", 17, "UI-B", white)
    p.para(24, 104, "Tous vos outils métier, un seul accès.", 160, 11, "UI-SB", white, 15)
    y = 150
    for t in ("Connexion unique à tous vos outils", "Données protégées et journalisées",
              "Assistance locale en français et malgache"):
        p.circle(29, y - 2.5, 5, fill=white, alpha=0.18)
        p.check(26, y - 5.5, white, 1)
        p.text(40, y, t, 7, "UI", white)
        y += 18
    p.text(24, p.h - 16, "© 2026 Tahiry · Antananarivo", 5.8, "UI", white, alpha=0.75)
    fx, fw = 260, 180
    p.text(fx, 62, "Connexion", 15, "UI-B")
    p.text(fx, 75, "Accédez à vos outils Tahiry", 7, "UI", C["muted"])
    p.field(fx, 96, fw, "Adresse e-mail", "nom@entreprise.mg", value="hery@exemple.mg")
    p.field(fx, 130, fw, "Mot de passe", "••••••••••", focus=True, value="••••••••••")
    p.rect(fx, 159, 7, 7, stroke=C["border"], r=1.5, lw=0.8)
    p.text(fx + 11, 165, "Se souvenir de moi", 6.2, "UI", C["text"])
    p.text(fx + fw, 165, "Mot de passe oublié ?", 6.2, "UI-SB", C["primary"], "right")
    p.button(fx, 176, fw, 22, "Se connecter", fill=C["primary"])
    p.line(fx, 214, fx + 78, 214); p.line(fx + 102, 214, fx + fw, 214)
    p.text(fx + fw / 2, 216, "ou", 6.2, "UI", C["muted"], "center")
    p.button(fx, 226, fw, 22, "Recevoir un code par SMS", stroke=C["border"], color=C["ink"])
    p.text(fx, p.h - 16, "Langue :  FR  |  MG", 6.2, "UI", C["muted"])
    p.text(fx + fw, p.h - 16, "Besoin d'aide ? WhatsApp", 6.2, "UI-SB", C["primary"], "right")


def tool_card(p, x, y, w, h, app, small=False):
    name, code, col, desc, active = app
    p.rect(x, y, w, h, fill=white if active else C["bg"], stroke=C["border"], r=6)
    p.icon(x + 9, y + 9, 20, col, code, alpha=None if active else 0.45)
    if not active:
        p.lock(x + w - 16, y + 10)
    p.text(x + 9, y + 41, name, 7.8, "UI-B", C["ink"] if active else C["muted"])
    p.para(x + 9, y + 50, desc, w - 18, 5.8, "UI", C["muted"], 7.5, 2)
    if active:
        p.badge(x + 9, y + h - 17, "Actif", C["success_light"], C["success"])
        p.text(x + w - 9, y + h - 9.5, "Ouvrir →", 6.5, "UI-B", C["primary"], "right")
    else:
        p.badge(x + 9, y + h - 17, "Non souscrit", C["border"], C["muted"])
        p.text(x + w - 9, y + h - 9.5, "Découvrir", 6.5, "UI-B", C["accent"], "right")


def m_dashboard(p):
    mx, my = shell(p, "portail.tahiry.mg", "Accueil")
    mw = p.w - mx - 12
    p.text(mx, my + 22, "Bonjour, Hery", 12.5, "UI-B")
    p.text(mx, my + 33, "Voici vos outils et l'état de votre abonnement.", 6.8, "UI", C["muted"])
    p.rect(mx, my + 40, mw, 18, fill=C["accent_light"], r=4)
    p.circle(mx + 10, my + 49, 3.5, fill=C["accent"])
    p.text(mx + 19, my + 51.6, "Votre abonnement « Pack Institution » expire dans 23 jours.", 6.5, "UI", C["accent_dark"])
    p.text(mx + mw - 8, my + 51.6, "Renouveler →", 6.5, "UI-B", C["accent_dark"], "right")
    p.text(mx, my + 76, "Vos outils", 9, "UI-B")
    p.text(mx + mw, my + 76, "3 actifs sur 6", 6.5, "UI", C["muted"], "right")
    cw, ch = (mw - 16) / 3, 80
    for i, app in enumerate(APPS):
        tool_card(p, mx + (i % 3) * (cw + 8), my + 84 + (i // 3) * (ch + 8), cw, ch, app)
    y = my + 84 + 2 * (ch + 8) + 6
    p.text(mx, y + 4, "Activité récente", 8, "UI-B")
    for i, t in enumerate(("Rado A. a ouvert Recouvrement · il y a 5 min",
                           "Fara R. a été ajoutée à Analyse crédit IA par Hery R. · hier")):
        p.circle(mx + 3, y + 15 + i * 12, 2, fill=C["primary"])
        p.text(mx + 10, y + 17.5 + i * 12, t, 6.3, "UI", C["text"])


def m_modal(p):
    mx, my = shell(p, "portail.tahiry.mg/outils/conformite-kyc", "Mes outils")
    mw = p.w - mx - 12
    cw = (mw - 16) / 3
    for i, app in enumerate(APPS):
        tool_card(p, mx + (i % 3) * (cw + 8), my + 20 + (i // 3) * 88, cw, 80, app)
    p.rect(0.6, 18, p.w - 1.2, p.h - 18.6, fill=C["ink"], alpha=0.55)
    w, h = 270, 232
    x, y = (p.w - w) / 2, 34
    p.rect(x + 2, y + 3, w, h, fill=black, r=10, alpha=0.15)
    p.rect(x, y, w, h, fill=white, r=10)
    p.text(x + w - 14, y + 18, "×", 12, "UI", C["muted"], "center")
    p.icon(x + 18, y + 18, 30, APPS[3][2], "KY")
    p.text(x + 58, y + 30, "Conformité KYC", 12, "UI-B")
    p.badge(x + 58, y + 36, "Non inclus dans votre abonnement", C["border"], C["muted"])
    p.para(x + 18, y + 66, "Vérifiez l'identité de vos clients et contrôlez-les automatiquement contre les "
           "listes de sanctions, sans quitter Tahiry.", w - 36, 6.8, "UI", C["text"], 9.5)
    yy = y + 94
    for t in ("Lecture automatique de la CIN malgache", "Contrôle des listes de sanctions (ONU, UE…)",
              "Dossier client complet et horodaté", "Rapports prêts pour l'audit de conformité"):
        p.check(x + 20, yy - 6)
        p.text(x + 32, yy, t, 6.8, "UI", C["text"])
        yy += 13
    p.rect(x + 18, y + 152, w - 36, 28, fill=C["bg"], r=6)
    p.text(x + 28, y + 163, "À partir de", 6, "UI", C["muted"])
    p.text(x + 28, y + 175, "400 000 Ar / mois HT", 10, "UI-B", C["ink"])
    p.text(x + w - 28, y + 171, "Essai pilote 30 jours", 6.5, "UI-SB", C["primary"], "right")
    p.button(x + 18, y + 190, 125, 22, "Demander une démo", fill=C["primary"])
    p.button(x + 151, y + 190, 101, 22, "Voir les tarifs", stroke=C["border"], color=C["ink"])
    p.text(x + w / 2, y + 225, "Un conseiller vous recontacte sous 24 h ouvrées.", 6, "UI", C["muted"], "center")


def m_users(p):
    mx, my = shell(p, "portail.tahiry.mg/utilisateurs", "Utilisateurs")
    mw = p.w - mx - 12
    p.text(mx, my + 22, "Utilisateurs", 12.5, "UI-B")
    p.text(mx, my + 33, "12 utilisateurs · 3 invitations en attente", 6.8, "UI", C["muted"])
    p.button(mx + mw - 110, my + 12, 110, 19, "+  Inviter un utilisateur", fill=C["primary"], size=6.8)
    p.rect(mx, my + 44, 130, 16, fill=white, stroke=C["border"], r=4)
    p.text(mx + 7, my + 54.5, "Rechercher par nom ou e-mail", 6.2, "UI", C["muted"])
    fx = mx + 138
    for t in ("Rôle : Tous", "Outil : Tous", "Statut : Actifs"):
        fw = sw(t, "UI", 6.2) + 22
        p.rect(fx, my + 44, fw, 16, fill=white, stroke=C["border"], r=4)
        p.text(fx + 7, my + 54.5, t, 6.2, "UI", C["text"])
        p.chevron(fx + fw - 11, my + 51)
        fx += fw + 6
    cols = [("Nom", 0), ("E-mail", 96), ("Rôle", 180), ("Accès aux outils", 238), ("Statut", 292)]
    ty = my + 68
    p.rect(mx, ty, mw, 16, fill=C["bg"], r=3)
    for n, ox in cols:
        p.text(mx + 8 + ox, ty + 10.5, n, 6.2, "UI-SB", C["muted"])
    rows = [("Hery Rakoto", "hery@exemple.mg", "Administrateur", ["RC", "AC", "RB"], "Actif"),
            ("Rado Andriana", "rado@exemple.mg", "Utilisateur", ["RC"], "Actif"),
            ("Fara Rasoa", "fara@exemple.mg", "Utilisateur", ["RC", "AC"], "Actif"),
            ("Nirina Ravelo", "nirina@exemple.mg", "Facturation", [], "Actif"),
            ("Tiana Rabe", "tiana@exemple.mg", "Utilisateur", ["AC"], "Invité"),
            ("Mamy Randria", "mamy@exemple.mg", "Utilisateur", ["RB"], "Désactivé")]
    colmap = {a[1]: a[2] for a in APPS}
    for i, (n, e, r, acc, st) in enumerate(rows):
        y = ty + 16 + i * 25
        p.line(mx, y + 25, mx + mw, y + 25)
        ini = "".join(w[0] for w in n.split())
        p.circle(mx + 16, y + 12.5, 7, fill=C["primary_light"])
        p.text(mx + 16, y + 14.8, ini, 5.6, "UI-B", C["primary_dark"], "center")
        p.text(mx + 27, y + 15, n, 6.6, "UI-SB")
        p.text(mx + 8 + 96, y + 15, e, 6.3, "UI", C["text"])
        p.text(mx + 8 + 180, y + 15, r, 6.3, "UI", C["text"])
        if acc:
            for j, a in enumerate(acc):
                p.icon(mx + 8 + 238 + j * 15, y + 6, 12, colmap[a], a)
        else:
            p.text(mx + 8 + 238, y + 15, "—", 6.3, "UI", C["muted"])
        stc = {"Actif": (C["success_light"], C["success"]), "Invité": (C["warning_light"], C["warning"]),
               "Désactivé": (C["border"], C["muted"])}[st]
        p.badge(mx + 8 + 292, y + 7, st, *stc)
        for k in range(3):
            p.circle(mx + mw - 14 + k * 4, y + 12.5, 0.9, fill=C["muted"])


def m_billing(p):
    mx, my = shell(p, "portail.tahiry.mg/abonnements", "Abonnements")
    mw = p.w - mx - 12
    p.text(mx, my + 22, "Abonnements & facturation", 12.5, "UI-B")
    p.text(mx, my + 33, "Gérez votre plan, vos outils et vos factures.", 6.8, "UI", C["muted"])
    x, y, w, h = mx, my + 44, 232, 116
    p.rect(x, y, w, h, fill=white, stroke=C["border"], r=6)
    p.rect(x, y, 4, h, fill=C["primary"], r=2)
    p.text(x + 14, y + 18, "Pack Institution", 11, "UI-B")
    p.badge(x + 108, y + 9.5, "Actif", C["success_light"], C["success"])
    p.text(x + 14, y + 32, "1 800 000 Ar / mois HT · facturation mensuelle", 6.8, "UI", C["text"])
    p.text(x + 14, y + 43, "Du 01/01/2026 au 31/12/2026", 6.3, "UI", C["muted"])
    p.rect(x + 14, y + 51, w - 28, 5, fill=C["border"], r=2.5)
    p.rect(x + 14, y + 51, (w - 28) * 0.93, 5, fill=C["primary"], r=2.5)
    p.text(x + w - 14, y + 66, "23 jours restants", 6, "UI-SB", C["accent_dark"], "right")
    p.text(x + 14, y + 66, "Outils inclus", 6, "UI-SB", C["muted"])
    for j, a in enumerate(APPS[:3]):
        p.icon(x + 14 + j * 17, y + 71, 13, a[2], a[1])
    p.button(x + 14, y + 92, 80, 17, "Renouveler", fill=C["primary"], size=6.6)
    p.button(x + 100, y + 92, 92, 17, "Ajouter un outil", stroke=C["border"], color=C["ink"], size=6.6)
    x2, w2 = mx + 240, mw - 240
    p.rect(x2, y, w2, h, fill=white, stroke=C["border"], r=6)
    p.text(x2 + 10, y + 16, "Prochaine échéance", 6.2, "UI", C["muted"])
    p.text(x2 + 10, y + 30, "01/12/2026", 11, "UI-B")
    p.text(x2 + 10, y + 44, "Montant : 2 160 000 Ar TTC", 6.4, "UI", C["text"])
    p.text(x2 + 10, y + 58, "Moyens de paiement", 6.2, "UI", C["muted"])
    p.text(x2 + 10, y + 68, "Virement · MVola · Orange Money", 6.2, "UI-SB", C["text"])
    p.text(x2 + 10, y + 84, "Utilisateurs : 12 / 25", 6.2, "UI", C["muted"])
    p.rect(x2 + 10, y + 90, w2 - 20, 4, fill=C["border"], r=2)
    p.rect(x2 + 10, y + 90, (w2 - 20) * 0.48, 4, fill=C["info"], r=2)
    ty = my + 176
    p.text(mx, ty, "Factures", 9, "UI-B")
    p.text(mx + mw, ty, "Tout télécharger (ZIP)", 6.4, "UI-SB", C["primary"], "right")
    ty += 8
    p.rect(mx, ty, mw, 16, fill=C["bg"], r=3)
    cols = [("N° facture", 0), ("Date", 90), ("Période", 150), ("Montant TTC", 225), ("Statut", 292)]
    for n, ox in cols:
        p.text(mx + 8 + ox, ty + 10.5, n, 6.2, "UI-SB", C["muted"])
    data = [("FAC-2026-0118", "01/12/2026", "Décembre 2026", "2 160 000 Ar", "En attente"),
            ("FAC-2026-0104", "01/11/2026", "Novembre 2026", "2 160 000 Ar", "Payée"),
            ("FAC-2026-0091", "01/10/2026", "Octobre 2026", "2 160 000 Ar", "Payée"),
            ("FAC-2026-0077", "01/09/2026", "Septembre 2026", "2 160 000 Ar", "Payée")]
    for i, r in enumerate(data):
        y = ty + 16 + i * 21
        p.line(mx, y + 21, mx + mw, y + 21)
        for (n, ox), v in zip(cols[:4], r[:4]):
            p.text(mx + 8 + ox, y + 13.5, v, 6.4, "UI-SB" if ox == 0 else "UI", C["text"])
        stc = (C["success_light"], C["success"]) if r[4] == "Payée" else (C["warning_light"], C["warning"])
        p.badge(mx + 8 + 292, y + 5.5, r[4], *stc)
        p.text(mx + mw - 8, y + 13.5, "PDF", 6.4, "UI-B", C["primary"], "right")


def m_switcher(p):
    p.browser("recouvrement.tahiry.mg/impayes")
    top = 18
    p.rect(0.6, top, p.w - 1.2, 30, fill=white)
    p.line(0.6, top + 30, p.w - 0.6, top + 30)
    p.icon(10, top + 7, 16, APPS[0][2], "RC")
    p.text(31, top + 15, "Recouvrement", 8.5, "UI-B")
    p.text(31, top + 24, "par Tahiry", 5.6, "UI", C["muted"])
    tx = 110
    for i, t in enumerate(("Impayés", "Relances", "Promesses", "Rapports")):
        col = APPS[0][2] if i == 0 else None
        p.text(tx, top + 19, t, 6.8, "UI-SB" if i == 0 else "UI", HexColor(col) if col else C["text"])
        if i == 0:
            p.rect(tx, top + 27, sw(t, "UI-SB", 6.8), 2, fill=HexColor(col))
        tx += sw(t, "UI", 6.8) + 22
    p.circle(p.w - 48, top + 15, 10, fill=C["primary_light"])
    p.grid_icon(p.w - 53, top + 10, C["primary_dark"], 10)
    p.circle(p.w - 18, top + 15, 8, fill=C["primary"])
    p.text(p.w - 18, top + 17.4, "HR", 6, "UI-B", white, "center")
    p.text(14, 70, "Impayés", 11, "UI-B", alpha=0.35)
    for i in range(8):
        y = 84 + i * 22
        p.rect(14, y, p.w - 28, 18, fill=C["bg"], r=3, alpha=0.8)
        p.bars(22, y + 7.5, [70], C["border"])
        p.bars(120, y + 7.5, [50], C["border"])
        p.bars(200, y + 7.5, [40], C["border"])
    x, y, w, h = p.w - 232, top + 36, 218, 196
    p.rect(x + 2, y + 3, w, h, fill=black, r=8, alpha=0.12)
    p.rect(x, y, w, h, fill=white, stroke=C["border"], r=8)
    p.text(x + 14, y + 19, "Vos outils Tahiry", 8.5, "UI-B")
    p.text(x + w - 14, y + 19, "IMF Fanilo", 6.2, "UI", C["muted"], "right")
    cw = (w - 20) / 3
    for i, app in enumerate(APPS):
        cx, cy = x + 10 + (i % 3) * cw, y + 30 + (i // 3) * 58
        if i == 0:
            p.rect(cx + 3, cy, cw - 6, 52, fill=C["bg"], r=6)
        p.icon(cx + cw / 2 - 12, cy + 7, 24, app[2], app[1], alpha=None if app[4] else 0.35)
        if not app[4]:
            p.lock(cx + cw / 2 + 8, cy + 4)
        lbl = app[0] if len(app[0]) < 15 else app[0].replace(" IA", "")
        p.text(cx + cw / 2, cy + 43, lbl, 5.8, "UI-SB" if app[4] else "UI",
               C["ink"] if app[4] else C["muted"], "center")
    p.line(x + 10, y + h - 34, x + w - 10, y + h - 34)
    p.text(x + 14, y + h - 19, "Ouvrir le portail →", 6.8, "UI-B", C["primary"])
    p.text(x + w - 14, y + h - 19, "Mon compte", 6.5, "UI", C["muted"], "right")
    p.text(x + 14, y + h - 8, "Outils grisés : non souscrits, cliquer ouvre leur fiche.", 5.4, "UI-I", C["muted"])


def phone(p, x, y, w, h):
    p.rect(x, y, w, h, fill=C["ink"], r=22)
    p.rect(x + 6, y + 6, w - 12, h - 12, fill=white, r=17)
    p.rect(x + w / 2 - 22, y + 10, 44, 9, fill=C["ink"], r=4.5)
    p.text(x + 20, y + 17, "9:41", 6, "UI-SB")
    return x + 6, y + 24, w - 12


def m_mobile(p):
    pw, ph_ = 160, 326
    gap = 50
    x1 = (p.w - 2 * pw - gap) / 2
    sx, sy, sw_ = phone(p, x1, 2, pw, ph_)
    cx = sx + sw_ / 2
    p.icon(cx - 15, sy + 26, 30, C["primary"], "T")
    p.text(cx, sy + 74, "Tahiry", 13, "UI-B", align="center")
    p.text(cx, sy + 86, "Connexion à vos outils", 6.5, "UI", C["muted"], "center")
    p.field(sx + 12, sy + 104, sw_ - 24, "E-mail", "nom@entreprise.mg")
    p.field(sx + 12, sy + 138, sw_ - 24, "Mot de passe", "••••••••")
    p.button(sx + 12, sy + 170, sw_ - 24, 22, "Se connecter", fill=C["primary"])
    p.text(cx, sy + 208, "Mot de passe oublié ?", 6.3, "UI-SB", C["primary"], "center")
    p.button(sx + 12, sy + 222, sw_ - 24, 20, "Code par SMS", stroke=C["border"], color=C["ink"], size=6.5)
    p.text(cx, sy + 286, "FR  |  MG", 6.3, "UI", C["muted"], "center")

    x2 = x1 + pw + gap
    sx, sy, sw_ = phone(p, x2, 2, pw, ph_)
    p.rect(sx, sy, sw_, 52, fill=C["primary"])
    p.text(sx + 12, sy + 20, "Bonjour, Hery", 10, "UI-B", white)
    p.text(sx + 12, sy + 32, "IMF Fanilo · Administrateur", 6, "UI", white, alpha=0.85)
    p.circle(sx + sw_ - 18, sy + 18, 4.5, stroke=white, lw=0.8)
    p.rect(sx + 10, sy + 60, sw_ - 20, 18, fill=C["accent_light"], r=4)
    p.text(sx + 17, sy + 71.5, "Abonnement : 23 jours restants", 6, "UI-SB", C["accent_dark"])
    p.text(sx + 12, sy + 94, "Vos outils", 8, "UI-B")
    for i, app in enumerate(APPS):
        y = sy + 100 + i * 25
        p.icon(sx + 12, y + 4, 17, app[2], app[1], alpha=None if app[4] else 0.4)
        p.text(sx + 36, y + 12, app[0], 6.8, "UI-SB", C["ink"] if app[4] else C["muted"])
        p.text(sx + 36, y + 20.5, "Actif" if app[4] else "Non souscrit", 5.6, "UI",
               C["success"] if app[4] else C["muted"])
        if app[4]:
            p.chev_right(sx + sw_ - 16, y + 10.5)
        else:
            p.lock(sx + sw_ - 18, y + 9)
        p.line(sx + 12, y + 24.5, sx + sw_ - 12, y + 24.5)
    by = sy + ph_ - 24 - 12 - 34
    p.line(sx, by, sx + sw_, by)
    for i, t in enumerate(("Accueil", "Outils", "Alertes", "Profil")):
        bx = sx + (i + 0.5) * sw_ / 4
        col = C["primary"] if i == 0 else C["muted"]
        p.rect(bx - 4, by + 7, 8, 8, stroke=col, r=2, lw=0.8)
        p.text(bx, by + 24, t, 5.4, "UI-SB" if i == 0 else "UI", col, "center")


def m_admin(p):
    mx, my = shell(p, "admin.tahiry.mg", "Tableau de bord", ADMIN_MENU, org="Tahiry (éditeur)",
                   user="FS", admin=True)
    mw = p.w - mx - 12
    p.text(mx, my + 22, "Tableau de bord", 12.5, "UI-B")
    p.text(mx, my + 33, "Vue d'ensemble de la plateforme · décembre 2026", 6.8, "UI", C["muted"])
    kpis = [("Organisations actives", "14", "+2 ce mois", C["success"]),
            ("Utilisateurs", "236", "+18 ce mois", C["success"]),
            ("Revenu mensuel récurrent", "9,4 M Ar", "+12 %", C["success"]),
            ("À renouveler (30 j)", "3", "Coop. Soa, …", C["warning"])]
    kw = (mw - 24) / 4
    for i, (l, v, d, dc) in enumerate(kpis):
        x = mx + i * (kw + 8)
        p.rect(x, my + 42, kw, 54, fill=white, stroke=C["border"], r=6)
        p.text(x + 9, my + 56, l, 5.9, "UI", C["muted"])
        p.text(x + 9, my + 75, v, 13, "UI-B")
        p.text(x + 9, my + 88, d, 5.9, "UI-SB", dc)
    ty = my + 116
    p.text(mx, ty, "Organisations", 9, "UI-B")
    p.button(mx + mw - 100, ty - 12, 100, 17, "+  Nouvelle organisation", fill=C["primary"], size=6.2)
    ty += 10
    cols = [("Organisation", 0), ("Type", 105), ("Outils", 148), ("Utilisateurs", 182),
            ("Fin d'abonnement", 232), ("Statut", 294)]
    p.rect(mx, ty, mw, 16, fill=C["bg"], r=3)
    for n, ox in cols:
        p.text(mx + 8 + ox, ty + 10.5, n, 6.1, "UI-SB", C["muted"])
    rows = [("IMF Fanilo", "IMF", "3", "12", "31/12/2026", "Actif"),
            ("Cabinet Mahery Conseil", "Cabinet", "2", "6", "15/01/2027", "Actif"),
            ("Banque Exemple", "Banque", "1", "40", "30/06/2027", "Pilote"),
            ("Coopérative Soa", "IMF", "1", "5", "05/12/2026", "À renouveler"),
            ("Lanja SARL", "PME", "1", "3", "20/02/2027", "Actif"),
            ("Ecole Fitia", "École", "1", "4", "—", "Suspendu")]
    for i, r in enumerate(rows):
        y = ty + 16 + i * 21
        p.line(mx, y + 21, mx + mw, y + 21)
        for (n, ox), v in zip(cols[:5], r[:5]):
            p.text(mx + 8 + ox, y + 13.5, v, 6.3, "UI-SB" if ox == 0 else "UI", C["text"])
        stc = {"Actif": (C["success_light"], C["success"]), "Pilote": (C["info_light"], C["info"]),
               "À renouveler": (C["warning_light"], C["warning"]),
               "Suspendu": (C["danger_light"], C["danger"])}[r[5]]
        p.badge(mx + 8 + 294, y + 5.5, r[5], *stc)


def m_components(p):
    p.rect(0, 0, p.w, p.h, fill=white, stroke=C["border"], r=6)
    p.text(14, 20, "Boutons", 8, "UI-B")
    x = 14
    for lbl, kw in (("Principal", dict(fill=C["primary"])),
                    ("Secondaire", dict(stroke=C["border"], color=C["ink"])),
                    ("Accent", dict(fill=C["accent"])),
                    ("Danger", dict(fill=C["danger"])),
                    ("Désactivé", dict(fill=C["border"], color=C["muted"]))):
        p.button(x, 28, 74, 20, lbl, **kw)
        x += 82
    p.text(14, 70, "Badges de statut", 8, "UI-B")
    x = 14
    for lbl, f, c in (("Actif", C["success_light"], C["success"]), ("En attente", C["warning_light"], C["warning"]),
                      ("Pilote", C["info_light"], C["info"]), ("Expiré", C["danger_light"], C["danger"]),
                      ("Non souscrit", C["border"], C["muted"]), ("Super-admin", C["accent_light"], C["accent_dark"])):
        x += p.badge(x, 77, lbl, f, c) + 8
    p.text(14, 108, "Champs de saisie", 8, "UI-B")
    p.field(14, 122, 140, "Normal", "nom@entreprise.mg")
    p.field(168, 122, 140, "Actif (focus)", "", focus=True, value="hery@exemple.mg")
    p.field(322, 122, 146, "Erreur", "", error="Adresse e-mail invalide", value="hery@exemple")
    p.text(14, 172, "Alertes", 8, "UI-B")
    for i, (lbl, f, c) in enumerate((("Information : maintenance prévue dimanche 22 h.", C["info_light"], C["info"]),
                                     ("Succès : utilisateur invité.", C["success_light"], C["success"]),
                                     ("Attention : abonnement à renouveler.", C["warning_light"], C["warning"]),
                                     ("Erreur : accès refusé à cet outil.", C["danger_light"], C["danger"]))):
        x = 14 + (i % 2) * 230
        y = 180 + (i // 2) * 24
        p.rect(x, y, 222, 18, fill=f, r=4)
        p.rect(x, y, 3, 18, fill=c, r=1.5)
        p.text(x + 10, y + 11.8, lbl, 6.3, "UI-SB", c)
    p.text(14, 246, "Carte outil", 8, "UI-B")
    tool_card(p, 14, 254, 120, 80, APPS[0])
    tool_card(p, 142, 254, 120, 80, APPS[3])
    p.text(280, 266, "Règles", 7, "UI-B")
    for i, t in enumerate(("Rayon : 4 px (champs, boutons), 6 px (cartes), 10 px (modales)",
                           "Espacements : multiples de 4 px (4, 8, 12, 16, 24, 32)",
                           "Ombre : uniquement modales et menus déroulants",
                           "Hauteur des boutons : 36 px (40 px sur mobile)",
                           "Icônes : jeu Lucide (open source), trait 1,5 px")):
        p.circle(283, 277 + i * 11 - 2.2, 1.4, fill=C["primary"])
        p.text(289, 277 + i * 11, t, 6.1, "UI", C["text"])


def m_arch(p):
    def box(x, y, w, h, title, sub=None, fill=None, stroke=None, tc=None):
        p.rect(x, y, w, h, fill=fill or white, stroke=stroke or C["border"], r=6, lw=0.8)
        ty = y + h / 2 + (0 if sub else 2.5)
        p.text(x + w / 2, ty, title, 7.2, "UI-B", tc or C["ink"], "center")
        if sub:
            p.text(x + w / 2, ty + 9, sub, 5.8, "UI", C["muted"], "center")
    box(156, 4, 170, 30, "Utilisateurs", "navigateur web · mobile", C["bg"])
    box(40, 56, 402, 26, "Reverse proxy Traefik", "HTTPS (Let's Encrypt) · un sous-domaine par application",
        C["primary_light"], C["primary"])
    p.arrow(241, 34, 241, 56)
    cols = [(14, "Portail", "Laravel + React (Inertia)"), (172, "Keycloak", "SSO · OpenID Connect · 2FA"),
            (330, "Outils indépendants", "un projet par outil")]
    for x, t, s in cols:
        box(x, 106, 138, 36, t, s, white, C["primary"] if t != "Outils indépendants" else C["border"])
        p.arrow(x + 69, 82, x + 69, 106)
    p.arrow(152, 118, 172, 118, C["primary"], dash=(2, 2))
    p.arrow(330, 130, 310, 130, C["primary"], dash=(2, 2))
    p.text(162, 113, "OIDC", 5.4, "UI-SB", C["primary"], "center")
    p.text(320, 140, "OIDC", 5.4, "UI-SB", C["primary"], "center")
    for i, (n, c) in enumerate((("RC", APPS[0][2]), ("AC", APPS[1][2]), ("RB", APPS[2][2]), ("…", "#94A3B8"))):
        p.icon(344 + i * 28, 150, 18, c, n)
    p.line(399, 106, 399, 92, C["accent"], 0.8, (2, 2))
    p.line(399, 92, 83, 92, C["accent"], 0.8, (2, 2))
    p.arrow(83, 92, 83, 104, C["accent"], 0.8, (2, 2))
    p.text(241, 90, "API portail : /api/me/apps · droits · webhooks", 5.6, "UI-SB", C["accent_dark"], "center")
    for i, (t, s) in enumerate((("MySQL", "données du portail"), ("Redis", "files · cache"),
                                ("MinIO (S3)", "logos · factures PDF"))):
        box(14 + i * 47, 182, 44, 34, t, None, C["bg"])
        p.text(14 + i * 47 + 22, 211, s.split(" · ")[0], 4.8, "UI", C["muted"], "center")
        p.arrow(83, 142, 14 + i * 47 + 22, 182)
    box(172, 182, 138, 34, "PostgreSQL", "base Keycloak", C["bg"])
    p.arrow(241, 142, 241, 182)
    box(330, 182, 138, 34, "Base propre à chaque outil", "isolation des données", C["bg"])
    p.arrow(399, 172, 399, 182)
    box(14, 232, 454, 30, "Services externes", "e-mail transactionnel (SMTP) · passerelle SMS / WhatsApp · "
        "MVola / Orange Money (v2) · supervision (Uptime Kuma, Sentry)", white)
    p.arrow(60, 216, 60, 232)


def m_sequence(p):
    lanes = [("Utilisateur", 50), ("Portail", 170), ("Keycloak (SSO)", 300), ("Outil (Recouvrement)", 430)]
    for n, x in lanes:
        p.rect(x - 46, 2, 92, 20, fill=C["primary"] if n != "Utilisateur" else C["ink"], r=5)
        p.text(x, 15, n, 6.6, "UI-B", white, "center")
        p.line(x, 22, x, p.h - 4, C["border"], 0.8, (3, 2))
    L = {n.split(" ")[0]: x for n, x in lanes}
    msgs = [("Utilisateur", "Portail", "Ouvre portail.tahiry.mg"),
            ("Portail", "Keycloak", "Redirige pour authentification (OIDC + PKCE)"),
            ("Keycloak", "Utilisateur", "Formulaire de connexion (+ 2FA)"),
            ("Utilisateur", "Keycloak", "Identifiants valides"),
            ("Keycloak", "Portail", "Code d'autorisation, puis jetons"),
            ("Portail", "Utilisateur", "Lanceur : outils autorisés"),
            ("Utilisateur", "Outil", "Clique sur « Recouvrement »"),
            ("Outil", "Keycloak", "Session existante ? (SSO silencieux)"),
            ("Keycloak", "Outil", "Jeton : organisation, rôles, outils"),
            ("Outil", "Portail", "Vérifie l'abonnement (entitlements)"),
            ("Outil", "Utilisateur", "Utilisateur connecté, sans ressaisie")]
    for i, (a, b, t) in enumerate(msgs):
        y = 38 + i * 19.5
        x1, x2 = L[a], L[b]
        col = C["primary"] if i < 6 else C["accent"]
        p.arrow(x1 + (3 if x2 > x1 else -3), y, x2 + (-3 if x2 > x1 else 3), y, col, 0.9)
        mid = (x1 + x2) / 2
        tw = sw(t, "UI", 5.9) + 6
        p.rect(mid - tw / 2, y - 9.5, tw, 8, fill=white)
        p.text(mid, y - 3.2, t, 5.9, "UI", C["text"], "center")
        p.circle(x1 + (-9 if x2 > x1 else 9), y, 5, fill=col)
        p.text(x1 + (-9 if x2 > x1 else 9), y + 2, str(i + 1), 5.4, "UI-B", white, "center")


def m_er(p):
    T = {
        "organisations": (14, 8, ["id", "nom", "type", "nif / stat", "statut"]),
        "utilisateurs": (14, 118, ["id", "identifiant_keycloak", "organisation_id", "agence_id",
                                   "nom, email, telephone", "statut"]),
        "agences": (14, 236, ["id", "organisation_id", "nom", "region"]),
        "abonnements": (134, 8, ["id", "organisation_id", "offre_id", "debut_le / fin_le", "statut",
                                 "max_utilisateurs"]),
        "offres": (254, 8, ["id", "code", "nom", "prix_mensuel", "cycle_facturation"]),
        "outils": (374, 8, ["id", "code", "nom", "url", "couleur, icone", "client_oidc_id", "statut"]),
        "offre_outils": (314, 118, ["offre_id", "outil_id"]),
        "acces_outils": (134, 128, ["utilisateur_id", "outil_id", "role"]),
        "invitations": (134, 228, ["id", "organisation_id", "email / telephone", "jeton_hash", "expire_le"]),
        "factures": (254, 186, ["id", "abonnement_id", "numero", "montant_ttc", "statut", "chemin_pdf"]),
        "demandes_demo": (374, 186, ["id", "organisation_id", "outil_id", "message", "statut"]),
        "journal_audit": (254, 290, ["id", "utilisateur_id", "action", "entite", "ip, cree_le"]),
        "notifications": (374, 290, ["id", "utilisateur_id", "canal", "statut"]),
    }
    BW = 100
    def box_h(fields): return 16 + len(fields) * 9 + 4
    centers = {k: (x + BW / 2, y + box_h(f) / 2) for k, (x, y, f) in T.items()}
    links = [("utilisateurs", "organisations"), ("agences", "organisations"), ("utilisateurs", "agences"),
             ("abonnements", "organisations"), ("abonnements", "offres"), ("offre_outils", "offres"),
             ("offre_outils", "outils"), ("acces_outils", "utilisateurs"), ("acces_outils", "outils"),
             ("invitations", "organisations"), ("factures", "abonnements"), ("demandes_demo", "outils"),
             ("journal_audit", "utilisateurs"), ("notifications", "utilisateurs")]
    for a, b in links:
        (x1, y1), (x2, y2) = centers[a], centers[b]
        p.line(x1, y1, x2, y2, HexColor("#94A3B8"), 0.7)
    for k, (x, y, f) in T.items():
        h = box_h(f)
        p.rect(x, y, BW, h, fill=white, stroke=C["primary"], r=4, lw=0.8)
        p.rect(x, y, BW, 14, fill=C["primary"], r=4)
        p.rect(x, y + 8, BW, 6, fill=C["primary"])
        p.text(x + 6, y + 10, k, 6.4, "UI-B", white)
        for i, fl in enumerate(f):
            fc = C["accent_dark"] if fl.endswith("_id") or fl == "id" else C["text"]
            p.text(x + 6, y + 24 + i * 9, fl, 5.8, "UI", fc)


def m_gantt(p):
    weeks = 12
    lx, gx = 0, 170
    cw = (p.w - gx) / weeks
    for i in range(weeks):
        p.rect(gx + i * cw, 0, cw - 1, 16, fill=C["bg"])
        p.text(gx + i * cw + cw / 2, 10.5, "S%d" % (i + 1), 6, "UI-SB", C["muted"], "center")
    lots = [("L0  Cadrage, maquettes haute fidélité", 0, 1, C["muted"]),
            ("L1  Infrastructure, Keycloak, CI/CD", 1, 1, C["info"]),
            ("L2  Authentification et lanceur", 2, 2, C["primary"]),
            ("L3  Organisations, utilisateurs, rôles", 4, 2, C["primary"]),
            ("L4  Abonnements, factures, alertes", 6, 2, C["primary"]),
            ("L5  Back-office super-admin", 7, 2, C["accent"]),
            ("L6  API, sélecteur, intégration 1er outil", 8, 2, C["accent"]),
            ("L7  Recette, sécurité, mise en production", 10, 2, C["success"])]
    for i, (n, s, d, col) in enumerate(lots):
        y = 22 + i * 19
        p.text(lx, y + 10, n, 6.6, "UI", C["text"])
        p.line(gx, y + 15.5, p.w, y + 15.5, C["border"], 0.4)
        p.rect(gx + s * cw + 1, y + 2, d * cw - 3, 11, fill=col, r=3)
    ms = [(1, "Maquettes validées"), (4, "Démo SSO"), (10, "Début recette"), (12, "Mise en production")]
    y = 22 + len(lots) * 19 + 8
    for wk, t in ms:
        x = gx + wk * cw - 1
        p.line(x, 18, x, y, C["danger"], 0.6, (2, 2))
        c = p.c; c.saveState(); c.setFillColor(C["danger"])
        pth = c.beginPath(); Y = p.h - y
        pth.moveTo(x, Y + 4); pth.lineTo(x + 4, Y); pth.lineTo(x, Y - 4); pth.lineTo(x - 4, Y); pth.close()
        c.drawPath(pth, fill=1, stroke=0); c.restoreState()
        p.text(x if wk < 12 else x + 4, y + 13, t, 5.8, "UI-SB", C["danger"], "center" if wk < 12 else "right")


def m_swatches(items, cols=4, sh=None):
    rows = (len(items) + cols - 1) // cols
    cw, ch = (W - (cols - 1) * 8) / cols, 66
    def fn(p):
        for i, (n, hx, use) in enumerate(items):
            x, y = (i % cols) * (cw + 8), (i // cols) * (ch + 8)
            p.rect(x, y, cw, ch, fill=white, stroke=C["border"], r=6)
            p.rect(x, y, cw, 30, fill=HexColor(hx), r=6)
            p.rect(x, y + 20, cw, 10, fill=HexColor(hx))
            if hx.upper() in ("#FFFFFF", "#F8FAFC"):
                p.line(x, y + 30, x + cw, y + 30)
            p.text(x + 8, y + 41, n, 7, "UI-B")
            hv = HexColor(hx)
            p.text(x + cw - 8, y + 41, hx.upper(), 6.4, "UI-SB", C["muted"], "right")
            p.text(x + 8, y + 50, "RGB %d, %d, %d" % (hv.red * 255, hv.green * 255, hv.blue * 255),
                   5.6, "UI", C["muted"])
            p.para(x + 8, y + 59, use, cw - 16, 5.6, "UI", C["text"], 7, 1)
    return Mock(W, rows * ch + (rows - 1) * 8, fn)


def m_typo(p):
    p.rect(0, 0, p.w, p.h, fill=white, stroke=C["border"], r=6)
    rows = [("Titre de page (H1)", "UI-B", 20, "24 px / 32 · Bold"),
            ("Titre de section (H2)", "UI-B", 15, "18 px / 26 · Bold"),
            ("Sous-titre (H3)", "UI-SB", 11.5, "15 px / 22 · Semibold"),
            ("Texte courant : les outils autorisés s'affichent ici.", "UI", 9.5, "14 px / 22 · Regular"),
            ("Texte secondaire, libellés et aides", "UI", 8, "12 px / 18 · Regular"),
            ("BADGE · LÉGENDE", "UI-SB", 7, "11 px / 16 · Semibold")]
    y = 30
    for t, f, s, spec in rows:
        p.text(16, y, t, s, f, C["ink"] if s > 9 else C["text"])
        p.text(p.w - 16, y, spec, 6.5, "UI", C["muted"], "right")
        p.line(16, y + 7, p.w - 16, y + 7, C["border"], 0.4)
        y += s + 18


# ---------------------------------------------------------------- styles texte
ss = {}
ss["body"] = ParagraphStyle("body", fontName="UI", fontSize=9.3, leading=14, textColor=C["text"], spaceAfter=6)
ss["H1"] = ParagraphStyle("H1", fontName="UI-B", fontSize=18, leading=24, textColor=C["primary_dark"],
                          spaceBefore=4, spaceAfter=10, keepWithNext=1)
ss["H2"] = ParagraphStyle("H2", fontName="UI-B", fontSize=12.5, leading=17, textColor=C["ink"],
                          spaceBefore=12, spaceAfter=6, keepWithNext=1)
ss["H3"] = ParagraphStyle("H3", fontName="UI-SB", fontSize=10, leading=14, textColor=C["primary_dark"],
                          spaceBefore=8, spaceAfter=4)
ss["bul"] = ParagraphStyle("bul", parent=ss["body"], leftIndent=14, bulletIndent=4, spaceAfter=3)
ss["cap"] = ParagraphStyle("cap", fontName="UI-I", fontSize=8, leading=11, textColor=C["muted"],
                           alignment=TA_CENTER, spaceBefore=5, spaceAfter=12)
ss["cell"] = ParagraphStyle("cell", fontName="UI", fontSize=8, leading=11, textColor=C["text"])
ss["cellh"] = ParagraphStyle("cellh", fontName="UI-B", fontSize=8, leading=11, textColor=white)
ss["note"] = ParagraphStyle("note", parent=ss["body"], fontSize=8.8, leading=13, spaceAfter=0,
                            textColor=C["primary_dark"])


def H1(t): return Paragraph(t, ss["H1"])
def H2(t): return Paragraph(t, ss["H2"])
def H3(t): return Paragraph(t, ss["H3"])
def B(t): return Paragraph(t, ss["body"])
def L(items): return [Paragraph(i, ss["bul"], bulletText="•") for i in items]
def cap(t): return Paragraph(t, ss["cap"])


def note(t, kind="primary"):
    bg = {"primary": C["primary_light"], "accent": C["accent_light"]}[kind]
    fg = {"primary": C["primary"], "accent": C["accent"]}[kind]
    st = ParagraphStyle("n2", parent=ss["note"], textColor=C["primary_dark"] if kind == "primary" else C["accent_dark"])
    t_ = Table([[Paragraph(t, st)]], colWidths=[W])
    t_.setStyle(TableStyle([("BACKGROUND", (0, 0), (-1, -1), bg), ("LINEBEFORE", (0, 0), (0, -1), 3, fg),
                            ("LEFTPADDING", (0, 0), (-1, -1), 10), ("RIGHTPADDING", (0, 0), (-1, -1), 10),
                            ("TOPPADDING", (0, 0), (-1, -1), 7), ("BOTTOMPADDING", (0, 0), (-1, -1), 7)]))
    return [t_, Spacer(1, 8)]


def tbl(data, widths, fs=8):
    rows = []
    for i, r in enumerate(data):
        rows.append([Paragraph(str(c), ss["cellh"] if i == 0 else ss["cell"]) for c in r])
    t = Table(rows, colWidths=widths, repeatRows=1)
    st = [("BACKGROUND", (0, 0), (-1, 0), C["primary"]),
          ("LINEBELOW", (0, 0), (-1, -1), 0.4, C["border"]),
          ("BOX", (0, 0), (-1, -1), 0.4, C["border"]),
          ("VALIGN", (0, 0), (-1, -1), "TOP"),
          ("TOPPADDING", (0, 0), (-1, -1), 4.5), ("BOTTOMPADDING", (0, 0), (-1, -1), 4.5),
          ("LEFTPADDING", (0, 0), (-1, -1), 6), ("RIGHTPADDING", (0, 0), (-1, -1), 6)]
    for i in range(2, len(data), 2):
        st.append(("BACKGROUND", (0, i), (-1, i), C["bg"]))
    t.setStyle(TableStyle(st))
    return [t, Spacer(1, 10)]


PRIO = {"I": '<font color="#DC2626"><b>Indispensable</b></font>',
        "M": '<font color="#D97706"><b>Important</b></font>',
        "S": '<font color="#2563EB"><b>Souhaitable</b></font>'}


def fig(mock, caption, notes=None, title=None):
    parts = ([H2(title)] if title else []) + [mock, cap(caption)]
    out = [KeepTogether(parts)]
    if notes:
        out += L(notes) + [Spacer(1, 6)]
    return out


# ---------------------------------------------------------------- document
class Doc(BaseDocTemplate):
    def __init__(self, fn, **kw):
        BaseDocTemplate.__init__(self, fn, **kw)
        self._seq = 0

    def beforeDocument(self):
        self._seq = 0

    def afterFlowable(self, f):
        if isinstance(f, Paragraph) and f.style.name in ("H1", "H2"):
            lvl = 0 if f.style.name == "H1" else 1
            txt = f.getPlainText()
            self._seq += 1
            key = "h%d" % self._seq
            self.canv.bookmarkPage(key)
            self.canv.addOutlineEntry(txt, key, level=lvl, closed=lvl == 0 and False)
            self.notify("TOCEntry", (lvl, txt, self.page, key))


def on_cover(c, d):
    pw, ph = A4
    c.saveState()
    c.setFillColor(C["primary"]); c.rect(0, ph - 150 * mm, pw, 150 * mm, fill=1, stroke=0)
    c.setFillColor(C["accent"]); c.setFillAlpha(0.22); c.circle(pw - 30 * mm, ph - 30 * mm, 70 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.setFillAlpha(0.06); c.circle(25 * mm, ph - 135 * mm, 45 * mm, fill=1, stroke=0)
    c.setFillAlpha(1)
    c.setFillColor(C["accent"]); c.rect(0, ph - 152 * mm, pw, 2 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.roundRect(22 * mm, ph - 42 * mm, 14 * mm, 14 * mm, 3.5 * mm, fill=1, stroke=0)
    c.setFillColor(C["primary"]); c.setFont("UI-B", 22); c.drawCentredString(29 * mm, ph - 38.6 * mm, "T")
    c.setFillColor(white); c.setFont("UI-B", 16); c.drawString(40 * mm, ph - 37.5 * mm, "Tahiry")
    c.setFont("UI-SB", 9.5); c.setFillColor(HexColor("#FDE6D2"))
    c.drawString(22 * mm, ph - 72 * mm, "C A H I E R   D E S   C H A R G E S")
    c.setFillColor(white); c.setFont("UI-B", 38); c.drawString(22 * mm, ph - 90 * mm, "Portail Tahiry")
    c.setFont("UI", 14)
    c.drawString(22 * mm, ph - 101 * mm, "Lanceur commun et connexion unique (SSO)")
    c.drawString(22 * mm, ph - 108 * mm, "des outils métier de la plateforme")
    x = 22 * mm
    for app in APPS + [APP_SAISIE + ("", True)]:
        c.setFillColor(HexColor(app[2])); c.roundRect(x, ph - 134 * mm, 11 * mm, 11 * mm, 2.8 * mm, fill=1, stroke=0)
        c.setFillColor(white); c.setFont("UI-B", 10); c.drawCentredString(x + 5.5 * mm, ph - 129.8 * mm, app[1])
        x += 14 * mm
    rows = [("Projet", "Plateforme Tahiry : portail de regroupement des outils"),
            ("Document", "Cahier des charges fonctionnel et technique du portail"),
            ("Version", "1.0 : brouillon pour validation"),
            ("Date", "1er décembre 2026"),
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
    c.drawString(22 * mm, 18 * mm, "« Tahiry » est un nom de travail. Les maquettes sont indicatives et seront "
                                   "affinées en haute fidélité (lot L0).")
    c.restoreState()


def on_page(c, d):
    pw, ph = A4
    c.saveState()
    c.setFillColor(C["primary"]); c.roundRect(20 * mm, ph - 14.2 * mm, 4.5 * mm, 4.5 * mm, 1.1 * mm, fill=1, stroke=0)
    c.setFillColor(white); c.setFont("UI-B", 7.5); c.drawCentredString(22.25 * mm, ph - 13 * mm, "T")
    c.setFillColor(C["ink"]); c.setFont("UI-SB", 8); c.drawString(26.5 * mm, ph - 13 * mm, "Cahier des charges · Portail Tahiry")
    c.setFillColor(C["muted"]); c.setFont("UI", 8); c.drawRightString(pw - 20 * mm, ph - 13 * mm, "v1.0 · décembre 2026")
    c.setStrokeColor(C["border"]); c.setLineWidth(0.6); c.line(20 * mm, ph - 16 * mm, pw - 20 * mm, ph - 16 * mm)
    c.line(20 * mm, 14 * mm, pw - 20 * mm, 14 * mm)
    c.setFont("UI", 7.5); c.drawString(20 * mm, 9.5 * mm, "Document confidentiel : diffusion restreinte")
    c.setFillColor(C["primary_dark"]); c.setFont("UI-SB", 8); c.drawRightString(pw - 20 * mm, 9.5 * mm, "Page %d" % d.page)
    c.restoreState()


def build():
    doc = Doc(OUT, pagesize=A4, leftMargin=20 * mm, rightMargin=20 * mm, topMargin=22 * mm, bottomMargin=20 * mm,
              title="Cahier des charges : Portail Tahiry", author="Tahiry", subject="Portail et SSO des outils Tahiry")
    fr = Frame(doc.leftMargin, doc.bottomMargin, doc.width, doc.height, id="f", leftPadding=0, rightPadding=0,
               topPadding=0, bottomPadding=0)
    doc.addPageTemplates([PageTemplate("cover", [fr], onPage=on_cover), PageTemplate("main", [fr], onPage=on_page)])
    S = []
    S += [NextPageTemplate("main"), PageBreak()]

    # Sommaire
    S.append(Paragraph("Sommaire", ss["H1"].clone("toc_t")))
    toc = TableOfContents()
    toc.levelStyles = [ParagraphStyle("t0", fontName="UI-SB", fontSize=10, leading=17, textColor=C["ink"]),
                       ParagraphStyle("t1", fontName="UI", fontSize=8.8, leading=13.5, leftIndent=14,
                                      textColor=C["text"])]
    toc.dotsMinLevel = 0
    S += [toc, PageBreak()]

    # 1. Présentation
    S.append(H1("1. Présentation du projet"))
    S.append(H2("1.1 Contexte"))
    S.append(B("Tahiry est une suite d'outils métier destinée aux <b>institutions financières</b> (microfinances, "
               "banques) et aux <b>entreprises</b> (PME, cabinets comptables) à Madagascar : recouvrement, analyse "
               "de crédit par IA, rapprochement bancaire, conformité KYC, réclamations, paie, saisie comptable par IA."))
    S.append(B("Chaque outil est développé et déployé comme un <b>projet indépendant</b> (code, base de données et "
               "cycle de mise en production séparés). Le <b>portail</b> objet de ce document est le point d'entrée "
               "commun : il liste les outils, gère l'identité unique des utilisateurs (SSO), les organisations, "
               "les droits et les abonnements, et redirige l'utilisateur vers l'outil choisi sans nouvelle connexion."))
    S.append(H2("1.2 Objectifs"))
    S += L(["Offrir une <b>connexion unique</b> à tous les outils (un identifiant, une session, une déconnexion).",
            "Afficher à chaque utilisateur <b>uniquement les outils autorisés</b> par l'abonnement de son "
            "organisation et par son rôle.",
            "Permettre aux clients de <b>gérer eux-mêmes</b> leurs utilisateurs, droits et factures (moins de "
            "support pour l'éditeur).",
            "Servir de <b>vitrine commerciale</b> : les outils non souscrits sont visibles et proposent une "
            "démonstration (vente additionnelle).",
            "Fournir aux outils une <b>base commune</b> : identité, droits, abonnement, sélecteur d'applications."])
    S.append(H2("1.3 Périmètre"))
    S += tbl([["Inclus dans ce cahier des charges", "Hors périmètre (projets séparés)"],
              ["Portail client (lanceur, utilisateurs, abonnements, factures, support)",
               "Fonctionnalités internes de chaque outil (recouvrement, crédit, KYC…)"],
              ["Serveur d'authentification Keycloak (configuration, thème, 2FA)",
               "Site vitrine marketing public (peut réutiliser la charte)"],
              ["Back-office super-admin de l'éditeur", "Application mobile native (le portail est responsive / PWA)"],
              ["API commune et composant « sélecteur d'applications »", "Paiement en ligne automatisé (prévu en v2)"],
              ["Intégration SSO du premier outil (Recouvrement) comme référence", "Migration des données historiques des clients"]],
             [W / 2, W / 2])
    S.append(H2("1.4 Indicateurs de réussite"))
    S += tbl([["Indicateur", "Cible à 3 mois après mise en production"],
              ["Temps pour ouvrir un outil depuis la connexion", "Moins de 10 secondes, sans ressaisie du mot de passe"],
              ["Organisations gérant seules leurs utilisateurs", "80 % sans intervention du support"],
              ["Demandes de démo générées depuis les outils non souscrits", "Au moins 5 par mois"],
              ["Disponibilité mensuelle du portail", "99,5 % ou plus"],
              ["Incidents de sécurité majeurs", "0"]], [W * 0.55, W * 0.45])

    # 2. Utilisateurs
    S.append(PageBreak())
    S.append(H1("2. Utilisateurs et rôles"))
    S.append(B("Le portail distingue les rôles <b>portail</b> (ce que l'utilisateur peut faire dans le portail) "
               "et les rôles <b>par outil</b> (ce qu'il peut faire dans chaque outil, attribués depuis le portail "
               "et transmis dans le jeton SSO)."))
    S += tbl([["Rôle", "Qui", "Droits principaux"],
              ["Super-administrateur", "Équipe Tahiry (éditeur)",
               "Toutes les organisations, catalogue d'outils, plans, abonnements, factures, journal global, "
               "assistance par emprunt d'identité (journalisé)."],
              ["Administrateur d'organisation", "DSI, directeur ou responsable désigné chez le client",
               "Profil de l'organisation, agences, invitation et désactivation des utilisateurs, attribution des "
               "rôles par outil, consultation des abonnements et factures, journal de son organisation."],
              ["Gestionnaire facturation", "Comptable ou DAF du client",
               "Abonnements, factures, moyens de paiement. Pas de gestion des utilisateurs."],
              ["Utilisateur", "Agent, analyste, chargé de recouvrement…",
               "Accès au lanceur et aux outils attribués, profil, sécurité du compte, notifications, support."],
              ["Visiteur (non connecté)", "Prospect",
               "Page de connexion, mot de passe oublié, activation d'invitation, page publique de demande de démo."]],
             [W * 0.22, W * 0.26, W * 0.52])
    S.append(H2("2.1 Rôles par outil (exemple)"))
    S += tbl([["Outil", "Rôles disponibles", "Défini par"],
              ["Recouvrement", "Administrateur, Superviseur, Agent de recouvrement, Lecture seule", "Catalogue (back-office)"],
              ["Analyse crédit IA", "Administrateur, Analyste, Comité, Lecture seule", "Catalogue (back-office)"],
              ["Rapprochement", "Administrateur, Comptable, Lecture seule", "Catalogue (back-office)"]],
             [W * 0.22, W * 0.53, W * 0.25])
    S += note("Chaque outil déclare sa liste de rôles dans le catalogue. Le portail n'interprète pas ces rôles : "
              "il les attribue et les transmet. Chaque outil reste maître de ses propres permissions internes.")

    # 3. Fonctionnalités
    S.append(PageBreak())
    S.append(H1("3. Exigences fonctionnelles"))
    S.append(B("Priorités : " + PRIO["I"] + " = requis pour la mise en production (MVP), " + PRIO["M"] +
               " = attendu dans les 3 mois suivants, " + PRIO["S"] + " = version ultérieure."))
    groups = [
        ("3.1 Authentification et sécurité du compte", [
            ("F-01", "Connexion SSO", "Connexion via Keycloak (OpenID Connect, flux Authorization Code + PKCE). "
             "Une session unique pour le portail et tous les outils.", "I"),
            ("F-02", "Mot de passe oublié", "Réinitialisation par lien e-mail (valide 30 min) ou code SMS.", "I"),
            ("F-03", "Double authentification", "TOTP (application d'authentification) ou code SMS. "
             "Obligatoire pour les administrateurs, optionnelle pour les utilisateurs.", "I"),
            ("F-04", "Déconnexion globale", "La déconnexion ferme la session du portail et de tous les outils.", "I"),
            ("F-05", "Protection contre les attaques", "Verrouillage temporaire après 5 échecs, captcha après 3, "
             "alerte e-mail en cas de connexion depuis un nouvel appareil.", "I"),
            ("F-06", "Sessions actives", "L'utilisateur voit ses sessions (appareil, lieu, date) et peut les révoquer.", "M"),
        ]),
        ("3.2 Lanceur d'outils", [
            ("F-10", "Tableau de bord", "Accueil personnalisé : outils autorisés sous forme de cartes "
             "(icône, nom, description, statut), alertes d'abonnement, activité récente.", "I"),
            ("F-11", "Ouverture d'un outil", "Un clic ouvre l'outil (même onglet ou nouvel onglet selon la "
             "préférence) avec connexion automatique par SSO.", "I"),
            ("F-12", "Outils non souscrits", "Affichés grisés avec un cadenas. Le clic ouvre une fiche "
             "(description, bénéfices, prix indicatif) avec « Demander une démo ».", "I"),
            ("F-13", "Recherche et favoris", "Recherche instantanée, épinglage et réorganisation des outils.", "M"),
            ("F-14", "État des outils", "Indicateur en ligne / maintenance par outil (contrôle de santé "
             "toutes les minutes) et message de maintenance planifiée.", "M"),
            ("F-15", "Annonces", "Bandeau de nouveautés et d'informations publié depuis le back-office.", "S"),
        ]),
        ("3.3 Organisation et utilisateurs", [
            ("F-20", "Profil de l'organisation", "Raison sociale, NIF, STAT, adresse, logo, contacts, fuseau horaire.", "I"),
            ("F-21", "Invitation", "Invitation par e-mail ou SMS avec lien d'activation valable 72 h, relance "
             "et annulation possibles.", "I"),
            ("F-22", "Rôles et accès", "Attribution d'un rôle portail et d'un rôle par outil. Limite d'utilisateurs "
             "selon le plan.", "I"),
            ("F-23", "Désactivation", "Désactiver ou réactiver un utilisateur. Effet immédiat dans tous les outils "
             "(révocation des sessions, webhook).", "I"),
            ("F-24", "Agences", "Création d'agences ou de sites, rattachement des utilisateurs, transmis aux outils.", "M"),
            ("F-25", "Import en masse", "Import CSV des utilisateurs avec rapport d'erreurs.", "M"),
        ]),
        ("3.4 Abonnements et facturation", [
            ("F-30", "Mes abonnements", "Plan, période, outils inclus, nombre d'utilisateurs autorisés, "
             "jours restants.", "I"),
            ("F-31", "Alertes d'échéance", "Notifications à J-30, J-7 et J-1 (e-mail, SMS, bandeau).", "I"),
            ("F-32", "Factures", "Factures PDF conformes (NIF, STAT, TVA), téléchargement et historique.", "I"),
            ("F-33", "Expiration", "Blocage automatique des accès à expiration, après un délai de grâce "
             "paramétrable (7 jours par défaut). Les données sont conservées.", "I"),
            ("F-34", "Évolution du plan", "Demande d'ajout d'outil, d'utilisateurs ou de changement de plan, "
             "traitée depuis le back-office.", "M"),
            ("F-35", "Paiement en ligne", "Paiement MVola, Orange Money ou carte, rapprochement automatique.", "S"),
        ]),
        ("3.5 Notifications, assistance et audit", [
            ("F-40", "Centre de notifications", "Cloche avec historique : invitations, échéances, maintenance, "
             "réponses du support.", "I"),
            ("F-41", "Assistance", "Formulaire de demande (catégorie, outil, capture d'écran) et lien WhatsApp direct.", "I"),
            ("F-42", "Aide en ligne", "FAQ et guides par outil, recherche.", "S"),
            ("F-50", "Journal d'audit", "Connexions, invitations, changements de droits, ouvertures d'outils, "
             "exports. Filtres et export CSV. Conservation de 12 mois.", "I"),
        ]),
        ("3.6 Back-office éditeur (super-admin)", [
            ("F-60", "Organisations", "Créer, modifier, suspendre une organisation et voir ses utilisateurs et "
             "abonnements.", "I"),
            ("F-61", "Catalogue d'outils", "Nom, code, URL, icône, couleur, description, rôles, client OIDC "
             "associé, statut (actif, bêta, maintenance).", "I"),
            ("F-62", "Plans et abonnements", "Définir les plans (outils inclus, prix, utilisateurs max), créer et "
             "renouveler les abonnements, générer les factures.", "I"),
            ("F-63", "Indicateurs", "Organisations actives, utilisateurs, revenu mensuel récurrent, "
             "renouvellements à venir, usage par outil.", "M"),
            ("F-64", "Demandes de démo", "Liste et suivi des demandes (nouveau, contacté, démo faite, gagné, perdu).", "M"),
            ("F-65", "Emprunt d'identité", "Se connecter « en tant que » un utilisateur pour l'assistance, avec son "
             "accord et une journalisation complète.", "S"),
        ]),
        ("3.7 Intégration des outils", [
            ("F-70", "API d'identité", "GET /api/me et /api/me/apps : profil, organisation, outils et rôles.", "I"),
            ("F-71", "API de droits", "GET /api/organizations/{id}/entitlements : outils et limites de "
             "l'abonnement, pour vérification par les outils.", "I"),
            ("F-72", "Sélecteur d'applications", "Composant web réutilisable (Web Component) affichant la grille "
             "des outils dans l'en-tête de chaque outil.", "I"),
            ("F-73", "Webhooks", "Événements envoyés aux outils : utilisateur désactivé, rôle modifié, "
             "abonnement expiré. Signés HMAC, avec relances.", "M"),
            ("F-80", "Langues", "Interface en français et en malgache, anglais en option.", "M"),
        ]),
    ]
    for gt, rows in groups:
        S.append(H2(gt))
        data = [["ID", "Fonctionnalité", "Description", "Priorité"]]
        data += [[a, "<b>%s</b>" % b, c, PRIO[d]] for a, b, c, d in rows]
        S += tbl(data, [W * 0.08, W * 0.2, W * 0.55, W * 0.17])

    # 4. Parcours
    S.append(PageBreak())
    S.append(H1("4. Parcours utilisateurs"))
    S.append(H2("4.1 Première connexion d'un utilisateur invité"))
    S += L(["L'administrateur de l'organisation invite l'utilisateur (e-mail ou téléphone) et choisit ses outils et rôles.",
            "L'utilisateur reçoit un lien d'activation (72 h), crée son mot de passe et, si exigé, active la double "
            "authentification.",
            "Il arrive sur le lanceur, qui affiche ses outils. Une visite guidée de 3 étapes est proposée."])
    S += fig(Mock(W, 258, m_sequence), "Figure 1 : diagramme de séquence de la connexion unique. "
             "Étapes 1 à 6 : connexion au portail. Étapes 7 à 11 : ouverture d'un outil sans ressaisie.",
             title="4.2 Ouverture d'un outil par connexion unique (SSO)")
    S.append(H2("4.3 Découverte d'un outil non souscrit"))
    S += L(["L'utilisateur clique sur une carte grisée et la fiche de l'outil s'ouvre (fenêtre modale).",
            "Il clique sur « Demander une démo ». La demande est enregistrée avec l'organisation, l'outil et son "
            "message, et l'équipe commerciale est notifiée.",
            "Le suivi est fait dans le back-office (F-64)."])
    S.append(H2("4.4 Renouvellement d'un abonnement"))
    S += L(["Alertes automatiques à J-30, J-7 et J-1 (bandeau, e-mail, SMS) à l'administrateur et au gestionnaire "
            "facturation.",
            "La facture est disponible dans le portail. Le paiement se fait par virement ou mobile money (manuel au "
            "MVP, automatisé en v2).",
            "Le super-admin enregistre le paiement et l'abonnement est prolongé. Sans paiement, les accès sont "
            "bloqués après le délai de grâce, mais les données sont conservées."])

    # 5. Charte graphique
    S.append(PageBreak())
    S.append(H1("5. Charte graphique"))
    S.append(H2("5.1 Principes"))
    S += L(["<b>Confiance et sobriété</b> : le public est financier (IMF, banques, cabinets). Pas d'effets "
            "superflus, des couleurs maîtrisées.",
            "<b>Identité malgache discrète</b> : un vert inspiré du ravinala et un orange inspiré de la latérite.",
            "<b>Lisibilité sur écrans d'entrée de gamme</b> : contrastes conformes WCAG 2.1 AA, textes de 12 px "
            "minimum, zones cliquables de 40 px sur mobile.",
            "<b>Chaque outil a sa couleur</b> d'identité, utilisée sur son icône et dans son en-tête. Le portail "
            "garde la couleur principale."])
    S.append(H2("5.2 Couleurs principales"))
    S.append(m_swatches([("Vert Ravinala", "#0F766E", "Couleur principale : boutons, liens, menu actif"),
                         ("Vert profond", "#115E59", "Survol, titres, texte sur fond vert clair"),
                         ("Vert clair", "#CCFBF1", "Fond d'élément actif, mises en avant"),
                         ("Orange latérite", "#E07A2E", "Accent : alertes commerciales, nouveautés"),
                         ("Orange foncé", "#9A4A12", "Texte sur fond orange clair"),
                         ("Orange clair", "#FDEBDC", "Fond des bandeaux d'alerte d'abonnement")]))
    S.append(Spacer(1, 6))
    S += note("Contraste : le texte blanc sur le vert principal (#0F766E) respecte le niveau AA (environ 5,5:1). "
              "Le texte blanc sur l'orange (#E07A2E) ne le respecte pas pour les petits textes : n'utiliser "
              "l'orange en fond qu'avec du texte de 14 px gras minimum, sinon utiliser l'orange foncé sur fond "
              "orange clair.", "accent")
    S.append(H2("5.3 Couleurs neutres"))
    S.append(m_swatches([("Encre", "#0F172A", "Titres et texte fort"), ("Texte", "#334155", "Texte courant"),
                         ("Gris secondaire", "#64748B", "Libellés, aides, textes désactivés"),
                         ("Bordure", "#E2E8F0", "Bordures, séparateurs"), ("Fond", "#F8FAFC", "Fond de page, menu latéral"),
                         ("Blanc", "#FFFFFF", "Cartes, modales, champs")]))
    S.append(H2("5.4 Couleurs de statut"))
    S.append(m_swatches([("Succès", "#16A34A", "Actif, payé, opération réussie"),
                         ("Avertissement", "#D97706", "En attente, à renouveler"),
                         ("Erreur", "#DC2626", "Expiré, suspendu, erreur"),
                         ("Information", "#2563EB", "Pilote, information, maintenance")]))
    S.append(H2("5.5 Couleurs d'identité des outils"))
    S.append(m_swatches([(a[0], a[2], "Icône « %s » et en-tête de l'outil" % a[1]) for a in APPS] +
                        [(APP_SAISIE[0], APP_SAISIE[2], "Icône « SK » et en-tête de l'outil")]))
    S.append(H2("5.6 Mode sombre (version ultérieure)"))
    S.append(m_swatches([("Fond sombre", "#0B1220", "Fond de page"), ("Surface", "#111827", "Cartes, menus"),
                         ("Bordure sombre", "#1F2937", "Séparateurs"), ("Texte clair", "#E5E7EB", "Texte courant"),
                         ("Vert lumineux", "#2DD4BF", "Couleur principale en mode sombre"),
                         ("Orange doux", "#F0A060", "Accent en mode sombre")]))
    S.append(H2("5.7 Typographie"))
    S.append(B("Police de l'interface : <b>Inter</b> (Google Fonts, libre), avec repli sur la police système "
               "(Segoe UI, Roboto, -apple-system, sans-serif). Chiffres tabulaires pour les montants. "
               "L'aperçu ci-dessous est rendu en Segoe UI."))
    S += fig(Mock(W, 196, m_typo), "Figure 2 : échelle typographique")
    S += fig(Mock(W, 342, m_components), "Figure 3 : bibliothèque de composants (boutons, badges, champs, "
             "alertes, cartes outil)", title="5.8 Composants d'interface")
    S.append(H2("5.9 Logo (piste)"))
    S.append(B("Monogramme « T » blanc dans un carré arrondi vert, accompagné du mot « Tahiry » en Inter Bold. "
               "Piste à explorer : une feuille stylisée de ravinala intégrée au « T ». Le logo définitif sera "
               "réalisé au lot L0 (format SVG, versions claire et sombre, favicon)."))

    # 6. Maquettes
    S.append(PageBreak())
    S.append(H1("6. Maquettes des écrans"))
    S.append(B("Les maquettes ci-dessous sont des <b>maquettes fil de fer colorées</b> indiquant la disposition, "
               "les contenus et la charte. Elles seront reprises en haute fidélité (Figma) au lot L0. Les noms et "
               "données affichés sont fictifs."))
    S += fig(Mock(W, 290, m_login), "Maquette 1 : connexion (page servie par Keycloak avec le thème Tahiry)", title="6.1 Page de connexion",
             notes=["Page hébergée par Keycloak avec un thème personnalisé : le portail ne manipule jamais les mots de passe.",
              "Connexion par e-mail et mot de passe, ou par code SMS. Sélecteur de langue FR / MG.",
              "Lien d'assistance WhatsApp visible avant connexion (comptes bloqués, mots de passe oubliés)."])
    S += fig(Mock(W, 352, m_dashboard), "Maquette 2 : lanceur d'outils de l'organisation « IMF Fanilo »", title="6.2 Lanceur (tableau de bord)",
             notes=["Les cartes actives ouvrent l'outil en un clic (SSO). Les cartes grisées ouvrent la fiche de l'outil.",
              "Bandeau d'échéance d'abonnement visible uniquement par les administrateurs et la facturation.",
              "Le menu latéral s'adapte au rôle : un utilisateur simple ne voit que Accueil, Mes outils, Support."])
    S += fig(Mock(W, 290, m_modal), "Maquette 3 : fenêtre de découverte d'un outil non souscrit", title="6.3 Fiche d'un outil non souscrit",
             notes=["Le contenu (description, bénéfices, prix indicatif) est géré dans le catalogue du back-office.",
              "« Demander une démo » crée une demande suivie dans le back-office (F-64)."])
    S += fig(Mock(W, 300, m_users), "Maquette 4 : utilisateurs de l'organisation et leurs accès", title="6.4 Gestion des utilisateurs",
             notes=["Les icônes colorées indiquent les outils accessibles. Le menu « … » permet de modifier les rôles, "
              "renvoyer l'invitation, désactiver.",
              "Le panneau d'édition (latéral) liste chaque outil souscrit avec un sélecteur de rôle."])
    S += fig(Mock(W, 328, m_billing), "Maquette 5 : abonnement en cours, échéance et factures", title="6.5 Abonnements et factures",
             notes=["Montants en Ariary, HT et TTC. Factures PDF avec NIF et STAT de l'éditeur et du client.",
              "« Ajouter un outil » ouvre une demande traitée par l'éditeur au MVP."])
    S += fig(Mock(W, 270, m_switcher), "Maquette 6 : grille des outils intégrée dans l'en-tête de l'outil Recouvrement", title="6.6 Sélecteur d'applications dans un outil",
             notes=["Composant web commun, chargé par chaque outil quelle que soit sa technologie.",
              "Il interroge /api/me/apps et affiche les outils autorisés. Les outils non souscrits renvoient vers "
              "leur fiche dans le portail."])
    S += fig(Mock(W, 332, m_mobile), "Maquette 7 : connexion et lanceur sur mobile (largeur 360 px)", title="6.7 Version mobile",
             notes=["Mise en page en liste sur mobile, navigation en bas d'écran.",
              "Installable comme application (PWA). Poids de la page initiale inférieur à 300 Ko pour la 3G."])
    S += fig(Mock(W, 330, m_admin), "Maquette 8 : tableau de bord du super-administrateur", title="6.8 Back-office éditeur",
             notes=["Accessible uniquement sur admin.tahiry.mg, avec double authentification obligatoire.",
              "Indicateurs clés et liste des organisations avec leur statut d'abonnement."])

    # 7. Exigences non fonctionnelles
    S.append(PageBreak())
    S.append(H1("7. Exigences non fonctionnelles"))
    S += tbl([["Catégorie", "Exigence"],
              ["Performance", "Lanceur affiché en moins de 2 s en 4G et moins de 4 s en 3G. JavaScript initial "
               "inférieur à 300 Ko compressé. API : 95 % des réponses en moins de 300 ms."],
              ["Disponibilité", "99,5 % par mois. Page de maintenance dédiée. Supervision externe toutes les minutes "
               "avec alerte SMS ou e-mail."],
              ["Sécurité", "HTTPS uniquement (TLS 1.2+, HSTS). Référentiel OWASP ASVS niveau 2. En-têtes CSP. "
               "Cookies HttpOnly, Secure, SameSite. Limitation de débit sur l'authentification et l'API. "
               "Secrets hors du code. Mises à jour de sécurité mensuelles."],
              ["Mots de passe et identité", "Gérés exclusivement par Keycloak : 10 caractères minimum, contrôle des "
               "mots de passe compromis, 2FA obligatoire pour les administrateurs, jetons d'accès de 5 min avec "
               "renouvellement."],
              ["Données personnelles", "Conformité à la loi malgache sur la protection des données personnelles "
               "(loi n° 2014-038, à confirmer avec un juriste) et au RGPD pour les clients européens. Registre "
               "des traitements, droit d'accès et de suppression."],
              ["Isolation", "Données de chaque organisation strictement séparées (contrôle systématique de "
               "l'organisation sur chaque requête, tests automatisés dédiés)."],
              ["Sauvegardes", "Quotidiennes, chiffrées, stockées hors du serveur, conservées 30 jours. Restauration "
               "testée chaque mois. Perte de données maximale 24 h, remise en service en moins de 4 h."],
              ["Compatibilité", "Chrome, Edge, Firefox (2 dernières versions), Safari iOS 15+, Chrome Android 8+. "
               "Responsive à partir de 360 px."],
              ["Accessibilité", "WCAG 2.1 niveau AA : contrastes, navigation au clavier, libellés des champs, "
               "focus visible."],
              ["Langues", "Français par défaut, malgache. Textes externalisés dans des fichiers de traduction."],
              ["Journalisation", "Journaux techniques centralisés (90 jours). Journal d'audit métier (12 mois), "
               "non modifiable."],
              ["Déploiement", "Conteneurs Docker. Environnements développement, recette, production. "
               "Installable chez un client (banque) sans dépendance cloud obligatoire."],
              ["Qualité du code", "Tests automatisés (couverture d'au moins 70 % sur la logique métier), revue de code, "
               "intégration continue, documentation d'installation et d'API."]],
             [W * 0.22, W * 0.78])

    # 8. Architecture
    S.append(PageBreak())
    S.append(H1("8. Architecture technique"))
    S.append(H2("8.1 Vue d'ensemble"))
    S += fig(Mock(W, 266, m_arch), "Figure 4 : architecture : portail, SSO et outils indépendants derrière un "
             "même reverse proxy")
    S.append(H2("8.2 Choix technologiques"))
    S += tbl([["Composant", "Technologie", "Justification"],
              ["Interface du portail", "React + Inertia.js, Tailwind CSS, Vite", "Application rapide sans API "
               "séparée à maintenir, et compétences existantes"],
              ["Serveur du portail", "Laravel (version stable), PHP 8.3+", "Productivité, files d'attente, "
               "génération de PDF, écosystème riche"],
              ["Authentification", "Keycloak (OpenID Connect)", "Open source, SSO, 2FA, déconnexion globale, "
               "thèmes, installable chez une banque"],
              ["Connexion Laravel ↔ Keycloak", "Laravel Socialite + fournisseur Keycloak", "Intégration standard"],
              ["Base de données", "MySQL 8 (portail), PostgreSQL (Keycloak)", "Maîtrise existante, "
               "base recommandée pour Keycloak"],
              ["Cache et files d'attente", "Redis + Laravel Horizon", "E-mails, SMS, webhooks, PDF en arrière-plan"],
              ["Stockage de fichiers", "MinIO (compatible S3)", "Logos, factures, pièces jointes, auto-hébergeable"],
              ["Reverse proxy", "Traefik + Let's Encrypt", "Sous-domaines et certificats automatiques"],
              ["Sélecteur d'applications", "Web Component (Lit ou JavaScript natif)", "Utilisable par tous les "
               "outils quelle que soit leur technologie"],
              ["Supervision", "Uptime Kuma, Sentry, journaux centralisés", "Détection rapide des incidents"],
              ["Intégration continue", "GitHub Actions + registre Docker", "Tests et déploiement automatisés"]],
             [W * 0.24, W * 0.33, W * 0.43])
    S.append(H2("8.3 Domaines"))
    S += tbl([["Adresse", "Rôle"],
              ["portail.tahiry.mg", "Portail client (lanceur, utilisateurs, abonnements)"],
              ["auth.tahiry.mg", "Keycloak : connexion, 2FA, mot de passe oublié"],
              ["admin.tahiry.mg", "Back-office éditeur (accès restreint par IP et 2FA)"],
              ["recouvrement.tahiry.mg, credit.tahiry.mg…", "Un sous-domaine par outil indépendant"],
              ["cdn.tahiry.mg", "Composant sélecteur, icônes, polices"]], [W * 0.4, W * 0.6])
    S += note("Le nom de domaine « tahiry.mg » est un exemple. Vérifier la disponibilité du nom et du domaine "
              "avant toute communication.")

    # 9. Modèle de données
    S.append(PageBreak())
    S.append(H1("9. Modèle de données"))
    S.append(B("La base du portail ne contient que les données communes. Chaque outil possède sa propre base et "
               "référence l'organisation (<b>organisation_id</b>) et l'utilisateur (<b>identifiant_keycloak</b>)."))
    S += fig(Mock(W, 362, m_er), "Figure 5 : schéma des tables du portail (en orange : identifiants et clés étrangères)")
    S.append(H2("9.1 Conventions de nommage"))
    S.append(B("Les noms de tables et de colonnes sont en <b>français</b>, pour le portail comme pour tous les "
               "outils de la plateforme."))
    S += tbl([["Règle", "Convention", "Exemple"],
              ["Casse", "snake_case, minuscules, <b>sans accents</b> ni espaces", "demandes_demo, montant_ttc"],
              ["Tables", "Nom au pluriel", "organisations, factures"],
              ["Table de liaison", "Les deux entités au singulier puis au pluriel, ou un nom métier",
               "offre_outils, acces_outils"],
              ["Clé primaire", "id (entier auto-incrémenté ou UUID)", "id"],
              ["Clé étrangère", "&lt;entité au singulier&gt;_id", "organisation_id, abonnement_id"],
              ["Dates et heures", "Suffixe _le", "cree_le, modifie_le, expire_le, payee_le"],
              ["Booléens", "Préfixe est_ ou a_", "est_actif, a_2fa"],
              ["Montants", "Préfixe montant_ ou prix_, en Ariary (entier)", "montant_ht, prix_mensuel"],
              ["Données JSON", "Suffixe _json", "roles_json, donnees_json"],
              ["Statuts", "Colonne statut avec des valeurs en minuscules", "actif, suspendu, expire"]],
             [W * 0.2, W * 0.45, W * 0.35])
    S += note("Laravel déduit les noms de tables et de clés à partir de l'anglais. Avec des noms français, chaque "
              "modèle doit déclarer sa table (<b>$table</b>), ses clés étrangères dans les relations et ses "
              "horodatages (<b>const CREATED_AT = 'cree_le'</b>, <b>const UPDATED_AT = 'modifie_le'</b>). "
              "Les routes d'API restent en anglais, selon l'usage REST.")
    S.append(H2("9.2 Dictionnaire des tables"))
    S += tbl([["Table", "Champs principaux", "Rôle"],
              ["organisations", "id, nom, type (imf, banque, pme, cabinet, ecole), nif, stat, adresse, chemin_logo, "
               "statut, cree_le, modifie_le", "Clients de la plateforme"],
              ["agences", "id, organisation_id, nom, region", "Agences ou sites d'une organisation"],
              ["utilisateurs", "id, identifiant_keycloak, organisation_id, agence_id, nom, email, telephone, "
               "role_portail, langue, statut, derniere_connexion_le", "Profil local lié à l'identité Keycloak"],
              ["outils", "id, code, nom, url, icone, couleur, description, roles_json, client_oidc_id, url_sante, "
               "statut", "Catalogue des outils"],
              ["offres", "id, code, nom, prix_mensuel, cycle_facturation, max_utilisateurs", "Offres commerciales"],
              ["offre_outils", "offre_id, outil_id", "Outils inclus dans une offre"],
              ["abonnements", "id, organisation_id, offre_id, debut_le, fin_le, jours_grace, max_utilisateurs, statut",
               "Abonnement d'une organisation"],
              ["acces_outils", "utilisateur_id, outil_id, role", "Accès et rôle d'un utilisateur dans un outil"],
              ["invitations", "id, organisation_id, email, telephone, roles_json, jeton_hash, expire_le, acceptee_le",
               "Invitations en attente"],
              ["factures", "id, abonnement_id, numero, periode, montant_ht, montant_tva, montant_ttc, statut, "
               "payee_le, moyen_paiement, chemin_pdf", "Factures"],
              ["demandes_demo", "id, organisation_id, utilisateur_id, outil_id, message, statut, assignee_a",
               "Demandes de démonstration"],
              ["notifications", "id, utilisateur_id, canal, modele, donnees_json, statut, lue_le",
               "Notifications envoyées"],
              ["journal_audit", "id, organisation_id, utilisateur_id, action, entite, entite_id, avant_json, "
               "apres_json, ip, navigateur, cree_le", "Journal d'audit non modifiable"],
              ["envois_webhooks", "id, outil_id, evenement, donnees_json, statut, tentatives, prochain_essai_le",
               "Suivi des webhooks vers les outils"]],
             [W * 0.2, W * 0.55, W * 0.25])

    # 10. API
    S.append(H1("10. API du portail"))
    S.append(B("API REST en JSON, protégée par jeton Keycloak (Bearer). Les outils utilisent un compte de service "
               "(client credentials) pour les appels serveur à serveur."))
    S += tbl([["Méthode", "Route", "Description", "Accès"],
              ["GET", "/api/me", "Profil, organisation, agence, langue", "Utilisateur"],
              ["GET", "/api/me/apps", "Outils autorisés avec URL, icône, couleur, rôle", "Utilisateur"],
              ["GET", "/api/organizations/{id}/entitlements", "Outils, limites et statut de l'abonnement", "Outil (service)"],
              ["GET", "/api/organizations/{id}/users", "Utilisateurs et rôles pour un outil donné", "Outil (service)"],
              ["POST", "/api/invitations", "Inviter un utilisateur", "Admin organisation"],
              ["PATCH", "/api/users/{id}", "Modifier rôle, accès, statut", "Admin organisation"],
              ["GET", "/api/invoices", "Liste des factures de l'organisation", "Admin, facturation"],
              ["POST", "/api/demo-requests", "Créer une demande de démo", "Utilisateur"],
              ["GET", "/api/apps/status", "État de disponibilité des outils", "Utilisateur"],
              ["Webhook", "user.disabled · user.role_changed · subscription.expired · subscription.renewed",
               "Événements poussés vers l'URL déclarée par chaque outil (signature HMAC)", "Portail → outil"]],
             [W * 0.1, W * 0.33, W * 0.39, W * 0.18])

    # 11. Planning
    S.append(PageBreak())
    S.append(H1("11. Planning prévisionnel"))
    S.append(B("Estimation pour un développeur Full Stack à temps plein, avec un appui ponctuel pour le design "
               "haute fidélité. Soit environ 12 semaines jusqu'à la mise en production."))
    S += fig(Mock(W, 210, m_gantt), "Figure 6 : planning par lots sur 12 semaines (losanges rouges : jalons)")
    S += tbl([["Lot", "Contenu", "Livrable"],
              ["L0", "Ateliers, validation de ce cahier des charges, maquettes haute fidélité, logo", "Maquettes Figma validées"],
              ["L1", "Serveur, Docker, Traefik, Keycloak (realm, thème, 2FA), CI/CD, sauvegardes", "Environnements opérationnels"],
              ["L2", "Connexion SSO, lanceur, fiches outils, déconnexion globale", "Démo SSO de bout en bout"],
              ["L3", "Organisations, agences, invitations, rôles par outil, journal d'audit", "Gestion autonome des utilisateurs"],
              ["L4", "Plans, abonnements, factures PDF, alertes d'échéance, blocage à expiration", "Facturation opérationnelle"],
              ["L5", "Back-office : organisations, catalogue, plans, indicateurs, demandes de démo", "Back-office éditeur"],
              ["L6", "API, webhooks, sélecteur d'applications, intégration de l'outil Recouvrement", "Premier outil connecté"],
              ["L7", "Recette, tests de sécurité, corrections, documentation, mise en production", "Version 1.0 en production"]],
             [W * 0.08, W * 0.6, W * 0.32])

    # 12. Recette
    S.append(H1("12. Livrables et critères de recette"))
    S.append(H2("12.1 Livrables"))
    S += L(["Code source du portail, de la configuration Keycloak et du sélecteur (dépôts Git).",
            "Fichiers Docker et procédure d'installation (y compris installation chez un client).",
            "Documentation de l'API (OpenAPI) et guide d'intégration d'un nouvel outil.",
            "Guide administrateur d'organisation et guide super-admin (FR, MG).",
            "Maquettes haute fidélité et kit de la charte (couleurs, typographie, composants, logo)."])
    S.append(H2("12.2 Critères d'acceptation principaux"))
    S += tbl([["Scénario", "Résultat attendu"],
              ["Connexion puis ouverture de l'outil Recouvrement", "Arrivée dans l'outil connecté, sans saisie, en "
               "moins de 10 s"],
              ["Déconnexion depuis un outil", "Le portail et les autres outils demandent une nouvelle connexion"],
              ["Désactivation d'un utilisateur par l'administrateur", "Accès refusé dans tous les outils en moins de "
               "5 minutes"],
              ["Utilisateur sans rôle sur un outil", "L'outil n'apparaît pas ou apparaît verrouillé, et l'accès direct "
               "par URL est refusé"],
              ["Abonnement expiré (après délai de grâce)", "Outils bloqués, message clair, données conservées"],
              ["Organisation A tente d'accéder aux données de B", "Refus systématique (tests automatisés dédiés)"],
              ["Affichage mobile 360 px", "Aucun défilement horizontal, tous les parcours réalisables"],
              ["Test d'intrusion de base (OWASP Top 10)", "Aucune faille critique ou élevée non corrigée"]],
             [W * 0.45, W * 0.55])

    # 13. Budget & risques
    S.append(PageBreak())
    S.append(H1("13. Budget d'exploitation estimatif"))
    S += tbl([["Poste", "Estimation", "Remarque"],
              ["Serveur VPS (4 vCPU, 8 Go RAM)", "40 000 à 80 000 Ar / mois", "Suffisant pour le portail, Keycloak et "
               "les premiers outils"],
              ["Stockage des sauvegardes externes", "10 000 à 25 000 Ar / mois", "Stockage objet chez un second fournisseur"],
              ["Nom de domaine", "50 000 à 150 000 Ar / an", "Selon l'extension (.mg, .com)"],
              ["E-mail transactionnel", "0 à 50 000 Ar / mois", "Offres gratuites jusqu'à un certain volume"],
              ["SMS (OTP, alertes)", "Au volume", "Tarif à négocier avec une passerelle locale"],
              ["Design haute fidélité et logo", "1 à 3 M Ar (ponctuel)", "Option : freelance local"],
              ["Test de sécurité externe", "1 à 4 M Ar (ponctuel)", "Recommandé avant l'arrivée d'une banque"]],
             [W * 0.34, W * 0.28, W * 0.38])
    S += note("Montants indicatifs (décembre 2026), à confirmer par des devis. Le coût principal du projet est le "
              "temps de développement (environ 12 semaines).")
    S.append(H1("14. Risques et parades"))
    S += tbl([["Risque", "Impact", "Parade"],
              ["Complexité de Keycloak (configuration, mises à jour)", "Moyen",
               "Configuration versionnée (export du realm), environnement de recette, montée de version planifiée"],
              ["Point unique de défaillance (si l'authentification tombe, tout tombe)", "Élevé",
               "Supervision, sauvegardes, redémarrage automatique, haute disponibilité dès les premiers clients bancaires"],
              ["Fuite de données entre organisations", "Élevé",
               "Contrôle de l'organisation sur chaque requête, tests automatisés, revue de code"],
              ["Connexion internet instable chez les clients", "Moyen",
               "Pages légères, sessions longues avec renouvellement silencieux, messages d'erreur clairs"],
              ["Dérive du périmètre (le portail devient un outil métier)", "Moyen",
               "Toute fonctionnalité métier va dans un outil, jamais dans le portail"],
              ["Adoption de la double authentification", "Faible",
               "Code SMS en alternative à l'application, guide en malgache"]],
             [W * 0.36, W * 0.12, W * 0.52])

    # Annexe
    S.append(H1("Annexe : glossaire"))
    S += tbl([["Terme", "Définition"],
              ["SSO", "Single Sign-On : connexion unique donnant accès à plusieurs applications"],
              ["OIDC", "OpenID Connect : protocole standard d'authentification utilisé par Keycloak"],
              ["PKCE", "Mécanisme qui sécurise l'échange du code d'autorisation OIDC"],
              ["Keycloak", "Serveur d'identité open source (utilisateurs, connexion, 2FA, jetons)"],
              ["2FA / TOTP", "Double authentification / code temporaire généré par une application"],
              ["Jeton (JWT)", "Fichier signé contenant l'identité, l'organisation et les rôles de l'utilisateur"],
              ["Webhook", "Message envoyé automatiquement par le portail à un outil lors d'un événement"],
              ["PWA", "Progressive Web App : site installable sur mobile comme une application"],
              ["Entitlements", "Droits accordés par l'abonnement : outils et limites"],
              ["IMF", "Institution de microfinance"]], [W * 0.22, W * 0.78])

    doc.multiBuild(S)
    print("OK ->", OUT)


if __name__ == "__main__":
    build()
