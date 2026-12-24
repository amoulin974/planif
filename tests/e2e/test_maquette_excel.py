"""Maquette et Excel (UC-3) : fichier d'une étape exporté, modifié puis réimporté ; fichier de l'université importé ; génération."""
import re
import sqlite3
import subprocess
import zipfile
from pathlib import Path

from conftest import BASE, RACINE


def requete(sql, *p):
    c = sqlite3.connect(BASE)
    r = c.execute(sql, p).fetchone()
    c.commit()
    return r and r[0]


def aller(page, chemin):
    page.goto(page.url.split('/modules')[0] + chemin)
    page.wait_for_selector('#contenu .mq-carte')


def texte(page, sel='#contenu'):
    return page.inner_text(sel).replace('\u00a0', ' ')


def sans_debordement(page):
    assert page.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth')


def modifier(source, cible, changements):
    """Change le texte XML des onglets, comme le ferait Excel : [(ancien, nouveau)]."""
    with zipfile.ZipFile(source) as a, zipfile.ZipFile(cible, 'w', zipfile.ZIP_DEFLATED) as b:
        for nom in a.namelist():
            x = a.read(nom).decode()
            for motif, par in changements:
                x = re.sub(motif, par, x, count=1)
            b.writestr(nom, x)


def test_exporter_modifier_reimporter_annuler(ouvrir, tmp_path):
    page = ouvrir('dleroy')
    etape = requete("SELECT id FROM etape WHERE libelle = 'BUT 2 parcours A initial'")
    aller(page, f'/etapes/{etape}/importer')
    with page.expect_download() as d:
        page.click('text=Exporter maquette-')
    fichier = tmp_path / d.value.suggested_filename
    d.value.save_as(fichier)
    assert fichier.name == 'maquette-but-informatique-2022-but-2-parcours-a-initial.xlsx'
    page.wait_for_selector('text=à l\'instant')
    # heures de TD de la SAÉ : 20 dans la planif et la copie, 25 dans le fichier ; heures de R3.01 illisibles
    onglet = zipfile.ZipFile(fichier).read('xl/worksheets/sheet4.xml').decode()
    ligne = re.search(r'<row r="(\d+)">(?:(?!</row>).)*SAÉ3\.01', onglet).group(1)
    autre = re.search(r'<row r="(\d+)">(?:(?!</row>).)*>R3\.01<', onglet).group(1)
    modifie = tmp_path / 'étape modifiée.xlsx'
    modifier(fichier, modifie, [(rf'(<c r="F{ligne}"[^>]*>)<v>20</v>', r'\1<v>25</v>'), (rf'<c r="G{autre}"[^>]*><v>[^<]*</v></c>', f'<c r="G{autre}" t="inlineStr"><is><t>dix</t></is></c>')])
    # une collègue change la même case entre-temps
    requete("UPDATE element_etape SET heures = '{\"TD\":21}' WHERE etape_id = ? AND element_id = (SELECT id FROM element_maquette WHERE code = 'SAÉ3.01')", etape)
    page.set_input_files('#fichier', modifie)
    page.wait_for_selector('text=2 points à décider')
    sans_debordement(page)
    assert '« dix » n\'est pas un nombre' in texte(page)
    appliquer = page.locator('[data-k=appliquer]')
    assert appliquer.is_disabled()
    page.click('text=Prendre 25 (fichier)')
    assert page.evaluate('document.activeElement.textContent').startswith('✓ Prendre'), 'le focus reste sur la réponse'
    page.locator('.mq-imp li', has_text='dix').get_by_role('button').click()
    assert '✓ Tout est décidé' in texte(page)
    appliquer.click()
    page.wait_for_selector('#message:not([hidden])')
    assert '1 changement repris du fichier, dans BUT 2 parcours A initial.' in texte(page, '#message')
    heures = "SELECT heures FROM element_etape WHERE etape_id = ? AND element_id = (SELECT id FROM element_maquette WHERE code = 'SAÉ3.01')"
    assert '25' in requete(heures, etape)
    page.click('#message >> text=Annuler')
    page.wait_for_selector('text=la maquette est comme avant')
    assert '21' in requete(heures, etape)
    assert page.locator('.mq-journal .pm-badge').inner_text() == 'annulé'


def test_fichier_refuse(ouvrir, tmp_path):
    page = ouvrir('dleroy')
    aller(page, f"/etapes/{requete('SELECT MIN(id) FROM etape')}/importer")
    faux = tmp_path / 'faux.xlsx'
    faux.write_text('pas un classeur')
    page.set_input_files('#fichier', faux)
    page.wait_for_selector('#erreur:not([hidden])')
    assert "n'est pas un classeur Excel" in texte(page, '#erreur')


def test_importer_le_fichier_de_l_universite(ouvrir, tmp_path):
    page = ouvrir('dleroy')
    fichier = tmp_path / 'maquette fictive.xlsx'
    subprocess.run(['php', 'tests/e2e/classeur_universite.php', str(fichier)], cwd=RACINE, check=True)
    requete("INSERT INTO maquette (formation_id, nom, version, etat, parcours, competences) SELECT formation_id, 'Fictive 2027', 3, etat, '[]', '[]' FROM maquette WHERE nom = 'BUT Informatique 2022'")
    maquette = requete("SELECT id FROM maquette WHERE nom = 'Fictive 2027'")
    aller(page, f'/maquettes/{maquette}/importer')
    page.set_input_files('#fichier', fichier)
    page.wait_for_selector('text=points demandent une réponse')
    sans_debordement(page)
    assert page.locator('[data-k=suite]').is_disabled()
    # une réponse au clavier, puis toutes les corrections proposées
    page.locator('.mq-imp li').first.get_by_role('button').first.focus()
    page.keyboard.press('Enter')
    assert page.locator('.mq-imp li').first.locator('[aria-pressed=true]').count() == 1
    page.click('text=Accepter toutes les corrections')
    assert '✓ Tout est réglé' in texte(page)
    page.keyboard.press('Enter')
    page.wait_for_selector('[data-k=appliquer]')
    assert 'nouvelle étape' in texte(page) and requete('SELECT COUNT(*) FROM etape WHERE maquette_id = ?', maquette) == 0
    # sans l'alternance
    page.get_by_label('Prendre : BUT 3 parcours A alternance, nouvelle étape').uncheck()
    page.click('[data-k=appliquer]')
    page.wait_for_selector('#message:not([hidden])')
    assert requete('SELECT COUNT(*) FROM etape WHERE maquette_id = ?', maquette) == 4
    aller_generer(page, maquette)


def aller_generer(page, maquette):
    page.goto(re.sub(r'/maquettes/.*', f'/maquettes/{maquette}/generer', page.url))
    assert page.locator('text=Générer le fichier Excel de l\'université').is_disabled()
    sans_debordement(page)
    with page.expect_download() as d:
        page.click('text=Générer un brouillon quand même')
    assert d.value.suggested_filename == 'maquette-fictive-2027-2026-2027-brouillon.xlsx'


def test_lecture_seule(ouvrir):
    page = ouvrir('adurand')
    aller(page, f"/etapes/{requete('SELECT MIN(id) FROM etape')}/importer")
    assert 'vous pouvez exporter, pas réimporter' in texte(page)
    assert page.locator('#fichier').count() == 0
