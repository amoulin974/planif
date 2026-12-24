"""Promotions (UC-15) : maquette de chaque semestre, tableau, création depuis la maquette, page d'une promotion."""
import re


def aller(page, chemin):
    page.goto(page.url.split('/modules')[0] + chemin)


def texte(page, s):
    return page.inner_text(s).replace('\u00a0', ' ')


def attendre(page, s, t):
    page.wait_for_function("([s, t]) => (document.querySelector(s)?.textContent || '').replace(/\\u00a0/g, ' ').includes(t)", arg=[s, t])


def but(page, semestre=None):
    aller(page, '/formations')
    page.click('#arbre [data-n]:has-text("BUT Informatique")')
    if semestre:
        page.click('#arbre [data-plie^="for-"][aria-label*="BUT Informatique"]') if not page.locator(f'#arbre [data-n^="sem-"][data-n$="-{semestre}"]').count() else None
        page.click(f'#arbre [data-n^="sem-"][data-n$="-{semestre}"]')


def test_creer_depuis_la_maquette(ouvrir):
    page = ouvrir('dleroy')
    but(page, 4)
    assert 'aucune promotion' in texte(page, '#contenu')
    page.click('[data-creer="4"]')
    page.wait_for_selector('#f-depuis')
    assert page.locator('#f-depuis [data-b^="nom|"]').count() == 4
    assert texte(page, '[data-pa="lot"]') == 'Créer 4 promotions'
    page.uncheck('[data-b="pris|3"]')
    # Entrée passe à la ligne suivante et ne crée jamais le lot
    page.fill('[data-b="hp|0"]', 'S4A')
    page.press('[data-b="hp|0"]', 'Enter')
    assert page.evaluate("document.activeElement.dataset.b") == 'hp|1'
    # quitter une saisie commencée demande confirmation
    page.click('#arbre [data-n]:has-text("LP Développement web")')
    assert page.locator('#quitter').is_visible()
    page.click('[data-a="rester"]')
    page.fill('[data-b="effectif|1"]', 'dix')
    page.click('[data-pa="lot"]')
    page.wait_for_selector('.fo-err')
    assert 'nombre entier' in texte(page, '.fo-err')
    page.fill('[data-b="effectif|1"]', '25')
    page.click('[data-pa="lot"]')
    attendre(page, '#message', '3 promotions créées')
    assert page.locator('#contenu tr[data-promo]').count() == 3
    assert 'groupes sans id.' in texte(page, '#contenu')
    page.click('[data-a="defaire"]')
    attendre(page, '#message', 'Annulé')
    assert page.locator('#contenu tr[data-promo]').count() == 0


