"""Administration › Référentiels (UC-18), repris du wireframe /wireframes/referentiels."""
import sqlite3

from conftest import BASE


def aller(page, onglet):
    page.goto(page.url.split('/modules')[0].split('/referentiels')[0] + '/referentiels?onglet=' + onglet)
    page.wait_for_selector('#p-ref')


def texte(page, selecteur):
    return page.inner_text(selecteur).replace('\u00a0', ' ')


def dit(page, t):
    page.wait_for_function("(t) => document.getElementById('message').textContent.replaceAll('\\u00a0', ' ').includes(t)", arg=t)


def test_statuts(ouvrir):
    page = ouvrir('ilambert')
    aller(page, 'statuts')
    ob = page.get_by_label('Obligation, Enseignant-chercheur')
    ob.fill('200')
    ob.press('Enter')
    dit(page, 'Enseignant-chercheur : 192 h → 200 h, en 2026-2027')
    page.click('#message [data-a=defaire]')
    page.wait_for_function("document.querySelector('[aria-label=\"Obligation, Enseignant-chercheur\"]').value === '192'")
    # refus : la valeur tapée reste visible, Échap remet la précédente
    ob.fill('500')
    ob.press('Tab')
    page.wait_for_selector('.i3-err')
    assert 'ne peut pas dépasser le plafond (384 h)' in texte(page, '.i3-err') and ob.input_value() == '500'
    ob.press('Escape')
    assert ob.input_value() == '192'
    # ajouter, puis supprimer : jamais utilisé
    page.click('[data-a=ajout]')
    page.fill('#f-ajout [name=nom]', 'vacataire')
    page.keyboard.press('Enter')
    page.wait_for_selector('#f-ajout .en-err')
    page.fill('#f-ajout [name=nom]', 'ATER')
    page.keyboard.press('Enter')
    dit(page, 'ATER : ajouté')
    page.click('[aria-label="Supprimer… ATER"]')
    page.click('[aria-label="Supprimer ATER"]')
    dit(page, 'ATER : supprimé')
    # utilisé : se désactive, et se réactive
    page.click('[aria-label="Désactiver Vacataire"]')
    dit(page, "n'est plus proposé. Les personnes qui ont ce statut (1) le gardent")
    page.click('#message [data-a=defaire]')
    dit(page, 'de nouveau proposé')
    page.uncheck('[aria-label="Permanent, Contractuel"]')
    dit(page, 'Contractuel : non permanent')


def test_types_salles_poles(ouvrir):
    page = ouvrir('ilambert')
    aller(page, 'types')
    assert "on n'en ajoute pas" in texte(page, '#p-ref')
    d = page.get_by_label('Ajouter une durée en heures, Travaux pratiques')
    d.fill('4')
    d.press('Enter')
    page.wait_for_selector('[aria-label="Retirer 4 h, Travaux pratiques"]')
    page.click('[aria-label="Retirer 1,5 h, Cours"]')
    page.wait_for_selector('.i3-err')
    assert 'au moins une durée' in texte(page, '.i3-err')
    page.locator('#o-types').focus()
    page.keyboard.press('ArrowRight')
    n = page.get_by_label('Nombre de salles, Département Informatique, sinon 8 comme la composante, TD')
    n.fill('4')
    n.press('Tab')
    page.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")
    aller(page, 'salles')
    assert n.input_value() == '4'
    # l'entête d'un module propose les nouvelles durées
    mid = sqlite3.connect(BASE).execute("SELECT id FROM module WHERE nom_usuel = 'Dév web'").fetchone()[0]
    page.goto(page.url.split('/referentiels')[0] + f'/modules/{mid}')
    page.wait_for_selector('input.pm-saisie')
    assert page.locator('#duree-choix option').all_text_contents() == ['3 h', '1,5 h', '4 h']


def test_poles_a_deux_et_lecture_seule(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('ilambert')
    aller(a, 'poles')
    aller(b, 'poles')
    a.get_by_label('Couleur, Données').select_option('3')
    a.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")
    b.get_by_label('Couleur, Données').select_option('5')
    b.wait_for_selector('[data-a=mienne]')
    assert 'par Damien Leroy' in texte(b, '.i3-err') and 'couleur 3' in texte(b, '.i3-err')
    b.click('[data-a=mienne]')
    b.wait_for_function("document.querySelector('[aria-label=\"Couleur, Données\"]').dataset.avant === '5'")
    aller(a, 'statuts')
    assert 'réservé aux administrateurs' in texte(a, '#b-ro') and a.get_by_label('Obligation, Vacataire').is_disabled()


def test_annee_changee_ailleurs(ouvrir):
    page = ouvrir('ilambert')
    aller(page, 'statuts')
    # l'année de travail change dans un autre onglet de la même session
    autre = page.context.new_page()
    autre.goto(page.url.split('/referentiels')[0] + '/annees')
    autre.erreurs = []
    autre.click('[data-k="choisir|2027-2028"]')
    autre.wait_for_selector('.bandeau-annee')
    ob = page.get_by_label('Obligation, Enseignant-chercheur')
    ob.fill('200')
    ob.press('Tab')
    page.wait_for_selector('.i3-err')
    assert 'Vous travaillez maintenant sur 2027-2028' in texte(page, '.i3-err')
