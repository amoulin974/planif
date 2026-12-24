"""Parcours essentiels de l'écran d'un module (UC-4), repris de l'inventaire du wireframe (data/wireframes/test-module.json)."""
from conftest import cle, enregistre, saisir


def test_une_saisie_est_enregistree_et_retrouvee(ouvrir):
    page = ouvrir('adurand')
    c = cle(page, 'S49', 'A. Durand', 'TD 1,5 h')
    saisir(page, c, '2')
    enregistre(page)
    assert page.evaluate('document.activeElement.dataset.cle').startswith('2026-12-07|')  # Entrée descend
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
    page = ouvrir('dleroy')
    colonnes = page.locator('thead th.pm-type').count()
    page.click('#entete summary')
    page.click('#ong-types')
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
    page = ouvrir('dleroy')
    page.click('#entete summary')
    page.click('#ong-promos')
    page.select_option('#promo-choix', label='S3 A FA')
    page.click('#promo-ajout')
    if page.locator('#confirm').is_visible():
        page.click('#confirm button:has-text("Ajouter quand même")')
    page.wait_for_selector('tr.pm-absente')
    enregistre(page)
    choix = page.locator('select.pm-deplacer-choix').first
    choix.select_option('2026-11-30')  # S49
    page.wait_for_function("document.getElementById('toast').textContent.includes('déplacée')")
    assert 'de S41 vers S49' in page.inner_text('#toast')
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


def test_onglets_de_l_entete(ouvrir):
    page = ouvrir('dleroy')
    page.click('#entete summary')
    assert page.get_attribute('#ong-ens', 'aria-selected') == 'true'  # première visite : Enseignants
    page.focus('#ong-ens')
    page.keyboard.press('Home')
    assert page.evaluate('document.activeElement.id') == 'ong-noms'
    assert page.locator('#pan-noms').is_visible() and page.locator('#pan-ens').is_hidden()
    page.keyboard.press('ArrowRight')
    page.keyboard.press('ArrowRight')
    assert page.evaluate('document.activeElement.id') == 'ong-types'
    # un type ajouté : lien vers l'onglet Enseignants pour le cocher
    page.select_option('#type-choix', 'TD')
    page.select_option('#duree-choix', '2')
    page.click('#type-ajout')
    page.click('[data-vers="ens"]')
    assert page.get_attribute('#ong-ens', 'aria-selected') == 'true'
    page.click('#ong-promos')
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    page.click('#entete summary')
    assert page.get_attribute('#ong-promos', 'aria-selected') == 'true'  # dernier onglet retenu


def test_un_decoupage_a_choisir_se_voit_et_mene_a_l_onglet(ouvrir):
    page = ouvrir('dleroy')
    page.click('#entete summary')
    page.click('#ong-promos')
    page.select_option('#promo-choix', label='S3 A FA')
    page.click('#promo-ajout')
    if page.locator('#confirm').is_visible():
        page.click('#confirm button:has-text("Ajouter quand même")')
    page.wait_for_selector('#promo-msg:has-text("à choisir")')
    assert 'blocage' in page.get_attribute('#ong-types', 'aria-label')
    assert 'à choisir' in page.inner_text('#resume')
    page.click('#entete summary')
    page.locator('#compteurs button').first.click()
    page.click('[data-ent="types"]')
    assert page.get_attribute('#ong-types', 'aria-selected') == 'true'
    assert page.evaluate("document.activeElement.tagName === 'SELECT' && document.activeElement.value === ''")


def test_un_seul_ascenseur_celui_de_la_grille(ouvrir):
    page = ouvrir('dleroy')
    page.set_viewport_size({'width': 1366, 'height': 768})
    page.wait_for_timeout(300)
    assert page.evaluate('document.documentElement.scrollHeight <= window.innerHeight')
    assert page.evaluate("document.getElementById('boite').scrollHeight > document.getElementById('boite').clientHeight")
    page.click('#entete summary')
    page.click('#entete summary')
    page.wait_for_timeout(300)
    assert page.evaluate('document.documentElement.scrollHeight <= window.innerHeight')


def test_colonne_a_pourvoir_bloque_l_export_puis_s_attribue(ouvrir):
    page = ouvrir('dleroy')
    page.click('#entete summary')
    page.click('#ong-ens')
    page.select_option('#ens-choix', '__pourvoir')
    page.click('#ens-ajout')
    page.locator('li.pm-nouveau .pm-puce input').nth(1).click()  # TD 1,5 h
    page.wait_for_selector('th.pm-ens.pourvoir')
    noms = page.locator('#enseignants .pm-ens-nom').all_inner_texts()
    assert noms[-2:] == ['À pourvoir', 'Autonomie']
    c = cle(page, 'S49', 'À pourvoir', 'TD 1,5 h')
    assert c.split('|')[1] == '-1'
    saisir(page, c, '2')
    enregistre(page)
    page.wait_for_function("document.getElementById('compteurs').textContent.includes('bloque')")
    page.click('#compteurs .pm-pastille.bloquant')
    assert 'à pourvoir' in page.inner_text('#alertes')
    page.click('#compteurs .pm-pastille.bloquant')  # referme le panneau des alertes, qui peut couvrir l'entête
    assert page.locator('#alertes').is_hidden()
    page.get_by_role('button', name='Attribuer…').click()
    page.locator('.pm-remplacer select').select_option(label='Damien Leroy')
    page.locator('.pm-remplacer .pm-principal').click()
    enregistre(page)
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    assert page.locator('th.pm-ens.pourvoir').count() == 0
    c2 = cle(page, 'S49', 'D. Leroy', 'TD 1,5 h')
    assert page.input_value(f'input[data-cle="{c2}"]') == '2'


