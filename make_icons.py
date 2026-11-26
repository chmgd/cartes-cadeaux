#!/usr/bin/env python3
"""Génère les icônes PWA Cartes Cadeaux : un code-barres stylisé."""
from PIL import Image, ImageDraw

FOND = (30, 30, 46, 255)        # #1e1e2e
CARTE = (39, 39, 58, 255)       # #27273a (fond de carte)
ACCENT = (91, 91, 214, 255)     # #5b5bd6 (boutons)
BARRE = (232, 232, 239, 255)    # #e8e8ef (texte clair)

# Largeurs de barres (pattern pseudo-aléatoire fixe, style code-barres)
PATTERN = [4, 2, 1, 3, 2, 4, 1, 2, 3, 1, 4, 2, 1, 3, 2, 1, 4, 3, 2, 1,
           2, 4, 1, 3, 1, 2, 4, 2, 1, 3, 2, 1, 4, 2, 3, 1, 2, 4, 1, 3]


def arrondi(draw, box, r, fill):
    draw.rounded_rectangle(box, radius=r, fill=fill)


def faire_icone(taille, chemin):
    img = Image.new("RGBA", (taille, taille), FOND)
    d = ImageDraw.Draw(img)

    # Carte centrale arrondie occupant ~85 %
    marge = int(taille * 0.08)
    c = int(taille * 0.12)
    arrondi(d, [marge, marge, taille - marge, taille - marge], c, CARTE)

    # Code-barres : zone de barres
    zone_w = int(taille * 0.64)
    zone_h = int(taille * 0.46)
    x0 = (taille - zone_w) // 2
    y0 = (taille - zone_h) // 2 - int(taille * 0.02)

    # Barres de garde (début et fin) : barres plus longues
    total_w = sum(PATTERN)
    echelle = zone_w / total_w
    x = x0

    # Garde de départ : barre longue noire puis blanche fine
    d.rectangle([x, y0 - int(taille * 0.02), x + int(echelle * 2), y0 + zone_h + int(taille * 0.02)], fill=BARRE)
    x += int(echelle * 2)
    d.rectangle([x, y0, x + int(echelle * 1), y0 + zone_h], fill=CARTE)
    x += int(echelle * 1)

    for i, w in enumerate(PATTERN):
        w_px = int(echelle * w)
        if i % 3 == 2:
            couleur = ACCENT
        elif i % 2 == 0:
            couleur = BARRE
        else:
            couleur = CARTE
        d.rectangle([x, y0, x + w_px, y0 + zone_h], fill=couleur)
        x += w_px

    # Garde de fin
    d.rectangle([x, y0, x + int(echelle * 1), y0 + zone_h], fill=CARTE)
    x += int(echelle * 1)
    d.rectangle([x, y0 - int(taille * 0.02), x + int(echelle * 2), y0 + zone_h + int(taille * 0.02)], fill=BARRE)

    # Étiquette sous le code-barres (pseudo chiffres)
    txt_h = int(taille * 0.06)
    ty = y0 + zone_h + int(taille * 0.03)
    label_w = int(taille * 0.5)
    lx = (taille - label_w) // 2
    d.rectangle([lx, ty, lx + label_w, ty + txt_h], fill=CARTE)
    d.rectangle([lx, ty + txt_h, lx + label_w, ty + txt_h + int(taille * 0.012)], fill=BARRE)

    img.save(chemin, "PNG")
    print("OK", chemin, img.size)


faire_icone(512, "icon-512.png")
faire_icone(192, "icon-192.png")