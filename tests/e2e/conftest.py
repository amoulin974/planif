"""Tests de l'écran d'un module dans un vrai navigateur (Playwright).

Lancement : python -m pytest tests/e2e (PHP, pytest et playwright installés ; `playwright install chromium`).
Le site de démonstration tourne avec le serveur intégré de PHP sur une base SQLite jetable,
remise à l'état des données de démonstration avant chaque test.
"""
import os
import shutil
import socket
import sqlite3
import subprocess
import time
from pathlib import Path

import pytest
from playwright.sync_api import sync_playwright

RACINE = Path(__file__).resolve().parents[2]
BASE = RACINE / 'var' / 'e2e.sqlite'
MODELE = RACINE / 'var' / 'e2e-modele.sqlite'
PORT = int(os.environ.get('E2E_PORT', '8098'))
URL = f'http://127.0.0.1:{PORT}'
ENV = {**os.environ, 'APP_ENV': 'dev', 'APP_DEBUG': '0', 'APP_DEMO': '1', 'APP_SECRET': 'secret-des-tests-uniquement', 'DATABASE_URL': f'sqlite:///{BASE}'}


def console(*args):
    subprocess.run(['php', '-d', 'variables_order=EGPCS', 'bin/console', *args, '--quiet'], cwd=RACINE, env=ENV, check=True)


@pytest.fixture(scope='session')
def serveur():
    BASE.unlink(missing_ok=True)
    console('doctrine:schema:create')
    console('app:donnees-demo', '--oui')
    console('cache:clear')
    shutil.copy(BASE, MODELE)
    # variables_order=EGPCS : les variables ci-dessus l'emportent sur .env.local
    p = subprocess.Popen(['php', '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{PORT}', '-t', 'public'], cwd=RACINE, env=ENV,
                         stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(50):
        try:
            socket.create_connection(('127.0.0.1', PORT), timeout=0.2).close()
            break
        except OSError:
            time.sleep(0.1)
    yield URL
    p.terminate()


@pytest.fixture(scope='session')
def navigateur():
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        yield b
        b.close()


@pytest.fixture
def ouvrir(serveur, navigateur):
    """ouvrir('adurand', 'Dév web') : connecte la personne fictive et ouvre l'écran du module."""
    shutil.copy(MODELE, BASE)
    contextes = []

    def _ouvrir(login, module='Dév web'):
        ctx = navigateur.new_context(bypass_csp=True, viewport={'width': 1366, 'height': 860})
        contextes.append(ctx)
        page = ctx.new_page()
        page.erreurs = []
        page.on('pageerror', lambda e: page.erreurs.append(str(e)))
        page.goto(f'{serveur}/connexion')
        page.select_option('#login', login)
        page.click('.connexion-demo button[type=submit]')
        page.wait_for_url(f'{serveur}/modules')
        mid = sqlite3.connect(BASE).execute('SELECT id FROM module WHERE nom_usuel = ?', (module,)).fetchone()[0]
        page.goto(f'{serveur}/modules/{mid}')
        page.wait_for_selector('input.pm-saisie')
        if page.locator('#aide-panneau').is_visible():
            page.keyboard.press('Escape')
        return page

    yield _ouvrir
    for ctx in contextes:
        erreurs = [e for p in ctx.pages for e in p.erreurs]
        ctx.close()
        assert not erreurs, f'Erreurs JavaScript : {erreurs}'


def cle(page, semaine, enseignant, type_):
    """Clé d'une case (« 2026-11-30|3|7 », semaine repérée par son lundi) d'après son libellé accessible (« S49 · A. Durand · TD 1,5 h »)."""
    return page.evaluate(
        """([s, e, t]) => [...document.querySelectorAll('input.pm-saisie')]
            .find((i) => i.getAttribute('aria-label').startsWith(s + ',') && i.getAttribute('aria-label').includes(e) && i.getAttribute('aria-label').includes(t)).dataset.cle""",
        [semaine, enseignant, type_])


def saisir(page, c, valeur, touche='Enter'):
    page.click(f'input[data-cle="{c}"]')
    page.keyboard.type(valeur)
    page.keyboard.press(touche)


def enregistre(page):
    page.wait_for_function("document.getElementById('etat').textContent.includes('Enregistré')")
