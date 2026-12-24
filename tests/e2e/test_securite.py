"""La règle de sécurité du navigateur (CSP) ne bloque rien d'utile : chaque écran s'ouvre sans violation."""
from conftest import BASE
import sqlite3


def test_aucun_ecran_n_est_bloque(serveur, navigateur):
    ctx = navigateur.new_context(viewport={'width': 1366, 'height': 860})  # sans bypass_csp : comme une personne
    page, plaintes = ctx.new_page(), []
    page.on('console', lambda m: 'Content Security Policy' in m.text and plaintes.append(f'{page.url} : {m.text[:200]}'))
    page.on('pageerror', lambda e: plaintes.append(f'{page.url} : {e}'))
    page.goto(f'{serveur}/connexion')
    page.select_option('#login', 'ilambert')
    page.click('.connexion-demo button[type=submit]')
    page.wait_for_url(f'{serveur}/modules')
    un = lambda t: sqlite3.connect(BASE).execute(f'SELECT MIN(id) FROM {t}').fetchone()[0]
    ecrans = ['modules', 'modules/creer', f'modules/{un("module")}', 'promotions', f'promotions/{un("promotion")}', 'formations', 'maquettes', f'maquettes/{un("maquette")}',
              'enseignants', 'referentiels', 'annees', 'calendrier', 'personnes', f'personnes/{un("personne")}/droits']
    for e in ecrans:
        r = page.goto(f'{serveur}/{e}')
        assert r.status == 200, e
        page.wait_for_timeout(250)
        assert page.locator('main').inner_text().strip(), e
    ctx.close()
    assert not plaintes, plaintes