def test_tableau_champs_et_etat(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('ilambert')
    for p in (a, b):
        aller(p, '/promotions')
        p.wait_for_selector('tr[data-promo]')
    assert a.locator('tr[data-promo]').count() == 7
    a.fill('[data-f="texte"]', 's5 parcours a')
    ligne = 'tr[data-promo]:has-text("BUT Info S5")'
    assert a.locator('tr[data-promo]').count() == 1
    a.fill(f'{ligne} .fo-hp', 'HP-A')
    a.press(f'{ligne} .fo-hp', 'Tab')
    attendre(a, '#etat', 'Enregistré')
    # l'autre personne avait encore l'ancienne valeur : elle choisit
    b.fill(f'{ligne} .fo-hp', 'HP-B')
    b.press(f'{ligne} .fo-hp', 'Tab')
    b.wait_for_selector('.fo-err')
    assert 'par Damien Leroy' in texte(b, '.fo-err') and '« HP-A »' in texte(b, '.fo-err')
    b.click('[data-pa="sienne"]')
    assert b.input_value(f'{ligne} .fo-hp') == 'HP-A' and b.locator('.fo-err').count() == 0
    # fermer en lot, puis annuler ; la promotion verrouillée n'est pas proposée
    a.fill('[data-f="texte"]', 's3')
    assert a.locator('tr[data-promo]').count() == 4 and a.locator('[data-choix]').count() == 3
    a.click('tbody [data-lot]')
    a.click('[data-etat="fermée"]')
    attendre(a, '#message', '3 promotions fermées à la modification')
    assert a.locator('.pm-pastille:has-text("fermée")').count() == 3
    a.click('#defaire')
    attendre(a, '#message', 'Annulé')
    assert a.locator('.pm-pastille:has-text("fermée")').count() == 0
    a.check('[data-f="inc"]')
    assert 'Aucune promotion ne correspond' in a.inner_text('#g-liste')
    a.click('#effacer')
    assert a.locator('tr[data-promo]').count() == 7


def test_maquette_d_un_semestre(ouvrir):
    page = ouvrir('dleroy')
    but(page, 1)
    page.select_option('[data-sm="1"]', index=1)
    page.wait_for_selector('.fo-doute')
    t = texte(page, '.fo-doute')
    assert '1 promotion passera de 2022 à 2026' in t and 'Sans correspondance' in t and 'Initiation au dév.' in t
    page.click('[data-pa="chg-non"]')
    assert page.locator('[data-sm="1"] option:checked').inner_text() == 'BUT Informatique 2022'
    page.select_option('[data-sm="1"]', index=1)
    page.click('[data-pa="chg-oui"]')
    attendre(page, '#message', 'maquette 2026, pour ses promotions aussi')
    page.click('[data-a="defaire"]')
    attendre(page, '#message', 'Annulé')
    assert page.locator('[data-sm="1"] option:checked').inner_text() == 'BUT Informatique 2022'
    # menu d'une promotion : pourquoi elle ne se supprime pas
    page.click('[data-menu]')
    assert page.locator('[data-x]').is_disabled()
    assert 'Impossible : 2 modules rattachés' in texte(page, '.en-sous')


def test_page_d_une_promotion(ouvrir):
    page = ouvrir('dleroy')
    aller(page, '/promotions')
    page.click('a:has-text("BUT Info S3 parcours A initial")')
    page.wait_for_selector('.pp-dec')
    assert 'prête pour l\'export' in texte(page, '#compteurs')
    tp = '.pp-dec:has([value="TP dangereux"])'
    # changer le nombre de groupes d'un découpage utilisé : l'effet d'abord, le focus sur « Annuler »
    page.click(f'{tp} [data-a="plus"]')
    page.wait_for_selector('.pp-confirm')
    assert 'Dév web' in texte(page, '.pp-confirm') and '48 séances' in texte(page, '.pp-confirm')
    assert page.evaluate("document.activeElement.textContent") == 'Annuler'
    page.keyboard.press('Escape')
    assert page.locator('.pp-confirm').count() == 0
    page.click(f'{tp} [data-a="plus"]')
    page.click('[data-a="confirmer"]')
    attendre(page, '#compteurs', '1 sans identifiant')
    # l'identifiant s'ajoute sur Entrée ; un doublon est refusé
    page.click('#alertes a')
    page.keyboard.type('S3A-TP1a')
    page.keyboard.press('Enter')
    page.wait_for_selector('[data-err]')
    assert 'déjà donné à TP1a' in texte(page, '[data-err]')
    page.keyboard.press('Control+A')
    page.keyboard.type('S3A-TP3')
    page.keyboard.press('Enter')
    attendre(page, '#compteurs', 'prête')
    # effectif d'un groupe : la somme suit
    page.locator(f'{tp} .pp-eff').first.fill('40')
    page.locator(f'{tp} .pp-eff').first.press('Enter')
    attendre(page, tp, 'plus que la promotion')
    # retirer une semaine qui contient des séances
    page.click('#o-calendrier')
    s = '[data-cours="2026-09-21"]'
    page.click(s)
    page.wait_for_selector('.pp-confirm')
    assert 'Dév web' in texte(page, '.pp-confirm') and page.locator(s).is_checked()
    page.click('[data-a="confirmer"]')
    page.wait_for_function("(s) => !document.querySelector(s).checked", arg=s)
    page.click('#defaire')
    page.wait_for_function("(s) => document.querySelector(s).checked", arg=s)
    page.fill('[data-k="plafond|2026-09-07"]', '30')
    page.press('[data-k="plafond|2026-09-07"]', 'Enter')
    attendre(page, '#etat', 'Enregistré')
    # identité : volume propre, puis hérité
    page.click('#o-identite')
    page.fill('#i-volume', '28,5')
    page.press('#i-volume', 'Tab')
    attendre(page, '#resume', '28,5 h par semaine')
    page.reload()
    assert page.input_value('#i-volume') == '28,5'
    page.fill('#i-volume', '')
    page.press('#i-volume', 'Tab')
    attendre(page, '#resume', '33 h par semaine au plus (hérité')
    page.select_option('#etat-choix', 'fermée')
    attendre(page, '#etat-promo', 'fermée')
    assert not re.search(r' [:;?!»]', page.inner_text('main'))


def test_verrouillee_et_lecture_seule(ouvrir):
    page = ouvrir('dleroy')
    aller(page, '/promotions')
    page.click('a:has-text("BUT Info S3 parcours D alternance")')
    page.wait_for_selector('.pp-dec')
    assert 'verrouillée' in texte(page, '#b-ro')
    assert page.locator('.pp-panneau input:not(:disabled):visible').count() == 0
    lecteur = ouvrir('bmartin')
    aller(lecteur, '/promotions')
    assert 'Lecture seule' in lecteur.inner_text('#b-ro')
    assert lecteur.locator('#g-liste input, #g-liste [data-menu]').count() == 0
    assert not re.search(r' [:;?!»]', lecteur.inner_text('main'))


def test_completer_une_promotion_sans_etape(ouvrir):
    import sqlite3
    from conftest import BASE
    page = ouvrir('dleroy')
    with sqlite3.connect(BASE) as cx:
        cx.execute("UPDATE promotion SET etape_id = NULL WHERE nom_court IN ('S3 A FI', 'S5 A FI')")
        cx.execute("UPDATE promotion SET semestre = NULL, modalite = NULL WHERE nom_court = 'S5 A FI'")
    # en lot : complétée, pas recréée
    but(page, 3)
    page.click('[data-pa="depuis"]')
    page.wait_for_selector('#f-depuis')
    assert 'elle sera complétée' in texte(page, '#f-depuis') and texte(page, '[data-pa="lot"]') == 'Compléter 1 promotion'
    page.click('[data-pa="lot"]')
    attendre(page, '#message', 'complétée')
    # dans le menu « … »
    page.click('#arbre [data-n^="for-"]:has-text("BUT Informatique")')
    ligne = 'tr[data-promo]:has-text("BUT Info S5 parcours A initial")'
    assert 'étape' in texte(page, ligne)
    page.click(f'{ligne} [data-menu]')
    assert 'BUT 3 parcours A initial' in page.locator('[data-etape] option:checked').inner_text()
    page.click('[data-pa="completer"]')
    attendre(page, '#message', 'complétée')
    page.click('[data-a="defaire"]')
    attendre(page, '#message', 'Annulé')
    # sur sa page
    page.click(f'{ligne} a')
    page.wait_for_selector('.pp-dec')
    page.click('#o-identite')
    page.click('#completer')
    attendre(page, '#toast', 'complétée')
    assert 'étape BUT 3 parcours A initial' in texte(page, '#p-identite') and page.locator('#completer').count() == 0
    page.click('#defaire')
    page.wait_for_selector('#completer')
    assert not re.search(r' [:;?!»]', page.inner_text('main'))


def test_annee_changee_dans_un_autre_onglet(ouvrir):
    page = ouvrir('dleroy')
    but(page)
    page.evaluate("() => { window.fetch = ((f) => (u, o) => f(u, {...o, body: o.body.replace('2026-2027', '2025-2026')}))(window.fetch.bind(window)); }")
    page.fill('tr[data-promo] .fo-eff >> nth=0', '99')
    page.press('tr[data-promo] .fo-eff >> nth=0', 'Tab')
    page.wait_for_selector('.fo-err')
    assert 'Vous travaillez maintenant sur 2026-2027' in texte(page, '.fo-err')


def test_etape_a_choisir_apres_la_mise_a_jour(ouvrir):
    """Base mise à jour : une seule étape « à préciser », dont le public n'est pas celui de la promotion. L'écran dit ce qui manque et ne se tait jamais."""
    import sqlite3
    from conftest import BASE
    page = ouvrir('dleroy')
    with sqlite3.connect(BASE) as cx:
        cx.execute("UPDATE promotion SET etape_id = NULL WHERE nom_court = 'S1 FI'")
        mid, = cx.execute("SELECT maquette_id FROM choix_maquette WHERE semestre = 1").fetchone()
        for i, sem in cx.execute('SELECT id, semestres FROM etape WHERE maquette_id = ?', (mid,)).fetchall():
            if '1' in sem:
                cx.execute("UPDATE etape SET modalite = 'commune', parcours = NULL WHERE id = ?", (i,))
    but(page, 1)
    page.click('#arbre [data-n^="for-"]:has-text("BUT Informatique")')
    ligne = 'tr[data-promo]:has-text("BUT Info S1 initial")'
    assert 'étape à choisir' in texte(page, ligne) and 'aucune' not in texte(page, ligne)
    page.click(f'{ligne} button:has-text("étape à choisir")')
    assert page.input_value('[data-etape]') != ''  # la seule possible est choisie d'office
    page.select_option('[data-etape]', '')
    page.click('[data-pa="completer"]')
    page.wait_for_selector('.en-sous .en-err')
    assert 'Choisissez une étape' in texte(page, '.en-sous .en-err')
    # un refus du serveur s'affiche à côté du bouton
    with sqlite3.connect(BASE) as cx:
        cx.execute("UPDATE promotion SET etat = 'verrouillée' WHERE nom_court = 'S1 FI'")
    page.click('[data-pa="completer"]')
    page.wait_for_function("document.querySelector('.en-sous .en-err')?.textContent.includes('verrouillée')")
    with sqlite3.connect(BASE) as cx:
        cx.execute("UPDATE promotion SET etat = 'fermée' WHERE nom_court = 'S1 FI'")
    page.click('[data-pa="completer"]')
    attendre(page, '#message', 'complétée')
    assert 'étape à choisir' not in texte(page, ligne)
