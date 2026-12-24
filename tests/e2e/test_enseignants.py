"""Services › Enseignants (UC-17) et choix d'un enseignant dans l'entête d'un module, repris du wireframe /wireframes/enseignants."""
import sqlite3

from conftest import BASE


def aller(page, suite=''):
    page.goto(page.url.split('/modules')[0].split('/enseignants')[0] + '/enseignants' + suite)
    page.wait_for_selector('#boite table, #boite .lm-vide')


def enregistre(page):
    page.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")


def texte(page, selecteur):
    return page.inner_text(selecteur).replace('\u00a0', ' ')


def case(page, libelle):
    return page.get_by_label(libelle, exact=True)


def test_saisie_dans_la_ligne(ouvrir):
    page = ouvrir('dleroy')
    aller(page)
    assert '8 codes Hyperplanning' in texte(page, '#note')
    hp = case(page, 'Code Hyperplanning, Alexandra Durand')
    hp.fill('DURAND A')
    hp.press('Enter')  # même colonne, ligne suivante
    page.wait_for_function("document.getElementById('note').textContent.includes('7 codes')")
    assert page.evaluate("document.activeElement.getAttribute('aria-label')") == 'Code Hyperplanning, Hugo Fournier'
    assert 'en-manque' not in hp.get_attribute('class')
    # refus : la valeur tapée reste, Échap remet la valeur enregistrée
    page.keyboard.type('durand a')
    page.keyboard.press('Tab')
    page.wait_for_selector('.en-sous')
    assert 'déjà pris par Alexandra Durand' in texte(page, '.en-sous')
    h = case(page, 'Code Hyperplanning, Hugo Fournier')
    assert h.input_value() == 'durand a' and h.get_attribute('aria-invalid') == 'true'
    h.press('Escape')
    assert h.input_value() == '' and page.locator('.en-sous').count() == 0
    # une décharge demande son motif ; l'effacer efface le motif, et s'annule
    d = case(page, 'Heures de décharge, Camille Petit')
    d.fill('12,5')
    d.press('Tab')
    motif = case(page, 'Motif de la décharge, Camille Petit')
    motif.wait_for()
    motif.fill('projet')
    motif.press('Enter')
    enregistre(page)
    page.wait_for_function("!document.getElementById('note').textContent.includes('motif')")
    d.fill('0')
    d.press('Tab')
    page.wait_for_selector('.en-sous')
    assert 'Décharge effacée, avec son motif « projet »' in texte(page, '.en-sous')
    page.click('.en-sous [data-a=revenir]')
    page.wait_for_function("[...document.querySelectorAll('.en-motif')].some((x) => x.value === 'projet' && !x.hidden && x.dataset.avant === 'projet')")
    aller(page)
    assert case(page, 'Heures de décharge, Camille Petit').input_value() == '12,5'
    assert case(page, 'Motif de la décharge, Camille Petit').input_value() == 'projet'
    # « À compléter » : la ligne complétée reste affichée
    page.click('#note [data-a=voir-inc]')
    assert page.locator('#boite tbody tr').count() == 7
    # toutes mes formations : lecture seule
    page.select_option('#f-form', 'toutes')
    assert 'choisissez une formation' in texte(page, '#b-ro') and page.locator('#boite input').count() == 0


def test_departement_prevenu(ouvrir):
    a = ouvrir('dleroy')
    aller(a)
    assert 'Département GEA sera prévenu' in texte(a, 'tr:has-text("Fournier")')
    case(a, 'Rattachement, Hugo Fournier').select_option(label='Département Informatique')
    a.wait_for_selector('.en-sous')
    assert 'Département GEA est prévenu' in texte(a, '.en-sous')
    # l'avis attend la personne responsable du département GEA
    cx = sqlite3.connect(BASE)
    cx.execute("UPDATE departement SET responsable_id = (SELECT id FROM personne WHERE login_cas = 'emoreau') WHERE nom = 'Département GEA'")
    cx.commit()
    cx.close()
    b = a.context.browser.new_context(bypass_csp=True, viewport={'width': 1366, 'height': 860}).new_page()
    b.goto(a.url.split('/enseignants')[0] + '/connexion')
    b.select_option('#login', 'emoreau')
    b.click('.connexion-demo button[type=submit]')
    b.wait_for_url('**/modules')
    aller(b)
    assert 'Hugo Fournier, rattachement : Département GEA → Département Informatique' in texte(b, '#avis')
    b.click('#avis [data-lu]')
    b.wait_for_selector('#avis', state='hidden')
    b.context.close()


