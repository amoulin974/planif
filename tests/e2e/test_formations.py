"""Administration › Formations (UC-13, UC-14), repris du wireframe /wireframes/formations."""
import re


def aller(page, login_url='/formations'):
    page.goto(page.url.split('/modules')[0] + login_url)
    page.wait_for_selector('#arbre .fo-nom')


def enregistre(page):
    page.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")


def test_modifier_puis_retrouver(ouvrir):
    page = ouvrir('dleroy')
    page.click('#mp button:has-text("Administration")')
    page.click('#mp-s-admin a:has-text("Formations")')
    page.wait_for_selector('#arbre .fo-nom')
    # le département est à la racine : pas de droit sur la composante
    assert page.locator('#arbre .fo-nom').first.inner_text() == 'Département Informatique'
    page.click('#arbre [data-n]:has-text("LP Développement web")')
    assert 'sel=for-' in page.url
    hp = page.get_by_label('Code Hyperplanning')
    assert 'en-manque' in hp.get_attribute('class')
    hp.fill('LPWEB')
    hp.press('Tab')
    enregistre(page)
    nom = page.get_by_label('Libellé')
    nom.fill('LP Web')
    nom.press('Enter')
    page.wait_for_function("document.getElementById('d-titre').textContent === 'LP Web'")
    assert 'LP Web' in page.inner_text('#arbre')
    page.reload()
    page.wait_for_selector('#d-titre')
    assert page.get_by_label('Libellé').input_value() == 'LP Web'
    assert page.get_by_label('Code Hyperplanning').input_value() == 'LPWEB'
    # refus : la valeur tapée reste, Échap remet la valeur enregistrée
    code = page.get_by_label('Code diplôme (Apogée)')
    code.fill('MXBINF')
    code.press('Tab')
    page.wait_for_selector('#d-err:not([hidden])')
    assert 'déjà celui de BUT Informatique' in page.inner_text('#d-err').replace('\u00a0', ' ')
    assert code.input_value() == 'MXBINF' and code.get_attribute('aria-invalid') == 'true'
    code.press('Escape')
    assert code.input_value() == 'MXLWEB' and page.locator('#d-err').is_hidden()
    # précédent du navigateur
    page.click('#arbre [data-n]:has-text("Département Informatique")')
    page.go_back()
    page.wait_for_function("document.getElementById('d-titre').textContent === 'LP Web'")


def test_deux_personnes_sur_le_meme_champ(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('ilambert')
    for p in (a, b):
        aller(p)
        p.fill('#cherche', 'BUT Info')
        p.click('#arbre [data-n]:has-text("BUT Informatique")')
    a.get_by_label('Code Hyperplanning').fill('BUT-A')
    a.get_by_label('Code Hyperplanning').press('Tab')
    enregistre(a)
    champ = b.get_by_label('Code Hyperplanning')
    champ.fill('BUT-B')
    champ.press('Tab')
    b.wait_for_selector('#d-err:not([hidden])')
    t = b.inner_text('#d-err').replace('\u00a0', ' ')
    assert 'Modifié entre-temps par Damien Leroy' in t and '« BUT-A »' in t
    b.click('[data-a="mienne"]')
    enregistre(b)
    assert b.locator('#d-err').is_hidden() and champ.input_value() == 'BUT-B'


def test_creer_et_quitter_une_saisie(ouvrir):
    page = ouvrir('dleroy')
    aller(page)
    page.click('[data-a="formation"]')
    page.get_by_label('Libellé').fill('DU Cybersécurité')
    # quitter une saisie commencée demande confirmation
    page.click('#arbre [data-n]:has-text("BUT Informatique")')
    assert page.locator('#quitter').is_visible()
    page.click('[data-a="rester"]')
    page.click('.en-panneau [type=submit]')
    page.wait_for_selector('.en-panneau .fo-erreur:not([hidden])')
    assert page.get_by_label('Code diplôme (Apogée)').get_attribute('aria-invalid') == 'true'
    page.get_by_label('Code diplôme (Apogée)').fill('MXDCYB')
    page.select_option('.en-panneau [name=type]', 'DU')
    page.click('.en-panneau [type=submit]')
    page.wait_for_function("document.getElementById('d-titre').textContent === 'DU Cybersécurité'")
    assert 'créée' in page.inner_text('#message')
    assert 'Aucune promotion en 2026-2027' in page.inner_text('#contenu')


def test_organisation_par_l_administratrice(ouvrir):
    page = ouvrir('ilambert')
    aller(page)
    page.click('#arbre [data-n]:has-text("IUT de Bayonne")')
    page.click('#contenu a:has-text("Département GIM")')
    page.click('[data-a="menu"]')
    page.click('[data-a="archiver"]')
    page.wait_for_selector('[data-a="desarchiver"]')
    page.click('[data-a="defaire"]')
    page.wait_for_function("document.getElementById('message').textContent.includes('Annulé')")
    # changer le rattachement, puis annuler
    page.click('#arbre [data-n]:has-text("Département Informatique")')
    page.click('#contenu a:has-text("LP Développement web")')
    page.select_option('[data-champ="lieu"]', label='Département GIM')
    page.wait_for_function("document.getElementById('message').textContent.includes('rattachée à Département GIM')")
    page.click('[data-a="defaire"]')
    page.wait_for_function("document.getElementById('message').textContent.includes('Annulé')")
    assert page.locator('[data-champ="lieu"] option:checked').inner_text() == 'Département Informatique'


def test_lecture_seule_et_typographie(ouvrir):
    page = ouvrir('bmartin')
    aller(page)
    assert 'Lecture seule' in page.inner_text('#b-ro')
    page.click('#contenu a:has-text("BUT Informatique")')
    assert page.locator('#contenu [data-champ]:not(:disabled)').count() == 0
    assert page.locator('[data-a="formation"]').count() == 0
    assert not re.search(r' [:;?!»]', page.inner_text('main'))
