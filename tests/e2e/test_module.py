"""Parcours essentiels de l'écran d'un module (UC-4), repris de l'inventaire du wireframe (data/wireframes/test-module.json)."""
from conftest import cle, enregistre, saisir


def test_une_saisie_est_enregistree_et_retrouvee(ouvrir):
    page = ouvrir('adurand')
    c = cle(page, 'S49', 'A. Durand', 'TD 1,5 h')
    saisir(page, c, '2')
    enregistre(page)
    assert page.evaluate('document.activeElement.dataset.cle').startswith('S50|')  # Entrée descend
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    assert page.input_value(f'input[data-cle="{c}"]') == '2'


def test_valeur_refusee_suppr_et_ctrl_z(ouvrir):
    page = ouvrir('adurand')
    c = cle(page, 'S38', 'A. Durand', 'TD 1,5 h')
    saisir(page, c, 'x')
    assert 'pas un nombre' in page.inner_text('#cel-msg')
    page.click(f'input[data-cle="{c}"]')
    page.keyboard.press('Delete')
    assert page.input_value(f'input[data-cle="{c}"]') == ''
    page.keyboard.press('Control+z')
    assert page.input_value(f'input[data-cle="{c}"]') == '2'


def test_saisie_d_une_autre_personne_et_conflit_pendant_la_saisie(ouvrir):
    a, b = ouvrir('adurand'), ouvrir('bmartin')
    c = cle(a, 'S49', 'A. Durand', 'TD 1,5 h')
    saisir(a, c, '2')
    enregistre(a)
    b.wait_for_function(f"document.querySelector('input[data-cle=\"{c}\"]').value === '2'", timeout=8000)
    # B commence à taper ; A enregistre 3 entre-temps : B choisit
    b.click(f'input[data-cle="{c}"]')
    b.keyboard.type('4')
    saisir(a, c, '3')
    enregistre(a)
    b.wait_for_selector('#c-mienne', timeout=8000)
    assert 'A. Durand' in b.inner_text('#cel-msg')
    b.click('#c-mienne')
    enregistre(b)
    a.wait_for_function(f"document.querySelector('input[data-cle=\"{c}\"]').value === '4'", timeout=8000)


def test_conflit_a_l_enregistrement_rien_n_est_ecrase(ouvrir):
    a, b = ouvrir('adurand'), ouvrir('bmartin')
    c = cle(a, 'S49', 'A. Durand', 'TD 1,5 h')
    saisir(a, c, '1', 'Tab')
    saisir(b, c, '5', 'Tab')
    enregistre(a)
    b.wait_for_function("document.getElementById('compteurs').textContent.includes('bloque')")
    a.wait_for_timeout(500)
    a.reload()
    a.wait_for_selector('input.pm-saisie')
    assert a.input_value(f'input[data-cle="{c}"]') == '1'


def test_lecture_seule(ouvrir):
    page = ouvrir('groux')
    assert "vous n'enseignez pas dans ce module" in page.inner_text('#b-lecture')
    assert page.evaluate("document.querySelector('input.pm-saisie').readOnly")


def test_coupure_de_connexion(ouvrir):
    page = ouvrir('adurand')
    c = cle(page, 'S50', 'A. Durand', 'CM 1,5 h')
    page.click(f'input[data-cle="{c}"]')
    page.keyboard.type('2')
    page.context.set_offline(True)
    page.keyboard.press('Enter')
    page.wait_for_selector('#b-coupe:not([hidden])')
    assert "n'est pas confirmée" in page.inner_text('#b-coupe')
    page.context.set_offline(False)
    page.wait_for_selector('#b-reco:not([hidden])', timeout=8000)
    enregistre(page)
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    assert page.input_value(f'input[data-cle="{c}"]') == '2'


def test_retirer_un_type_puis_annuler(ouvrir):
    page = ouvrir('adurand')
    colonnes = page.locator('thead th.pm-type').count()
    page.click('#entete summary')
    page.locator('#types tr', has_text='TP dangereux 3 h').locator('button.pm-danger').click()
    assert 'serai' in page.inner_text('#confirm')
    page.click('#confirm button:has-text("Retirer quand même")')
    page.wait_for_function(f"document.querySelectorAll('thead th.pm-type').length < {colonnes}")  # une colonne par enseignant qui l'assurait
    enregistre(page)
    page.click('#toast button')
    page.wait_for_function(f"document.querySelectorAll('thead th.pm-type').length === {colonnes}")
    enregistre(page)
    page.wait_for_timeout(800)
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    assert page.locator('thead th.pm-type').count() == colonnes
    assert page.input_value(f'input[data-cle="{cle(page, "S38", "C. Petit", "TP dangereux 3 h")}"]') == '3'


def test_promotion_sans_cours_et_deplacer_vers(ouvrir):
    page = ouvrir('adurand')
    page.click('#entete summary')
    page.select_option('#promo-choix', label='S3 A FA')
    page.click('#promo-ajout')
    if page.locator('#confirm').is_visible():
        page.click('#confirm button:has-text("Ajouter quand même")')
    page.wait_for_selector('tr.pm-absente')
    enregistre(page)
    choix = page.locator('select.pm-deplacer-choix').first
    choix.select_option('S49')
    page.wait_for_function("document.getElementById('toast').textContent.includes('déplacée')")
    enregistre(page)


def test_selection_clic_droit_copier_coller(ouvrir):
    page = ouvrir('adurand')
    page.click(f'input[data-cle="{cle(page, "S38", "A. Durand", "CM 1,5 h")}"]')
    page.keyboard.press('Shift+ArrowDown')
    page.keyboard.press('Shift+ArrowDown')
    assert page.locator('td.pm-sel').count() == 3
    page.keyboard.press('Shift+F10')
    assert page.locator('#menu-ctx').is_visible()
    page.keyboard.press('Escape')
    page.keyboard.press('Control+c')
    page.click(f'input[data-cle="{cle(page, "S48", "A. Durand", "CM 1,5 h")}"]')
    page.keyboard.press('Control+v')
    assert page.input_value(f'input[data-cle="{cle(page, "S49", "A. Durand", "CM 1,5 h")}"]') == '1'


def test_panneau_maquette(ouvrir):
    page = ouvrir('adurand')
    pastille = page.locator('#totaux button').first
    pastille.click()
    assert 'Atelier web' in page.inner_text('#maq-panneau')
    assert 'alternants' not in page.inner_text('#maq-panneau')
    page.keyboard.press('Escape')
    assert page.locator('#maq-panneau').is_hidden()
    assert page.evaluate("document.activeElement.closest('#totaux') !== null")