def test_chercher_puis_creer(ouvrir):
    page = ouvrir('dleroy')
    aller(page)
    page.click('[data-a=ajouter]')
    page.fill('#p-q', 'noel')
    page.click('[data-a=anciennes]')
    page.wait_for_selector('#p-res [data-ajout]')
    page.locator('#p-q').press('Enter')  # un seul résultat : ajouté
    page.wait_for_selector('#message:not([hidden])')
    assert 'Jeanne Noël : dans la liste, à compléter : statut, rattachement, code Hyperplanning' in texte(page, '#message')
    # nom proche : c'est elle, ou une autre
    page.fill('#p-q', 'Jeane Noel')
    page.click('[data-a=creer]')
    page.fill('#f-creer [name=rh]', 'RH-9')
    page.fill('#f-creer [name=mail]', 'j.noel@exemple.fr')
    page.click('#f-creer [type=submit]')
    page.wait_for_selector('.en-doute')
    assert 'nom proche' in texte(page, '.en-doute') and page.locator('#p-btns').is_hidden()
    page.click('[data-a=forcer]')
    page.wait_for_selector('#p-q')
    assert 'fiche créée' in texte(page, '#message')
    assert 'sans compte CAS' in texte(page, '#boite')
    # retirer, puis annuler ; refus avec la liste des modules
    page.click('#panneau [data-a=fermer]')
    page.click('[aria-label="Retirer Jeane Noel de la formation"]')
    page.wait_for_function("document.getElementById('message').textContent.includes('retrait')")
    page.click('#message [data-a=defaire]')
    page.wait_for_selector('[aria-label="Retirer Jeane Noel de la formation"]')
    page.click('[aria-label="Retirer Damien Leroy de la formation"]')
    page.wait_for_selector('.en-ouvert')
    assert 'enseigne dans 1 module de BUT Informatique' in texte(page, '.en-ouvert')
    assert page.locator('.en-ouvert a').inner_text() == 'R3.12 Cybersécurité (option)'
    # fiche
    page.click('[aria-label="Modifier la fiche de Jeanne Noël"]')
    assert page.locator('#f-creer [name=login]').get_attribute('readonly') is not None
    page.fill('#f-creer [name=tel]', '05 00 00 00 00')
    page.click('#f-creer [type=submit]')
    page.wait_for_function("document.getElementById('message').textContent.includes('enregistrée')")


def test_deux_personnes_sur_la_meme_case(ouvrir):
    a, b = ouvrir('dleroy'), ouvrir('ilambert')
    aller(a)
    aller(b, a.evaluate("'?formation=' + document.getElementById('f-form').value"))
    case(a, 'Code Hyperplanning, Camille Petit').fill('PETIT-A')
    case(a, 'Code Hyperplanning, Camille Petit').press('Tab')
    enregistre(a)
    c = case(b, 'Code Hyperplanning, Camille Petit')
    c.fill('PETIT-B')
    c.press('Tab')
    b.wait_for_selector('[data-a=mienne]')
    assert 'par Damien Leroy' in texte(b, '.en-sous') and 'PETIT-A' in texte(b, '.en-sous')
    b.click('[data-a=sienne]')
    assert c.input_value() == 'PETIT-A'
    c.fill('PETIT-C')
    c.press('Tab')
    enregistre(b)


