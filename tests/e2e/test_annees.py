"""Administration › Années (UC-30, UC-11) et Calendrier (UC-16), repris du wireframe /wireframes/calendrier."""
import re
import sqlite3

from conftest import BASE, enregistre


def aller(page, chemin, attendre='#contenu table'):
    page.goto(re.match(r'https?://[^/]+', page.url).group(0) + chemin)
    page.wait_for_selector(attendre)


def dit(page, texte):
    page.wait_for_function("(t) => document.getElementById('message').textContent.replaceAll('\\u00a0', ' ').includes(t)", arg=texte)


def texte(page, sel='main'):
    return page.inner_text(sel).replace('\u00a0', ' ')


def test_ouvrir_une_annee_avec_un_trou_puis_annuler(ouvrir):
    page = ouvrir('ilambert')
    aller(page, '/annees')
    page.click('[data-a="nouvelle"]')
    lundi = page.get_by_label('Premier lundi', exact=True)
    assert lundi.input_value() == '2028-08-28'
    lundi.fill('2028-09-12')
    lundi.press('Enter')
    page.click('[data-a="lundi-proche"]')
    assert '2 semaines ne sont dans aucune année' in texte(page, '#f-annee')
    assert page.locator('#f-annee [type=submit]').is_disabled()
    page.click('[data-k="t-prol"]')
    page.click('#f-annee [type=submit]')
    dit(page, '2028-2029 est ouverte, en préparation. 2027-2028 finit le 10 septembre 2028')
    assert page.locator('tbody tr').count() == 4
    page.click('[data-a="defaire"]')
    dit(page, 'Annulé')
    assert page.locator('tbody tr').count() == 3
    assert not re.search(r' [:;?!»]', page.inner_text('main'))


def test_prolonger_premier_lundi_et_semaines_communes(ouvrir):
    page = ouvrir('ilambert')
    aller(page, '/annees')
    page.click('[data-k="prolonger|2026-2027"]')
    page.select_option('#f-prol', '2')
    page.wait_for_function("document.querySelector('.i3-prol').textContent.includes('2 semaines seront communes')")
    page.click('[data-a="prol-ok"]')
    dit(page, '2 semaines ajoutées, jusqu\'au 12 septembre 2027')
    assert '2 semaines communes avec 2027-2028' in texte(page)
    page.click('[data-k="prolonger|2026-2027"]')
    page.click('[data-a="prol-moins"]')
    dit(page, '2026-2027 finit le 5 septembre 2027')
    # refus du serveur : la valeur tapée reste, Échap remet la valeur enregistrée
    d = page.get_by_label('Premier lundi, 2027-2028')
    d.fill('2027-09-13')
    d.press('Enter')
    page.wait_for_selector('#i3-err')
    assert 'dans aucune année' in texte(page, '#i3-err') and d.input_value() == '2027-09-13'
    d.press('Escape')
    assert d.input_value() == '2027-08-30' and page.locator('#i3-err').count() == 0
    d.fill('2027-08-23')
    d.blur()  # Tab passerait seulement du jour au mois
    dit(page, '2027-2028 commence le 23 août 2027')
    # la semaine commune se voit dans le calendrier
    aller(page, '/calendrier')
    assert texte(page).count('aussi dans 2027-2028') == 2


def test_travailler_sur_une_autre_annee_et_defaut(ouvrir):
    page = ouvrir('ilambert')
    page.click('.mp-annee')
    page.wait_for_selector('#contenu table')
    page.click('[data-k="choisir|2025-2026"]')
    page.wait_for_selector('.bandeau-annee')
    assert 'Année close (2025-2026) : lecture seule' in texte(page, '.bandeau-annee')
    dit(page, 'Vous travaillez sur 2025-2026')
    aller(page, '/calendrier')
    assert 'close' in texte(page, '#b-ro')
    assert page.locator('#contenu input:not(:disabled):not([data-k="seul"])').count() == 0
    # le module de 2026-2027 reste modifiable, et dit de quelle année il est
    mid = sqlite3.connect(BASE).execute("SELECT id FROM module WHERE nom_usuel = 'Dév web'").fetchone()[0]
    aller(page, f'/modules/{mid}', 'input.pm-saisie')
    assert '2026-2027' in page.inner_text('#b-annee')
    aller(page, '/annees')
    page.click('[data-k="defaut|2027-2028"]')
    dit(page, '2027-2028 est l\'année par défaut')
    dit(page, 'ni droit ni module en 2027-2028')
    page.click('[data-a="defaire"]')
    dit(page, 'Annulé')
    assert 'par défaut' in texte(page, 'tr:has(th:has-text("2026-2027"))')


