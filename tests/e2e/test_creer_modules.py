"""Créer des modules (UC-21), repris du wireframe /wireframes/creer-modules, et supprimer un module (3.3.1)."""
import re


def aller(page, semestre=1, formation=''):
    page.goto(page.url.split('/modules')[0] + f'/modules/creer?formation={formation}&semestre={semestre}')
    page.wait_for_selector('#f-form')


def texte(page, sel):
    return page.inner_text(sel).replace('\u00a0', ' ')


def message(page, contient):
    page.wait_for_function("(t) => document.getElementById('message').textContent.replaceAll('\\u00a0', ' ').includes(t)", arg=contient)


def test_creer_les_modules_d_un_semestre(ouvrir):
    page = ouvrir('dleroy')
    page.click('.pm-fil-app a')
    page.click('.lm-creer')
    page.wait_for_selector('#f-form')
    assert page.input_value('#f-sem') == '1'
    assert page.inner_text('[data-a=creer]') == 'Créer 2 modules'
    assert 'hors présence des élèves' in texte(page, '.i3-lot')
    # au clavier : décocher, la case garde le focus
    page.focus('[data-a^="pris|"]')
    page.keyboard.press('Space')
    assert page.inner_text('[data-a=creer]') == 'Créer 1 module'
    assert page.evaluate("document.activeElement.dataset.a").startswith('pris|')
    assert page.evaluate("document.querySelector('[data-a=tous]').indeterminate")
    # la préparation reste quand on change de semestre
    page.select_option('#f-sem', '2')
    page.wait_for_selector('.lm-vide')
    assert "pas encore de promotion" in texte(page, '.lm-vide')
    assert re.search(r'/formations\?sel=for-\d+$', page.get_attribute('.lm-vide a', 'href'))
    assert 'semestre=2' in page.url
    page.select_option('#f-sem', '1')
    page.wait_for_selector('[data-a=creer]')
    assert page.inner_text('[data-a=creer]') == 'Créer 1 module'
    page.keyboard.press('Tab')
    page.click('[data-a=tous]')
    page.select_option('#f-pole', label='Développement')
    page.click('[data-a=creer]')
    message(page, '2 modules créés pour BUT Informatique, semestre 1')
    assert 'pôle' not in texte(page, '#message')
    assert 'Tous les éléments de la maquette ont leur module' in texte(page, '#contenu')
    # Annuler, puis refaire : les choix sont revenus
    page.click('[data-a=annuler]')
    message(page, '2 modules retirés')
    assert page.inner_text('[data-a=creer]') == 'Créer 2 modules'
    page.click('[data-a=creer]')
    message(page, '2 modules créés')
    # l'écran de l'encadrement, sans type de séance, reste utilisable
    page.click('#d-ex a:has-text("Encadrement")')
    page.wait_for_selector('#grille tbody tr')
    assert page.inner_text('#titre') == 'Encadrement pédagogique (projet)'
    assert 'Sans heures étudiant' in page.inner_text('#totaux')
    assert page.locator('#grille thead th.pm-calc').count() == 0
    page.click('#b-types [data-vers]')
    page.select_option('#type-choix', 'TD')
    page.click('#type-ajout')
    page.wait_for_function("document.getElementById('b-types').hidden")
    page.wait_for_function("document.getElementById('etat').textContent.trim() === 'Enregistré'")


def test_un_seul_pole_rien_coche(ouvrir):
    page = ouvrir('fgarnier', 'SQL')
    aller(page, 3)
    assert 'dans votre pôle, « Données »' in texte(page, '#contenu .pm-bandeau')
    assert page.is_disabled('[data-a=creer]') and page.inner_text('[data-a=creer]') == 'Aucun élément coché'
    assert page.locator('#f-pole').count() == 0
    ligne = page.locator('.i3-lot tbody tr', has_text='R3.04')
    ligne.locator('input[type=checkbox]').check()
    page.locator('.i3-lot tbody tr', has_text='R3.04').locator('[data-c=sep]').select_option('1')
    page.wait_for_function("document.querySelector('[data-a=creer]').textContent === 'Créer 2 modules'")
    page.click('[data-a=creer]')
    message(page, '2 modules créés')
    assert page.locator('#d-ex .pm-badge', has_text='jumeau').count() == 1


def test_hors_maquette_et_jumeau(ouvrir):
    page = ouvrir('dleroy')
    aller(page, 3)
    page.click('[data-a=hors]')
    page.keyboard.type('Dév web')
    page.keyboard.press('Enter')
    page.wait_for_selector('#f-hors .en-err')
    assert 'au moins une promotion' in texte(page, '#f-hors .en-err')
    page.check('#f-hors [name=p] >> nth=0')
    page.press('#f-hors [name=nom]', 'Enter')
    assert 'porte déjà ce nom' in texte(page, '#f-hors .en-err')
    page.fill('#f-hors [name=nom]', 'Événements divers')
    page.press('#f-hors [name=nom]', 'Enter')
    message(page, 'Événements divers : module créé, hors maquette')
    if not page.locator('#d-ex[open]').count():
        page.click('#d-ex summary')
    assert page.locator('#d-ex tr', has_text='Événements divers').locator('.pm-badge').inner_text() == 'hors maquette'
    page.locator('#d-ex tr', has_text='SQL').get_by_role('button').click()
    assert page.locator('#j-promo option').all_inner_texts() == ['S3 D FI']
    page.click('[data-a^="jumeau-ok"]')
    message(page, 'Jumeau de R3.07 SQL créé pour S3 D FI')
    assert page.locator('#d-ex tr', has_text='SQL').count() == 2


def test_lecture_seule(ouvrir):
    page = ouvrir('adurand')
    page.click('.pm-fil-app a')
    assert page.locator('.lm-creer').count() == 0
    aller(page, 1)
    assert 'Lecture seule' in texte(page, '#b-ro')
    assert page.is_disabled('[data-a=creer]') and page.is_disabled('[data-a=tous]')
    assert page.locator('[data-a=hors]').count() == 0


def test_supprimer_un_module(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('bmartin')
    assert b.locator('#suppr-btn').count() == 0
    a.click('#entete summary')
    a.click('#ong-noms')
    a.click('#suppr-btn')
    a.wait_for_selector('#suppr-perte li')
    perte = texte(a, '#suppr-perte')
    assert '93 séances planifiées sur 12 semaines' in perte and '3 enseignants : A. Durand, B. Martin, C. Petit' in perte
    a.keyboard.press('Escape')
    assert a.evaluate("document.activeElement.id") == 'suppr-btn'
    a.click('#suppr-btn')
    a.wait_for_selector('#suppr-oui:not([disabled])')
    a.click('#suppr-oui')
    a.wait_for_url('**/modules')
    assert 'Dév web : module supprimé' in texte(a, '.message.info')
    a.click('#f-tous')
    assert 'Dév web' not in a.locator('#corps a').all_inner_texts()
    # la personne qui était dessus l'apprend, sans rien perdre d'autre
    b.wait_for_function("document.getElementById('b-lecture').textContent.includes('module supprimé')", timeout=8000)
