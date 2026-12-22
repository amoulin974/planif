"""Menu principal (décidé le 22/12/2026, wireframe /wireframes/menu de l'analyse)."""


def test_menu_principal_et_fil_du_module(ouvrir):
    page = ouvrir('bmartin')
    # fil « Modules › R3.01 » au-dessus du titre, barre du module sur fond clair
    assert page.inner_text('.pm-fil-app').replace('\n', ' ').startswith('Modules › ')
    assert page.locator('#mp .mp-lien.ici').inner_text() == 'Modules'
    # volet du menu personnel : Échap le ferme et rend le focus au bouton
    bouton = page.locator('#mp button[aria-controls="mp-s-perso"]')
    bouton.click()
    assert page.locator('#mp-s-perso').is_visible()
    page.keyboard.press('Escape')
    assert page.locator('#mp-s-perso').is_hidden()
    assert page.evaluate("document.activeElement.getAttribute('aria-controls')") == 'mp-s-perso'
    # « Grille seule » masque le menu
    page.click('#grille-seule')
    assert page.locator('#mp').is_hidden()
    page.click('#grille-seule')
    assert page.locator('#mp').is_visible()
    # retour à la liste par le fil
    page.click('.pm-fil-app a')
    page.wait_for_url('**/modules')
    assert page.locator('#mp a[aria-current="page"]').inner_text() == 'Modules'


def test_fenetre_etroite_bouton_menu(ouvrir):
    page = ouvrir('bmartin')
    page.set_viewport_size({'width': 900, 'height': 700})
    assert page.locator('#mp-liste').is_hidden()
    page.click('#mp .mp-tout')
    assert page.locator('#mp-liste').is_visible()
    page.keyboard.press('Escape')
    assert page.locator('#mp-liste').is_hidden()
