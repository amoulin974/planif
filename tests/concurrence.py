"""Deux personnes enregistrent au même instant (T1) : une seule réussit, l'autre est prévenue ; jamais d'écrasement silencieux ni d'erreur 500.

Demande MariaDB (SQLite n'a pas le verrou de VerrouEcriture) et une base de démonstration :
    DATABASE_URL=mysql://… python tests/concurrence.py
"""
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

RACINE, PORT, TOURS = Path(__file__).resolve().parents[1], int(os.environ.get('E2E_PORT', '8097')), 20
SITE = f'http://127.0.0.1:{PORT}'
ENV = {**os.environ, 'APP_ENV': 'dev', 'APP_DEBUG': '0', 'APP_DEMO': '1', 'APP_SECRET': 'secret-des-tests-uniquement', 'PHP_CLI_SERVER_WORKERS': '6'}


class Navigateur:
    def __init__(self, login):
        self.o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.o.open(f'{SITE}/connexion')
        self.o.open(urllib.request.Request(f'{SITE}/connexion', urllib.parse.urlencode({'login': login, '_csrf_token': 'csrf-token'}).encode(), {'Origin': SITE}))

    def poster(self, url, corps):
        r = urllib.request.Request(SITE + url, json.dumps(corps).encode(), {'Content-Type': 'application/json', 'X-Jeton': 'csrf-token', 'Origin': SITE})
        try:
            with self.o.open(r) as x:
                return x.status, json.load(x)
        except urllib.error.HTTPError as e:
            t = e.read().decode()
            return e.code, json.loads(t) if t.startswith('{') else t[:200]


def ensemble(a, b):
    """Les deux appels partent ensemble ; rend leurs réponses."""
    r, depart = [None, None], threading.Barrier(2)

    def lancer(i, f):
        depart.wait()
        r[i] = f()
    fils = [threading.Thread(target=lancer, args=(i, f)) for i, f in enumerate((a, b))]
    [f.start() for f in fils], [f.join() for f in fils]
    return r


def payload(e):
    i = e['identite']
    return {
        'version': e['versionEntete'],
        'identite': {**{k: i[k] for k in ('nomUsuel', 'nomEdt', 'pole', 'couleur', 'horsPresence')}, 'codes': {str(x['id']): x['codeApogee'] for x in i['elements']}},
        'promotions': [p['id'] for p in e['promotions']],
        'types': [{k: t[k] for k in ('id', 'type', 'duree', 'salle', 'dec', 'reunir', 'porteuse')} for t in e['types']],
        'enseignants': [{k: x[k] for k in ('id', 'personne', 't')} for x in e['enseignants']],
    }


def main():
    a, b = Navigateur('dleroy'), Navigateur('ilambert')
    page = a.o.open(f'{SITE}/modules').read().decode()
    mid = next(x['id'] for x in json.loads(re.search(r'id="donnees">(.*?)</script>', page, re.S)[1])['lignes'] if 'Dév web' in json.dumps(x, ensure_ascii=False))
    etat = lambda n: n.poster(f'/modules/{mid}/etat', {'actif': None})[1]
    fautes = []

    def verifier(quoi, reponses, attendu):
        if not attendu:
            fautes.append(f'{quoi} : {[(s, str(d)[:160]) for s, d in reponses]}')

    for n in range(TOURS):
        # entête
        e = etat(a)
        pa, pb = payload(e), payload(e)
        pa['identite']['couleur'], pb['identite']['couleur'] = f'#0000{n:02x}', f'#ff00{n:02x}'
        r = ensemble(lambda: a.poster(f'/modules/{mid}/entete', pa), lambda: b.poster(f'/modules/{mid}/entete', pb))
        verifier('entête', r, sorted(x[0] for x in r) == [200, 409])
        # une case, qui existe puis qui n'existe pas encore
        e = etat(a)
        cle, c = next((k, c) for k, c in e['cases'].items() if c['n'])
        envoi = lambda q, x: q.poster(f'/modules/{mid}/cases', {'cases': [{'cle': cle, 'n': x, 'salle': None, 'eval': False, 'grp': None, 'v': c['v']}]})
        r = ensemble(lambda: envoi(a, 20 + n), lambda: envoi(b, 50 + n))
        verifier('case', r, [x[0] for x in r] == [200, 200] and sorted(len(x[1]['conflits']) for x in r) == [0, 1])
        # remarque d'une semaine
        s, texte = cle.split('|')[0], lambda x: {'plan': x, 'peda': '', 'cmtd': False, 'tdtp': False}
        avant = dict(e['remarques']).get(s) or texte('')
        envoi = lambda q, x: q.poster(f'/modules/{mid}/semaines', {'semaines': [{**avant, 'plan': x, 's': s, 'avant': avant}]})
        r = ensemble(lambda: envoi(a, f'A{n}'), lambda: envoi(b, f'B{n}'))
        verifier('remarque', r, [x[0] for x in r] == [200, 200] and sorted(len(x[1]['conflits']) for x in r) == [0, 1])
        # effectif d'une promotion
        page = a.o.open(f'{SITE}/promotions').read().decode()
        d = json.loads(re.search(r'id="donnees">(.*?)</script>', page, re.S)[1])
        p = next(p for f in d['etat']['formations'] for p in f['promotions'] if p['modif'])
        url = d['promos']['urls']['champ']
        corps = lambda x: {'annee': d['etat']['annee'], 'id': str(p['id']), 'champ': 'effectif', 'avant': str(p['effectif']), 'valeur': str(x)}
        r = ensemble(lambda: a.poster(url, corps(100 + n)), lambda: b.poster(url, corps(200 + n)))
        verifier('effectif', r, sorted(x[0] for x in r) == [200, 409])
    print('\n'.join(fautes[:10]) or f'{TOURS} tours, 4 écritures simultanées par tour : une seule gagne, l\'autre est prévenue.')
    return 1 if fautes else 0


if __name__ == '__main__':
    p = subprocess.Popen(['php', '-d', 'variables_order=EGPCS', '-S', f'127.0.0.1:{PORT}', '-t', 'public'], cwd=RACINE, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    time.sleep(1.5)
    try:
        sys.exit(main())
    finally:
        p.terminate()