def test_enseignant_choisit_sans_gerer(ouvrir):
    page = ouvrir('bmartin')
    page.click('.mp-annee')
    page.wait_for_selector('#contenu table')
    assert 'Lecture seule' in page.inner_text('#b-ro')
    assert page.locator('[data-a="nouvelle"], [data-a^="prolonger"], [data-a^="defaut"], #contenu input').count() == 0
    assert 'ni droit ni module en 2027-2028' in texte(page)


def test_feries(ouvrir):
    page = ouvrir('ilambert')
    aller(page, '/calendrier')
    assert 'Lundi de Pentecôte' in texte(page, '.i3-fer') and page.locator('.i3-fer li').count() == 11
    page.uncheck('[data-k="ferie|2027-05-17"]')
    dit(page, 'compté comme un jour travaillé en 2026-2027')
    page.click('[data-a="ajout"]')
    page.get_by_label('Date', exact=True).fill('2026-11-11')
    page.get_by_label('Libellé').fill('Fête locale')
    page.click('#f-ferie [type=submit]')
    page.wait_for_selector('#f-ferie .en-err')
    page.get_by_label('Date', exact=True).fill('2027-01-05')
    page.click('#f-ferie [type=submit]')
    dit(page, 'Fête locale, 5 janvier 2027 : ajouté')
    page.reload()
    page.wait_for_selector('.i3-fer li')
    assert not page.is_checked('[data-k="ferie|2027-05-17"]')
    page.click('[aria-label="Retirer Fête locale"]')
    dit(page, 'Fête locale : retiré')
    page.click('[data-a="defaire"]')
    dit(page, 'Annulé')
    assert 'Fête locale' in texte(page, '.i3-fer')


def test_volume_et_commentaires_d_une_promotion(ouvrir):
    page = ouvrir('dleroy')
    aller(page, '/calendrier')
    assert page.locator('[data-c]:not(:disabled)').count() == 0  # la composante n'est pas dans ses droits
    page.select_option('#f-lieu', label='\u00a0' * 6 + 'BUT Info S3 parcours A initial')
    v = page.locator('[data-c="vol"]')
    assert v.get_attribute('placeholder') == '33' and v.input_value() == ''
    v.fill('beaucoup')
    v.press('Tab')
    page.wait_for_selector('#i3-err')
    v.fill('35,5')
    v.press('Enter')
    page.wait_for_selector('[data-a="heriter"]')
    page.click('[data-a="heriter"]')
    dit(page, 'volume maximal hérité')
    page.click('[data-a="defaire"]')
    dit(page, 'Annulé')
    assert v.input_value() == '35,5'
    # commentaires : Entrée descend, sans redessiner
    c = page.locator('[data-k="com|2026-09-07"]')
    c.fill('Accueil')
    c.press('Enter')
    enregistre(page)
    assert page.evaluate('document.activeElement.dataset.k') == 'com|2026-09-14'
    page.reload()  # le lieu est dans l'adresse
    page.wait_for_selector('#contenu table')
    assert page.input_value('[data-k="com|2026-09-07"]') == 'Accueil'


def test_deux_personnes_sur_le_meme_commentaire(ouvrir):
    a, b = ouvrir('ilambert'), ouvrir('ilambert')
    for p in (a, b):
        aller(p, '/calendrier')
    k = '[data-k="com|2026-08-31"]'
    a.fill(k, 'Rentrée')
    a.press(k, 'Tab')
    enregistre(a)
    # une autre saisie rafraîchit l'état de B sans redessiner : sa case montre encore l'ancienne valeur
    b.fill('[data-k="com|2026-09-07"]', 'x')
    b.press('[data-k="com|2026-09-07"]', 'Tab')
    enregistre(b)
    b.fill(k, 'Pré-rentrée')
    b.press(k, 'Tab')
    b.wait_for_selector('#i3-err')
    assert 'par Inès Lambert' in texte(b, '#i3-err') and '« Rentrée »' in texte(b, '#i3-err')
    b.click('[data-a="mienne"]')
    b.wait_for_function("!document.getElementById('i3-err')")
    a.reload()
    a.wait_for_selector(k)
    assert a.input_value(k) == 'Pré-rentrée'