def test_un_nom_saisi_ne_devient_jamais_du_html(ouvrir):
    """Nom de promotion, de découpage, de salle ou identifiant Hyperplanning : affiché tel quel, jamais exécuté."""
    import sqlite3
    from conftest import BASE
    page = ouvrir('dleroy')
    piege = '<img src=x onerror=boum()>'
    cx = sqlite3.connect(BASE)
    cx.execute("UPDATE promotion SET nom_court = ? WHERE nom_court = 'S3 D FI'", (piege,))
    cx.execute("UPDATE groupe SET identifiants_hyperplanning = json_array(?)", (piege,))
    cx.execute("UPDATE type_salle SET nom = ? WHERE nom = 'TP double'", (piege,))
    cx.commit()
    cx.close()
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    if page.locator('#aide-panneau').is_visible():
        page.keyboard.press('Escape')
    page.locator('input.pm-saisie').nth(3).click()
    page.click('#entete-basculer') if page.locator('#entete-basculer').count() else None
    for d in page.locator('#types details').all():
        d.evaluate('(x) => { x.open = true; }')
    page.locator('#promos button').first.evaluate('(b) => b.click()')
    assert page.locator('img[src="x"]').count() == 0
    assert page.erreurs == []


def test_saisie_dans_plusieurs_cases(ouvrir):
    """Taper avec plusieurs cases sélectionnées remplit toute la sélection ; Échap n'enregistre rien ; l'ensemble s'annule d'un coup."""
    import re
    page = ouvrir('dleroy')
    prem = page.locator('input.pm-saisie[data-c="0"]:not([readonly])').first
    prem.click()
    for _ in range(3):
        page.keyboard.press('Shift+ArrowDown')
    cases = page.locator('td.pm-sel input.pm-saisie')
    assert cases.count() == 4
    cles = [cases.nth(i).get_attribute('data-cle') for i in range(4)]
    lire = lambda: [page.input_value(f'input[data-cle="{c}"]') for c in cles]
    avant = lire()
    page.keyboard.type('7')
    assert '4 cases sélectionnées' in page.inner_text('#cel-msg').replace('\u00a0', ' ')
    page.keyboard.press('Escape')
    assert lire() == avant
    page.keyboard.type('7')
    page.keyboard.press('Enter')
    assert lire() == ['7'] * 4 and page.locator('td.pm-sel').count() == 4
    enregistre(page)
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    assert lire() == ['7'] * 4
    # quitter par une flèche remplit aussi ; Ctrl+Z annule l'ensemble
    page.click(f'input[data-cle="{cles[0]}"]')
    page.click(f'input[data-cle="{cles[3]}"]', modifiers=['Shift'])
    page.keyboard.type('5')
    page.keyboard.press('ArrowRight')
    assert lire() == ['5'] * 4
    page.keyboard.press('Control+z')
    assert lire() == ['7'] * 4


def test_l_enseignant_du_module_ne_modifie_que_la_grille(ouvrir):
    page = ouvrir('adurand')
    assert page.evaluate("document.querySelector('input.pm-saisie').readOnly") is False
    assert "Voir l'entête" in page.inner_text('#lien-entete')
    page.click('#entete summary')
    assert 'droit de modification' in page.inner_text('#b-entete')
    assert page.is_disabled('#id-usuel')
    for onglet in ('promos', 'types', 'ens'):
        page.click(f'#ong-{onglet}')
        assert page.locator('#entete-corps section:not([hidden]) .pm-ajout').is_hidden()
        assert page.locator('#entete-corps section:not([hidden]) .pm-ctrl:enabled:visible').count() == 0


def test_deux_remarques_sur_la_meme_semaine(ouvrir):
    """La remarque d'un autre n'est pas écrasée : les deux sont montrées, on choisit."""
    import sqlite3
    from conftest import BASE
    page = ouvrir('adurand')
    rem = page.locator('button.pm-rem').nth(4)
    lundi = rem.get_attribute('data-s')
    page.evaluate("document.dispatchEvent(new Event('x'))")
    rem.click()
    page.fill('#rem-plan', 'Ma remarque')
    with sqlite3.connect(BASE) as cx:
        mid = int(page.url.rstrip('/').split('/')[-1].split('#')[0])
        cx.execute('DELETE FROM semaine_module WHERE module_id = ? AND lundi = ?', (mid, lundi))
        cx.execute("INSERT INTO semaine_module (module_id, lundi, remarque_planification, cm_avant_td, td_avant_tp) VALUES (?, ?, 'La sienne', 0, 0)", (mid, lundi))
    page.locator('#rem-plan').blur()
    page.wait_for_selector('#b-remarque:not([hidden])')
    t = page.inner_text('#b-remarque').replace('\u00a0', ' ')
    assert '« La sienne »' in t and '« Ma remarque »' in t
    page.click('#b-remarque [data-garder="mienne"]')
    enregistre(page)
    page.reload()
    page.wait_for_selector('input.pm-saisie')
    page.locator(f'button.pm-rem[data-s="{lundi}"]').click()
    assert page.input_value('#rem-plan') == 'Ma remarque'
