"""Formations › Maquettes (UC-33) et saisie d'une maquette (UC-20), repris du wireframe /wireframes/maquette."""
import os
import re
import sqlite3

from conftest import BASE

N = '\u00a0'


def capture(page, nom):
    if os.environ.get('CAPTURES'):
        page.screenshot(path=f"{os.environ['CAPTURES']}/{nom}.png", full_page=True)


def racine(page):
    return re.match(r'https?://[^/]+', page.url)[0]


def ident(table, **ou):
    c = ' AND '.join(f'{k} = ?' for k in ou)
    return sqlite3.connect(BASE).execute(f'SELECT id FROM {table} WHERE {c}', tuple(ou.values())).fetchone()[0]


def maquette(page, etape=None, semestre=3, pas='heures', nom='BUT Informatique 2022'):
    u = f"{racine(page)}/maquettes/{ident('maquette', nom=nom)}"
    page.goto(u + (f"?etape={ident('etape', libelle=etape)}&semestre={semestre}&pas={pas}" if etape else ''))
    page.set_default_timeout(8000)
    page.wait_for_selector('#contenu section')


def enregistre(page):
    page.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")


def saisir(champ, valeur, touche='Tab'):
    champ.fill(valeur)
    champ.press(touche)


def test_liste_creer_modifier_supprimer(ouvrir):
    page = ouvrir('dleroy')
    page.goto(f'{racine(page)}/maquettes')
    page.wait_for_selector('#contenu table')
    capture(page, 'liste')
    # une maquette qui sert ne se supprime pas : on dit pourquoi
    page.click('button[aria-label="Supprimer BUT Informatique 2022"]')
    page.click('[data-a^="confirmer"]')
    page.wait_for_selector('.en-panneau li')
    assert 'promotion S3 A FI (2026-2027)' in page.inner_text('.en-panneau')
    capture(page, 'suppression')
    page.click('.en-panneau [data-a="fermer"]')
    # caractéristique refusée, puis enregistrée
    page.click('button[aria-label="Modifier BUT Informatique 2026"]')
    capture(page, 'caracteristiques')
    nom = page.get_by_label('Nom')
    saisir(nom, 'BUT Informatique 2022')
    page.wait_for_selector('.en-err:not([hidden])')
    assert 'existe déjà' in page.inner_text('.en-err') and nom.input_value() == 'BUT Informatique 2022'
    saisir(nom, 'BUT réforme')
    page.wait_for_selector('th a:has-text("BUT réforme")')
    # copie, puis la maquette s'ouvre
    page.click('button[aria-label="Créer une maquette, BUT Informatique"]')
    page.select_option('#creer [name=copie]', label=f'copie de «{N}BUT Informatique 2022{N}»')
    assert page.locator('#vide').is_hidden()
    page.fill('#creer [name=nom]', 'BUT 2028')
    page.fill('#creer [name=premiereAnnee]', '2028')
    page.click('#creer [type=submit]')
    page.wait_for_selector('#creer .en-err:not([hidden])')
    page.fill('#creer [name=premiereAnnee]', '2028-2029')
    page.click('#creer [type=submit]')
    page.wait_for_selector('#titre:has-text("Maquette BUT 2028")')
    assert page.locator('#contenu tbody tr').count() == 6
    page.click('#fil a')
    page.click('button[aria-label="Supprimer BUT 2028"]')
    page.click('[data-a^="confirmer"]')
    page.wait_for_selector('#message:has-text("supprimée")')