def test_reprendre_l_annee_precedente(ouvrir):
    page = ouvrir('ilambert')
    cx = sqlite3.connect(BASE)
    cx.execute("UPDATE annee SET par_defaut = (code = '2027-2028')")
    cx.commit()
    but = cx.execute("SELECT id FROM formation WHERE nom = 'BUT Informatique'").fetchone()[0]
    cx.close()
    # l'année par défaut change à la connexion suivante
    page.context.clear_cookies()
    page.goto(page.url.split('/modules')[0] + '/connexion')
    page.select_option('#login', 'ilambert')
    page.click('.connexion-demo button[type=submit]')
    page.wait_for_url('**/modules')
    aller(page, f'?formation={but}')
    assert 'Aucun enseignant dans BUT Informatique pour 2027-2028' in texte(page, '#boite')
    page.click('#boite [data-a=reprendre]')
    page.uncheck('#f-reprise li:has-text("Roux") input')
    assert texte(page, '#p-ok') == 'Reprendre 7 enseignants'
    page.click('#p-ok')
    page.wait_for_function("document.getElementById('message').textContent.includes('7 enseignants repris')")
    assert page.locator('#boite tbody tr').count() == 7
    assert case(page, 'Heures de décharge, Damien Leroy').input_value() == '96'
    assert 'Reprendre de 2026-2027… (1)' in texte(page, '#actions')


def test_entete_d_un_module(ouvrir):
    page = ouvrir('dleroy')
    page.evaluate("document.getElementById('entete').open = true")
    page.click('#ong-ens')
    noms = page.locator('#ens-choix option').all_inner_texts()
    assert 'Hugo Fournier' in noms and 'Jeanne Noël' not in noms
    page.click('#ens-tous')
    assert 'Jeanne Noël' in page.locator('#ens-choix option').all_inner_texts()
    page.select_option('#ens-choix', label='Jeanne Noël')
    page.click('#ens-ajout')
    page.wait_for_function("document.getElementById('etat').textContent.includes('Enregistré')")
    page.wait_for_timeout(500)
    aller(page)
    assert 'Noël Jeanne' in texte(page, '#boite')


def test_annee_changee_ailleurs_et_lecture(ouvrir):
    page = ouvrir('ilambert')
    but = sqlite3.connect(BASE).execute("SELECT id FROM formation WHERE nom = 'BUT Informatique'").fetchone()[0]
    aller(page, f'?formation={but}')
    # l'année de travail change dans un autre onglet de la même session
    autre = page.context.new_page()
    autre.goto(page.url.split('/enseignants')[0] + '/annees')
    autre.erreurs = []
    autre.click('[data-k="choisir|2027-2028"]')
    autre.wait_for_selector('.bandeau-annee')
    hp = case(page, 'Code Hyperplanning, Alexandra Durand')
    hp.fill('DURAND A')
    hp.press('Tab')
    page.wait_for_selector('.en-sous')
    assert 'Vous travaillez maintenant sur 2027-2028 : rechargez la page' in texte(page, '.en-sous')
    assert sqlite3.connect(BASE).execute("SELECT COUNT(*) FROM personne WHERE code_hyperplanning IS NOT NULL").fetchone()[0] == 0
    # en lecture : les heures de décharge, sans le motif
    lecteur = ouvrir('adurand')
    aller(lecteur, f'?formation={but}')
    ligne = texte(lecteur, 'tr:has-text("Leroy")')
    assert '96 h' in ligne and 'responsabilité' not in ligne and 'motif' not in texte(lecteur, '#note')


def test_sans_aucun_statut(ouvrir):
    """Après la mise à jour d'une base existante, la liste des statuts est vide : la page le dit, et on les crée dans les référentiels."""
    page = ouvrir('ilambert')
    aller(page)
    assert page.locator('#b-statuts').count() == 0
    with sqlite3.connect(BASE) as b:
        for r in ('UPDATE personne_annee SET statut_id = NULL', 'DELETE FROM statut_annee', 'DELETE FROM statut'):
            b.execute(r)
    aller(page)
    page.click('#b-statuts a')
    page.wait_for_url('**/referentiels?onglet=statuts*')
    page.click('[data-a="ajout"]')
    page.fill('#f-ajout [name=nom]', 'Statut fictif')
    page.keyboard.press('Enter')
    ob = page.get_by_label('Obligation, Statut fictif', exact=True)
    ob.fill('100')
    ob.press('Tab')
    page.wait_for_function("document.getElementById('etat').textContent.startsWith('Enregistré')")
    aller(page.goto(page.url.split('/referentiels')[0] + '/enseignants') and page)
    assert page.locator('#b-statuts').count() == 0
    page.select_option('#f-form', label='BUT Informatique')
    s = page.locator('#boite select[aria-label^="Statut, "]').first
    s.select_option(label='Statut fictif')
    enregistre(page)
