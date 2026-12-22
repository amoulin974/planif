"""Fiche des droits d'une personne (UC-1), reprise du wireframe /wireframes/personne."""


def test_donner_des_droits_a_une_personne(ouvrir):
    page = ouvrir('dleroy')
    page.click('#mp button:has-text("Administration")')
    page.click('#mp-s-admin a:has-text("Gérer les droits")')
    page.click('table a:has-text("Noël Jeanne")')
    page.wait_for_selector('#racine .pe-ligne')
    # pas encore de droit : le département Informatique est modifiable, l'IUT non
    assert 'Aucun droit donné' in page.inner_text('#retenu')
    assert page.locator('.pe-raison').first.inner_text().startswith('🔒')
    page.click('#tout-ouvrir')
    page.get_by_label('Lecture, Département Informatique', exact=False).first.check()
    page.get_by_label('Modification, pôle Données, BUT Informatique').check()
    diff = page.inner_text('.pe-diff')
    assert 'Lecture sur Département Informatique' in diff and 'Modification sur pôle Données' in diff
    page.click('#enregistrer')
    page.wait_for_function("document.getElementById('etat').textContent.includes('Droits enregistrés')")
    assert '+ Modification sur pôle Données' in page.inner_text('#histo')
    # rechargée, la fiche montre les droits enregistrés
    page.reload()
    page.wait_for_selector('#racine .pe-ligne')
    assert 'modification sur pôle Données' in page.inner_text('#retenu')
    assert page.erreurs == []


def test_propre_fiche_en_lecture_seule(ouvrir):
    page = ouvrir('dleroy')
    page.goto(page.url.split('/modules')[0] + '/personnes')
    page.click('table a:has-text("Leroy Damien")')
    assert 'propre fiche' in page.inner_text('#b-ro')
    assert page.locator('#racine input[type=checkbox]').count() == 0
    assert page.locator('#enregistrer').is_disabled()