def test_remplir_du_debut(ouvrir):
    page = ouvrir('dleroy')
    page.goto(f'{racine(page)}/maquettes')
    page.click('button[aria-label="Créer une maquette, BUT Informatique"]')
    page.fill('#creer [name=nom]', 'Neuve')
    page.fill('#creer [name=parcours]', 'A, D')
    page.fill('#creer [name=competences]', 'Réaliser\nConduire')
    page.click('#creer [type=submit]')
    page.wait_for_selector('.mq-vide')
    page.click('[data-a="ajout"]')
    page.select_option('#f-etape [name=semestres]', label='BUT 3')
    page.select_option('#f-etape [name=parcours]', 'A')
    page.select_option('#f-etape [name=modalite]', 'initial')
    assert page.locator('#f-etape [name=voie]:checked').count() == 2
    page.fill('#f-etape [name=code]', 'MXN3')
    page.click('#f-etape [type=submit]')
    page.click('button:has-text("BUT 3 parcours A initial")')
    page.wait_for_selector('#titre:has-text("BUT 3 parcours A initial")')
    assert page.get_by_label("Libellé de l'UE 1").input_value() == '5.1 Réaliser'
    saisir(page.get_by_label('Code, 5.1 Réaliser'), 'MXU51')
    saisir(page.get_by_label('Code, 5.2 Conduire'), 'MXU52')
    enregistre(page)
    page.click('.mq-etapes [data-p="modules"]')
    page.click('[data-ajout="module"]')
    page.wait_for_function("document.activeElement.dataset.k?.endsWith(':numero')")
    page.keyboard.type('S5.A.01')
    page.keyboard.press('Tab')
    page.keyboard.type('Développement avancé')
    page.keyboard.press('Tab')
    page.wait_for_function("[...document.querySelectorAll('select')].some((x) => x.dataset.k?.endsWith(':nature') && x.value === 'SAÉ')")
    assert page.get_by_label('Libellé, S5.A.01').input_value() == 'Développement avancé'
    capture(page, 'modules-neuf')
    page.click('.mq-etapes [data-p="coef"]')
    saisir(page.get_by_label('Coefficient, S5.A.01, UE 5.1'), '100')
    page.wait_for_selector(f'tfoot .mq-ok:has-text("100")')
    page.click('[data-a="verifier"]')
    assert 'section CNU de S5.A.01' in page.inner_text('#contenu')
    capture(page, 'verifier')


def test_clavier_valeur_refusee_et_retrouvee(ouvrir):
    page = ouvrir('dleroy')
    maquette(page, 'BUT 2 parcours A initial', pas='coef')
    capture(page, 'coef')
    un, deux = page.get_by_label('Coefficient, R3.01, UE 3.1'), page.get_by_label('Coefficient, R3.04, UE 3.1')
    un.click()
    page.keyboard.type('12,5')
    page.keyboard.press('Enter')
    assert deux.evaluate('(x) => x === document.activeElement')
    page.wait_for_selector('.mq-ko')
    page.keyboard.type('dix')
    page.keyboard.press('ArrowUp')
    assert 'refusé' in page.inner_text('#msg') and un.evaluate('(x) => x === document.activeElement')
    assert deux.input_value() != 'dix'
    page.keyboard.type('99')
    page.keyboard.press('Escape')
    assert un.input_value() == '12,5'
    # le résumé des contrôles mène à la case
    page.click('[data-a="detail"]')
    page.click('#alertes button')
    assert un.evaluate('(x) => x === document.activeElement')
    page.reload()
    page.wait_for_selector('.mq-mat')
    assert un.input_value() == '12,5'


def test_saisie_a_plusieurs(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('ilambert')
    for p in (a, b):
        maquette(p, 'BUT 2 parcours A initial')
    td, tp = 'Heures de TD, R3.04', 'Heures de TP, R3.04'
    # b tape sans avoir validé : la saisie de a arrive sans l'interrompre
    b.get_by_label(tp).click()
    b.keyboard.type('2')
    saisir(a.get_by_label(td), '7')
    a.wait_for_timeout(300)
    enregistre(a)
    b.wait_for_function("[...document.querySelectorAll('input')].some((x) => x.getAttribute('aria-label') === 'Heures de TD, R3.04' && x.value === '7')", timeout=9000)
    b.keyboard.type('1')
    assert b.get_by_label(tp).input_value() == '21'
    # a enregistre la même case avant b
    saisir(a.get_by_label(tp), '30')
    a.wait_for_timeout(300)
    enregistre(a)
    b.get_by_label(tp).press('Tab')
    b.wait_for_selector('.mq-conflit')
    t = b.inner_text('.mq-conflit').replace(N, ' ')
    assert 'Modifié entre-temps par Damien Leroy' in t and '« 30 »' in t
    capture(b, 'conflit')
    b.click('[data-mienne]')
    b.wait_for_selector('.mq-conflit', state='detached')
    a.wait_for_function("[...document.querySelectorAll('input')].some((x) => x.getAttribute('aria-label') === 'Heures de TP, R3.04' && x.value === '21')", timeout=9000)


def test_partage_et_porteur(ouvrir):
    page = ouvrir('dleroy')
    maquette(page, 'BUT 2 parcours D initial')
    capture(page, 'heures')
    lien = page.locator('[data-part]').first
    assert lien.inner_text() == 'CM porté par parcours A initial'
    lien.click()
    page.select_option('#f-mod [name=porte]', label='BUT 2 parcours D initial')
    page.check('#f-mod [name=type][value=TD]')
    capture(page, 'partage')
    page.click('#f-mod [type=submit]')
    page.wait_for_function("document.querySelector('[data-part]').textContent.startsWith('CM et TD portés ici')")
    assert page.get_by_label('Heures de CM, R3.01').input_value() == '9'
    # l'étape A lit maintenant ces heures, et ne peut pas les retirer d'ici
    maquette(page, 'BUT 2 parcours A initial')
    assert page.get_by_label('Heures de CM, R3.01').count() == 0
    page.locator('[data-part]').first.click()
    page.click('[data-partage="separer"]')
    page.wait_for_function("document.querySelector('[data-part]').textContent === 'propre à cette étape'")
    assert page.get_by_label('Heures de CM, R3.01').input_value() == '9'
    page.locator('[data-part]').first.click()
    page.click('[data-partage="garder_separe"]')
    page.wait_for_selector('#f-mod', state='detached')
    page.locator('[data-part]').first.click()
    assert page.locator('[data-partage="garder_separe"]').count() == 0


def test_deux_partages_pour_un_numero(ouvrir):
    page = ouvrir('dleroy')
    maquette(page, 'BUT 2 parcours D alternance')
    assert page.locator('[data-part]').first.inner_text() == 'propre à cette étape'
    page.locator('[data-part]').first.click()
    # proposé avec l'autre parcours de l'alternance ; l'initial a déjà son partage
    assert page.locator('#f-mod [name=avec]:checked').count() == 1
    assert page.get_by_role('checkbox', name='BUT 2 parcours A alternance').is_checked()
    assert '(partagé avec parcours D initial)' in page.inner_text('#f-mod')
    page.check('#f-mod [name=type][value=TD]')
    page.select_option('#f-mod [name=porte]', label='BUT 2 parcours A alternance')
    capture(page, 'deux-partages')
    page.click('#f-mod [type=submit]')
    page.wait_for_function("document.querySelector('[data-part]').textContent === 'CM et TD portés par parcours A alternance'")
    maquette(page, 'BUT 2 parcours D initial')
    assert page.locator('[data-part]').first.inner_text() == 'CM porté par parcours A initial'
    # d'après les numéros : les autres modules de l'alternance, d'un coup
    maquette(page, 'BUT 2 parcours A alternance')
    page.click('[data-a="partager"]')
    assert page.locator('#f-part [name=m]').count() == 4  # R3.04, R3.07, R3.10, SAÉ3.01
    page.click('#f-part [type=submit]')
    page.wait_for_selector('#defaire:has-text("4 modules partagés")')


def test_numero_retrait_annulation(ouvrir):
    page = ouvrir('dleroy')
    maquette(page, 'BUT 2 parcours A initial', pas='modules')
    capture(page, 'modules')
    # le numéro d'un module que d'autres étapes suivent : l'outil demande
    saisir(page.get_by_label('Numéro, Qualité de développement'), 'R3.4')
    page.wait_for_selector('#f-num')
    assert 'BUT 2 parcours A alternance' in page.inner_text('#f-num')
    capture(page, 'numero')
    page.click('[data-portee="partout"]')
    page.wait_for_function("[...document.querySelectorAll('input')].some((x) => x.value === 'R3.4')")
    # un module rattaché ne se retire pas
    page.click('button[aria-label="Retirer R3.01"]')
    page.wait_for_selector('.mq-confirme')
    assert 'Dév web' in page.inner_text('.mq-confirme')
    page.click('[data-a="garder"]')
    # une UE : confirmation, puis annulation
    page.click('.mq-etapes [data-p="ue"]')
    page.click('button[aria-label="Retirer 3.1 Réaliser"]')
    page.click('[data-oui]')
    page.wait_for_selector('#defaire:has-text("retrait fait")')
    assert page.locator('tbody tr').count() == 1
    page.click('[data-a="defaire"]')
    page.wait_for_selector('button[aria-label="Retirer 3.1 Réaliser"]')
    page.click('.mq-etapes [data-p="coef"]')
    assert page.locator('tfoot .mq-ok').count() == 2


def test_lecture_seule(ouvrir):
    page = ouvrir('adurand')
    maquette(page)
    capture(page, 'etapes-lecture')
    assert page.locator('#b-ro').is_visible()
    assert page.locator('[data-mod], [data-a="ajout"]').count() == 0
    maquette(page, 'BUT 2 parcours D initial', pas='modules')
    assert page.locator('#contenu input:not([disabled])').count() == 0 and page.locator('[data-x], [data-ajout]').count() == 0
