(() => {
    const $ = (id) => document.getElementById(id);
    const pm = $('pm'), grille = $('grille');
    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const fmt = (n) => (Math.round(n * 10) / 10).toString().replace('.', ',');
    const affiche = (n) => n ? String(n).replace('.', ',') : '';
    const pluriel = (n, un, plusieurs) => `${fmt(n)} ${n > 1 ? plusieurs : un}`;

    // ---------- données : état envoyé par le serveur (EtatModule), rechargé à chaque rafraîchissement ----------
    const DONNEES = JSON.parse($('donnees').textContent), URLS = DONNEES.urls, JETON = DONNEES.jeton;
    // règle (21/12/2026) : un type de séance aux promotions réunies compte sur l'élément de la promotion qui porte ;
    // sinon, chaque promotion compte ses heures sur l'élément de sa maquette
    let ELEMENTS = [], ELEMENT_DE = {}, maquette = {};
    const PROVISOIRE = 1000000; // identifiants provisoires des types et enseignants créés ici
    const SANS = 0, POURVOIR = -1;
    // colonnes particulières, toujours en fin de liste : « À pourvoir » (enseignant à trouver, 3.5.11) puis « Autonomie » (sans enseignant, 3.5.3)
    const special = (id) => id === SANS || id === POURVOIR;
    const ENS_SANS = () => ({id: SANS, nom: 'Autonomie', complet: 'Autonomie : séances sans enseignant', t: new Set()});
    const ENS_POURVOIR = () => ({id: POURVOIR, nom: 'À pourvoir', complet: "À pourvoir : enseignant à trouver (bloque l'export)", t: new Set()});
    let nId = PROVISOIRE;
    let types = [];
    // une teinte par couple (type, durée), la même dans tous les modules (paramétrée avec les types, 1.5.4)
    // attribution stable, dans le catalogue des types (charte : --pl-type-1 à --pl-type-8), et non selon l'ordre dans le module
    const CATALOGUE = {'CM|1.5': 1, 'TD|1.5': 2, 'TP|1.5': 3, 'TD|2': 4, 'TP|3': 5, 'Contrôle|1': 6, 'TP|4': 7, 'CM|1': 8};
    const teinte = (t) => { const k = t.type + '|' + t.duree; const n = CATALOGUE[k] ?? 1 + [...k].reduce((a, c) => a + c.charCodeAt(0), 0) % 8; return `var(--pl-type-${n})`; };
    let enseignants = [], autresEnseignants = [], toutLeMonde = false, TYPES_ENS = [], promotions = [], identite = {}, POLES = [], versionEntete = 0;
    // découpages en groupes définis dans chaque promotion (1.2.3) ; le module en choisit un par type et par promotion (3.4.6)
    let DECOUPAGES = {};
    const regleCommuns = 'choix'; // décidé le 18/12/2026 : case « Réunir les promotions » par type
    const decoupagesDe = (promo, nature) => (DECOUPAGES[promo] || []).filter((x) => x.nature === nature);
    const reunit = (t) => promotions.length > 1 && (regleCommuns === 'fixe' ? (t.type === 'CM' || t.type === 'Contrôle') : t.reunir);
    function groupesDe(t) {
        // un seul découpage de cette nature : choisi d'office ; plusieurs : l'acteur doit choisir (pas de choix silencieux)
        const ns = promotions.map((p) => { t.dec ??= {}; const ds = decoupagesDe(p.nom, t.type); if (t.dec[p.nom] === undefined && ds.length === 1) t.dec[p.nom] = ds[0].nom; return ds.find((x) => x.nom === t.dec[p.nom])?.n; });
        if (ns.some((n) => !n)) return null; // une promotion n'a aucun découpage de cette nature
        return reunit(t) ? Math.max(...ns) : ns.reduce((a, b) => a + b, 0);
    }
    // composition des groupes envoyée à Hyperplanning (6.1.1)
    function composition(t) {
        const parPromo = promotions.map((p) => ({p: p.nom, d: decoupagesDe(p.nom, t.type).find((x) => x.nom === t.dec?.[p.nom])})).filter((x) => x.d);
        if (parPromo.length < promotions.length) return {lignes: [], inegal: false};
        if (!reunit(t)) return {lignes: parPromo.flatMap(({p, d}) => d.ids.map((id) => [p, id])).map(([p, id], k) => `Groupe ${k + 1}${N}: ${esc(id)} <span class="pm-discret">(${esc(p)})</span>`), inegal: false};
        const max = Math.max(...parPromo.map(({d}) => d.n));
        return {lignes: Array.from({length: max}, (_, k) => `Groupe ${k + 1}${N}: ${esc(parPromo.map(({d}) => d.ids[k]).filter(Boolean).join(' + '))}`), inegal: new Set(parPromo.map(({d}) => d.n)).size > 1};
    }
    const N = '\u00a0';
    // ---------- groupes de chaque séance (proposition 3, 18/12/2026) ----------
    // liste des groupes d'un type : un par groupe Hyperplanning (additionnés) ou par groupe réuni
    function listeGroupes(t) {
        const parPromo = promotions.map((p) => ({p: p.nom, d: decoupagesDe(p.nom, t.type).find((x) => x.nom === t.dec?.[p.nom])})).filter((x) => x.d);
        if (parPromo.length < promotions.length) return [];
        if (!reunit(t)) return parPromo.flatMap(({p, d}) => d.ids.map((id) => ({id, lib: promotions.length > 1 ? id : id.split(' + ').map((x) => x.replace(/^.*-/, '')).join(' + '), titre: `${id} (${p})`})));
        const max = Math.max(...parPromo.map(({d}) => d.n));
        return Array.from({length: max}, (_, i) => { const ids = parPromo.map(({d}) => d.ids[i]).filter(Boolean); return {id: 'G' + (i + 1), lib: 'G' + (i + 1), titre: ids.join(' + ')}; });
    }
    // séances par groupe d'un type dans une semaine : null si ce n'est pas un entier (le tableau des groupes est alors désactivé)
    function parGroupe(s, t) {
        const G = listeGroupes(t).length; if (!G) return null;
        const n = colonnes().filter((c) => c.t === t).reduce((a, c) => a + (v[k(s, c.e.id, t.id)] || 0), 0) / G;
        return Number.isInteger(n) ? n : null;
    }
    // créneaux d'une semaine : « r:g » = r-ième séance du groupe g ; tous les groupes ont leur 1re séance, puis leur 2e…
    const creneaux = (s, t) => { const n = parGroupe(s, t) || 1, g = listeGroupes(t).map((x) => x.id); return Array.from({length: n}, (_, r) => g.map((x) => `${r + 1}:${x}`)).flat(); };
    // affectation d'une semaine et d'un type : créneaux choisis à la main, puis les autres séances dans l'ordre des colonnes (règle de la v1)
    function affectation(s, t) {
        const tous = creneaux(s, t), res = {}, pris = [];
        const cles = colonnes().filter((c) => c.t === t).map((c) => k(s, c.e.id, t.id)).filter((c) => v[c]);
        cles.forEach((c) => { const ch = details[c]?.grp; if (ch) { res[c] = ch.filter((x) => tous.includes(x)); pris.push(...res[c]); } });
        let i = 0; const libres = tous.filter((x) => !pris.includes(x));
        cles.forEach((c) => { if (!res[c]) res[c] = libres.slice(i, i += Math.floor(v[c])); });
        return res;
    }
    const groupesCase = (cle) => { const [s, , ti] = cle.split('|'), t = typeDe(Number(ti)); return t ? affectation(s, t)[cle] || [] : []; };
    const libGroupe = (t, id) => listeGroupes(t).find((x) => x.id === id)?.lib ?? id;
    const libCreneau = (t, cr, n) => { const [r, g] = cr.split(':'); return libGroupe(t, g) + (n > 1 ? ` (${r === '1' ? '1re' : r + 'e'})` : ''); };
    // une case dont les groupes cochés ne correspondent pas à son nombre de séances : signalée, le nombre n'est jamais changé
    const incoherente = (cle) => !!(details[cle]?.grp && v[cle] && details[cle].grp.length !== v[cle]);
    const majGroupes = () => types.forEach((t) => { t.groupes = groupesDe(t) || 1; t.sansDecoupage = groupesDe(t) === null; });
    let autresPromotions = [];
    // [lundi, date affichée, note, semaine sans cours]
    let calendrier = [];
    let autresModules = {}, plafonds = {};
    const k = (s, e, t) => `${s}|${e}|${t}`;
    // une semaine est repérée par la date de son lundi (« 2026-08-31 »), affichée par son numéro ISO (« S36 ») : une année peut dépasser 52 semaines, son numéro revient alors deux fois
    const libS = (s) => { const j = new Date(`${s}T00:00:00Z`); j.setUTCDate(j.getUTCDate() + 3); return `S${Math.floor((j - Date.UTC(j.getUTCFullYear(), 0, 1)) / 604800000) + 1}`; };
    let v = {}, details = {}, remarques = {}, ordre = {};
    let presents = [];                // autres personnes sur le module : {nom, initiales, cle}
    // dernier état confirmé par le serveur : ce qui en diffère est à envoyer
    const base = {cases: {}, remarques: {}, ordre: {}, entete: ''};

    // ---------- état de l'écran ----------
    let lecture = '', lectureAide = '', lectureEntete = '', coupe = false, autreAnnee = null;
    let actif = null;                 // 'c:2026-09-21|2|3' (case) ou 'r:2026-09-21' (remarques)
    let conflit = null;               // {cle, sienne}
    let aVider = new Set();
    const attente = new Set(), nonConfirmees = new Set();
    let dernieres = [];               // deux dernières saisies envoyées
    const journal = [];               // mes saisies, pour Ctrl+Z
    let msgPour = null;               // case à laquelle se rapporte le message de la barre de cellule

    // un type de séance est un triplet (type, durée, découpage) : le découpage n'apparaît dans le libellé
    // que si un autre type a le même couple (type, durée), par exemple « TP 3 h · dangereux » et « TP 3 h · standard »
    const decRef = (t) => t.dec?.[promotions[0]?.nom] || '';
    const sousType = (t) => { const d = decRef(t); if (!d || !types.some((x) => x !== t && x.type === t.type && x.duree === t.duree)) return '';
        return ' ' + (d.toLowerCase().startsWith(t.type.toLowerCase() + ' ') ? d.slice(t.type.length + 1) : d); };
    // type, puis sous-type (découpage, seulement s'il distingue deux types), puis durée : « TP dangereux 3 h » (18/12/2026)
    const libType = (t) => `${t.type}${sousType(t)} ${fmt(t.duree)} h`;
    const typeDe = (id) => types.find((t) => t.id === id);
    const ensDe = (id) => enseignants.find((e) => e.id === id);
    const ro = () => lecture !== '' || coupe;
    const roEntete = () => ro() || lectureEntete !== ''; // l'enseignant choisi dans le module n'en modifie que la grille (1.2.8)
    const hors = () => new Set(promotions.flatMap((p) => p.hors));
    // toutes les semaines restent affichées ; celles où une promotion n'a pas cours sont grisées, en lecture seule (18/12/2026)
    const semaines = () => calendrier;
    const travaillees = () => { const h = hors(); return calendrier.filter((c) => !c[3] && !h.has(c[0])); };
    const absentes = (s) => promotions.filter((p) => p.hors.includes(s)).map((p) => p.nom);
    const seances = (filtre) => Object.entries(v).filter(([c, n]) => n && filtre(c.split('|'))).reduce((a, [, n]) => a + n, 0);
    const colonnes = () => { const c = []; enseignants.forEach((e) => types.forEach((t) => { if (e.t.has(t.id)) c.push({e, t}); })); return c; };
    const nomEns = (e) => e.id === SANS ? 'la colonne Autonomie' : e.id === POURVOIR ? 'la colonne À pourvoir' : e.nom;
    const position = (cle) => { const [s, e, t] = cle.split('|'); const ens = ensDe(Number(e)); return `${libS(s)} · ${ens ? ens.nom : '?'} · ${typeDe(Number(t)) ? libType(typeDe(Number(t))) : '?'}`; };
    const inputDe = (cle) => grille.querySelector(`input[data-cle="${cle}"]`);
    const elem = (r, c) => grille.querySelector(`input[data-r="${r}"][data-c="${c}"], button[data-r="${r}"][data-c="${c}"]`);
    const charge = (s) => {
        let h = 0;
        Object.entries(v).forEach(([c, n]) => { const [ss, , ty] = c.split('|'); const t = typeDe(Number(ty)); if (ss === s && t && n) h += n * t.duree / t.groupes; });
        if (identite.horsPresence) h = 0; // hors présence des élèves : ne compte pas dans leur charge (4.1.1)
        return {module: h, total: (autresModules[s] ?? 0) + h};
    };
    function annoncer(texte, fort) {
        const el = $(fort ? 'annonce-forte' : 'annonce');
        el.textContent = ''; setTimeout(() => { el.textContent = texte; }, 40);
    }

    // ---------- état d'enregistrement ----------
    function etat() {
        const e = $('etat');
        e.classList.toggle('ko', coupe);
        if (coupe) e.innerHTML = '<span class="pm-point ko"></span> ⛔ Non connecté : saisie suspendue';
        else if (attente.size) e.innerHTML = '<span class="pm-point encours"></span> Enregistrement…';
        else e.innerHTML = '<span class="pm-point ok"></span> Enregistré';
    }
    // ---------- enregistrement : chaque case seule, avec son numéro de version (T1) ----------
    // Une saisie part peu après la sortie de la case. On envoie ce qui diffère du dernier état confirmé par le serveur :
    // l'entête d'abord (types et enseignants créés reçoivent leur identifiant), puis les cases, puis les semaines.
    const RAFRAICHIR_MS = 5000, PLAFOND_DEFAUT = 35;
    const VIDE = {n: 0, salle: null, eval: false, grp: null, v: 0};
    const conflitsSem = new Map();    // semaine -> remarques et ordre enregistrés par quelqu'un d'autre, à départager
    const conflits = new Map();       // cle -> case enregistrée par quelqu'un d'autre, refusée pour la mienne
    let synchro = null, encore = false, minuterie = null;
    const plafondCommun = () => { const l = [...new Set(Object.values(plafonds))]; return l.length === 1 ? l[0] : null; };
    function envoyer(cle) {
        attente.add(cle);
        dernieres = [...dernieres.filter((x) => x !== cle), cle].slice(-2);
        etat(); decorer(cle); planifier();
    }
    function enregistrerSimple() { // entête, salle, remarques : même principe, sans marque de case
        attente.add('*'); etat(); planifier();
    }
    function planifier() { clearTimeout(minuterie); minuterie = setTimeout(synchroniser, 250); }
    async function appel(route, corps) {
        let r;
        try {
            r = await fetch(URLS[route], {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': JETON}, body: JSON.stringify(corps)});
        } catch (e) { const err = new Error('réseau'); err.reseau = true; throw err; }
        let d = null;
        try { d = await r.json(); } catch (e) { /* réponse vide ou page d'erreur */ }
        if (!r.ok) { const err = new Error(d?.erreur || `Erreur ${r.status}`); err.statut = r.status; err.donnees = d; err.reseau = r.status >= 500 && !d; throw err; }
        return d;
    }
    const etatLocal = (cle) => ({n: v[cle] || 0, salle: details[cle]?.salle || null, eval: !!details[cle]?.eval, grp: details[cle]?.grp ?? null});
    const memeCase = (a, b) => (a.n || 0) === (b.n || 0) && (a.salle || null) === (b.salle || null) && !!a.eval === !!b.eval && JSON.stringify(a.grp ?? null) === JSON.stringify(b.grp ?? null);
    function casesAEnvoyer() {
        const l = [];
        new Set([...Object.keys(v), ...Object.keys(details), ...Object.keys(base.cases)]).forEach((cle) => {
            if (conflits.has(cle)) return; // en attente du choix de l'utilisateur
            const loc = etatLocal(cle), b = base.cases[cle] || VIDE;
            if (!memeCase(loc, b)) l.push({cle, ...loc, v: b.v || 0});
        });
        return l;
    }
    const semaineLocale = (s) => ({plan: remarques[s]?.plan || '', peda: remarques[s]?.peda || '', cmtd: !!ordre[s]?.cmtd, tdtp: !!ordre[s]?.tdtp});
    const semaineBase = (s) => ({plan: base.remarques[s]?.plan || '', peda: base.remarques[s]?.peda || '', cmtd: !!base.ordre[s]?.cmtd, tdtp: !!base.ordre[s]?.tdtp});
    function semainesAEnvoyer() {
        return [...new Set([...Object.keys(remarques), ...Object.keys(ordre), ...Object.keys(base.remarques), ...Object.keys(base.ordre)])]
            .filter((s) => !conflitsSem.has(s) && JSON.stringify(semaineLocale(s)) !== JSON.stringify(semaineBase(s))).map((s) => ({s, ...semaineLocale(s)}));
    }
    function payloadEntete() {
        return {
            identite: {nomUsuel: identite.nomUsuel, nomEdt: identite.nomEdt, pole: identite.pole ?? null, couleur: identite.couleur, horsPresence: !!identite.horsPresence,
                codes: Object.fromEntries(identite.elements.map((el) => [el.id, el.codeApogee]))},
            promotions: promotions.map((p) => p.id),
            types: types.map((t) => ({id: t.id, type: t.type, duree: t.duree, salle: t.salle, dec: Object.fromEntries(promotions.filter((p) => t.dec?.[p.nom]).map((p) => [p.nom, t.dec[p.nom]])), reunir: !!t.reunir, porteuse: t.porteuse || null})),
            enseignants: enseignants.map((e) => ({id: e.id, personne: e.personne ?? null, t: types.filter((t) => e.t.has(t.id)).map((t) => t.id)})),
        };
    }
    // état du serveur -> écran ; base = ce que le serveur a confirmé
    function charger(E) {
        versionEntete = E.versionEntete; lecture = E.lecture || ''; lectureEntete = E.lectureEntete || ''; lectureAide = (E.lectureAide || '').replace(' : ', N + ': '); autreAnnee = E.autreAnnee;
        identite = structuredClone(E.identite); POLES = E.poles; SALLES = E.salles; TYPES_ENS = E.typesEnseignement;
        ELEMENTS = E.elements; maquette = ELEMENTS[0]?.heures || {};
        const parFormation = {}; ELEMENTS.forEach((el) => { if (el.formation) parFormation[el.formation] = el.code; });
        ELEMENT_DE = Object.fromEntries([...E.promotions, ...E.autresPromotions].map((p) => [p.nom, parFormation[p.formation]]));
        types = E.types.map((t) => ({...t, dec: {...t.dec}, groupes: 1}));
        enseignants = E.enseignants.map((e) => ({...e, t: new Set(e.t)}));
        autresEnseignants = E.autresEnseignants; promotions = E.promotions; autresPromotions = E.autresPromotions;
        DECOUPAGES = E.decoupages; calendrier = E.calendrier; autresModules = E.charge; plafonds = E.plafond; presents = E.presence;
        v = {}; details = {}; base.cases = {};
        Object.entries(E.cases).forEach(([cle, c]) => {
            if (c.n) v[cle] = c.n;
            const d = {}; if (c.salle) d.salle = c.salle; if (c.eval) d.eval = true; if (c.grp) d.grp = c.grp;
            if (Object.keys(d).length) details[cle] = d;
            base.cases[cle] = c;
        });
        remarques = {}; ordre = {};
        Object.entries(E.remarques).forEach(([s, r]) => { remarques[s] = {plan: r.plan, peda: r.peda}; ordre[s] = {cmtd: r.cmtd, tdtp: r.tdtp}; });
        base.remarques = structuredClone(remarques); base.ordre = structuredClone(ordre);
        majGroupes(); // un seul découpage possible : choisi d'office (il partira avec la prochaine modification de l'entête)
        base.entete = JSON.stringify(payloadEntete());
        nId = Math.max(PROVISOIRE, nId);
    }
    // recharge l'état du serveur en gardant mes saisies pas encore confirmées (identifiants provisoires remplacés)
    function rechargerGardantLocal(E, corres) {
        const cases = casesAEnvoyer(), sems = semainesAEnvoyer(), garderActif = actif;
        charger(E);
        const nouv = (table, id) => (corres?.[table]?.[id] ?? id);
        cases.forEach((x) => {
            const [s, e, t] = x.cle.split('|'), cle = k(s, nouv('enseignants', e), nouv('types', t));
            const ens = ensDe(Number(cle.split('|')[1])), ty = typeDe(Number(cle.split('|')[2]));
            if (!ens || !ty || !ens.t.has(ty.id)) return;
            if (x.n) v[cle] = x.n; else delete v[cle];
            const d = {}; if (x.salle) d.salle = x.salle; if (x.eval) d.eval = true; if (x.grp) d.grp = x.grp;
            if (Object.keys(d).length) details[cle] = d; else delete details[cle];
        });
        sems.forEach((x) => { remarques[x.s] = {plan: x.plan, peda: x.peda}; ordre[x.s] = {cmtd: x.cmtd, tdtp: x.tdtp}; });
        if (garderActif?.startsWith('c:')) { const [s, e, t] = garderActif.slice(2).split('|'); actif = 'c:' + k(s, nouv('enseignants', e), nouv('types', t)); }
    }
    async function synchroniser() {
        if (synchro || coupe) { encore = true; return; }
        synchro = (async () => {
            try {
                if (!roEntete() && JSON.stringify(payloadEntete()) !== base.entete) {
                    try {
                        const r = await appel('entete', {version: versionEntete, ...payloadEntete()});
                        rechargerGardantLocal(r.etat, r.correspondances); tout();
                    } catch (e) {
                        if (e.statut !== 409 && e.statut !== 422) throw e;
                        // entête modifiée entre-temps par quelqu'un d'autre, ou refusée : on repart de l'état du serveur
                        rechargerGardantLocal(e.donnees?.etat || await appel('etat', {actif}));
                        tout(); toast(`⚠ ${e.message}`);
                    }
                }
                const lot = casesAEnvoyer();
                if (lot.length && !ro()) {
                    const r = await appel('cases', {cases: lot});
                    lot.forEach((x) => {
                        if (x.cle in r.ok) { base.cases[x.cle] = {n: x.n, salle: x.salle, eval: x.eval, grp: x.grp, v: r.ok[x.cle]}; attente.delete(x.cle); nonConfirmees.delete(x.cle); }
                        else if (x.cle in r.conflits) conflitServeur(x.cle, r.conflits[x.cle]);
                        else if (x.cle in r.refus) refusServeur(x.cle, r.refus[x.cle]);
                        decorer(x.cle);
                    });
                    if (Object.keys(r.conflits).length || Object.keys(r.refus).length) calculer();
                }
                const sems = semainesAEnvoyer();
                if (sems.length && !ro()) {
                    const r = await appel('semaines', {semaines: sems.map((x) => ({...x, avant: semaineBase(x.s)}))});
                    Object.entries(r.conflits).forEach(([s, c]) => conflitSemaine(s, c));
                    sems.filter((x) => !(x.s in r.conflits)).forEach((x) => { base.remarques[x.s] = {plan: x.plan, peda: x.peda}; base.ordre[x.s] = {cmtd: x.cmtd, tdtp: x.tdtp}; });
                }
                [...attente].forEach((c) => { if (c === '*' || !casesAEnvoyer().some((x) => x.cle === c)) { attente.delete(c); if (c !== '*') decorer(c); } });
            } catch (e) {
                if (e.reseau) coupure();
                else if (e.statut === 403) { attente.clear(); toast(`⛔ ${e.message}`); rafraichir(true); }
                else { attente.clear(); toast(`⛔ Enregistrement impossible${N}: ${e.message}`); }
            } finally {
                synchro = null; etat();
                if (encore && !coupe) { encore = false; planifier(); }
            }
        })();
    }
    function appliquerServeur(cle, c, majInput) {
        if (c.n) v[cle] = c.n; else delete v[cle];
        const d = {}; if (c.salle) d.salle = c.salle; if (c.eval) d.eval = true; if (c.grp) d.grp = c.grp;
        if (Object.keys(d).length) details[cle] = d; else delete details[cle];
        const inp = inputDe(cle); if (inp && majInput) inp.value = affiche(v[cle]);
        decorer(cle);
    }
    // ma saisie arrive après celle de quelqu'un d'autre sur la même case : rien n'est écrasé, je choisis
    function conflitServeur(cle, c) {
        conflits.set(cle, c); attente.delete(cle);
        annoncer(`${c.par || 'Quelqu\'un'} a enregistré ${affiche(c.n) || 'vide'} dans ${position(cle)} avant vous : votre valeur n'est pas enregistrée.`, true);
        if (actif === 'c:' + cle) proposerConflit();
        else toast(`⚠ ${position(cle)}${N}: ${c.par || "quelqu'un"} a enregistré ${affiche(c.n) || 'vide'} avant vous. Choisissez la valeur à garder dans les alertes.`);
    }
    // même principe pour les remarques et l'ordre d'une semaine : les deux textes sont montrés, je choisis
    function conflitSemaine(s, c) {
        conflitsSem.set(s, c);
        const dit = (x) => [x.plan, x.peda].filter(Boolean).map((t) => `« ${t} »`).join(' ; ') || 'aucune remarque', b = $('b-remarque');
        b.innerHTML = `⚠ ${libS(s)}${N}: ${esc(c.par || "quelqu'un")} a modifié la semaine avant vous, votre version n'est pas enregistrée.<br>La sienne${N}: ${esc(dit(c))}<br>La vôtre${N}: ${esc(dit(semaineLocale(s)))}<br>
            <button type="button" class="pm-btn pm-petit" data-garder="mienne">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-garder="sienne">Prendre la sienne</button>`;
        b.hidden = false; annoncer(b.textContent, true); mesurer();
        b.querySelectorAll('[data-garder]').forEach((x) => x.addEventListener('click', () => {
            conflitsSem.delete(s); b.hidden = true; mesurer();
            const srv = {plan: c.plan, peda: c.peda}, ord = {cmtd: c.cmtd, tdtp: c.tdtp};
            base.remarques[s] = {...srv}; base.ordre[s] = {...ord};
            if (x.dataset.garder === 'sienne') { remarques[s] = srv; ordre[s] = ord; dessinerRem(s); calculer(); }
            enregistrerSimple(); majCellule();
            const [suivante] = conflitsSem; if (suivante) conflitSemaine(...suivante);
        }));
    }
    function proposerConflit() {
        const cle = actif?.startsWith('c:') ? actif.slice(2) : null, c = cle && conflits.get(cle); if (!c) return;
        message(`⚠ ${esc(c.par || "Quelqu'un")} a enregistré ${affiche(c.n) || 'vide'} dans cette case avant vous ; votre valeur n'est pas enregistrée.
            <button type="button" class="pm-btn pm-petit" id="c-mienne">Garder la mienne (${affiche(v[cle]) || 'vide'})</button>
            <button type="button" class="pm-btn pm-petit" id="c-sienne">Prendre la sienne (${affiche(c.n) || 'vide'})</button>`, 'attention', true);
        const garder = (e) => e.preventDefault();
        $('c-mienne').addEventListener('mousedown', garder); $('c-sienne').addEventListener('mousedown', garder);
        $('c-mienne').addEventListener('click', () => { conflits.delete(cle); base.cases[cle] = c; envoyer(cle); calculer(); message('✓ Votre valeur est enregistrée à la place.', 'succes', true); inputDe(cle)?.focus(); });
        $('c-sienne').addEventListener('click', () => { conflits.delete(cle); base.cases[cle] = c; appliquerServeur(cle, c, true); calculer(); message(`✓ Valeur gardée${N}: ${affiche(c.n) || 'vide'}.`, 'succes', true); inputDe(cle)?.focus(); inputDe(cle)?.select(); });
    }
    function refusServeur(cle, raison) {
        attente.delete(cle); appliquerServeur(cle, base.cases[cle] || VIDE, true);
        toast(`⛔ ${position(cle)}${N}: refusé, ${raison}.`);
    }
    // ---------- coupure : la saisie est suspendue, les saisies non confirmées sont renvoyées à la reconnexion ----------
    function coupure() {
        if (coupe) return;
        coupe = true;
        casesAEnvoyer().forEach((x) => { nonConfirmees.add(x.cle); attente.delete(x.cle); });
        attente.clear();
        const l = [...nonConfirmees], n = l.length;
        $('b-coupe').innerHTML = `⛔ <strong>Connexion perdue${N}: la saisie est suspendue.</strong> ${n ? `${n === 1 ? "Votre dernière saisie n'est pas confirmée" : `Vos ${n} dernières saisies ne sont pas confirmées`} (${l.slice(0, 4).map((c) => esc(position(c))).join(' ; ')}${n > 4 ? '…' : ''})${N}: ${n === 1 ? 'elle sera renvoyée' : 'elles seront renvoyées'} à la reconnexion. ` : ''}Reconnexion en cours…`;
        $('b-coupe').hidden = false; $('b-reco').hidden = true;
        annoncer($('b-coupe').textContent, true);
        tout();
    }
    function reconnecte() {
        coupe = false;
        const n = nonConfirmees.size;
        $('b-coupe').hidden = true;
        $('b-reco').textContent = `✓ Connexion rétablie${n ? `${N}: ${n === 1 ? '1 saisie renvoyée' : n + ' saisies renvoyées'}` : ''}.`;
        $('b-reco').hidden = false; annoncer($('b-reco').textContent);
        setTimeout(() => { $('b-reco').hidden = true; mesurer(); }, 6000);
        nonConfirmees.forEach((c) => attente.add(c)); nonConfirmees.clear();
        tout(); planifier();
    }
    // ---------- rafraîchissement : saisies des autres, présence ; la case où je suis part avec la demande ----------
    async function rafraichir(force) {
        if ((document.hidden && !coupe && !force) || (synchro && !coupe)) return;
        try {
            const E = await appel('etat', {actif});
            if (coupe) reconnecte();
            fusionner(E, force === true);
        } catch (e) {
            if (e.reseau) coupure();
            else if (e.statut === 404 && lecture !== 'module supprimé') { lecture = 'module supprimé'; lectureAide = 'Quelqu\'un vient de le supprimer : revenez à la liste des modules.'; attente.clear(); tout(); } // 3.3.1
        }
    }
    function fusionner(E, toutRecharger) {
        presents = E.presence; dessinerAvatars();
        const enteteLocale = JSON.stringify(payloadEntete()) !== base.entete;
        if (toutRecharger || ((E.versionEntete !== versionEntete || (E.lecture || '') !== lecture || (E.lectureEntete || '') !== lectureEntete) && !enteteLocale && !synchro)) {
            const avant = versionEntete; rechargerGardantLocal(E); tout();
            if (E.versionEntete !== avant) toast(`ⓘ L'entête du module vient d'être modifiée par une autre personne${N}: l'écran est à jour.`);
            return;
        }
        autresModules = E.charge; plafonds = E.plafond; ELEMENTS = E.elements;
        let change = false;
        new Set([...Object.keys(E.cases), ...Object.keys(base.cases)]).forEach((cle) => {
            const srv = E.cases[cle] || VIDE, b = base.cases[cle] || VIDE;
            if ((srv.v || 0) === (b.v || 0)) return;
            if (!memeCase(etatLocal(cle), b)) return; // ma saisie part au prochain envoi : le serveur signalera le conflit
            const inp = inputDe(cle), enSaisie = inp && actif === 'c:' + cle && inp.dataset.mode;
            const avant = v[cle] || 0;
            base.cases[cle] = srv; change = true;
            appliquerServeur(cle, srv, !enSaisie);
            if (enSaisie) { // enregistré par quelqu'un d'autre pendant que je tape : je choisis
                conflit = {cle, sienne: srv.n};
                message(`⚠ ${esc(srv.par || "Quelqu'un")} vient d'enregistrer ${affiche(srv.n) || 'vide'} dans cette case pendant votre saisie.
                    <button type="button" class="pm-btn pm-petit" id="c-mienne">Garder la mienne (${esc(inp.value) || 'vide'})</button>
                    <button type="button" class="pm-btn pm-petit" id="c-sienne">Prendre la sienne (${affiche(srv.n) || 'vide'})</button>`, 'attention', true);
                annoncer(`${srv.par || "Quelqu'un"} a enregistré ${affiche(srv.n) || 'vide'} dans la case que vous modifiez.`);
                const garder = (e) => e.preventDefault();
                $('c-mienne').addEventListener('mousedown', garder); $('c-sienne').addEventListener('mousedown', garder);
                $('c-mienne').addEventListener('click', () => { conflit = null; valider(inp); message('✓ Votre valeur est gardée.', 'succes', true); inp.focus(); });
                $('c-sienne').addEventListener('click', () => { conflit = null; inp.value = affiche(srv.n); inp.dataset.mode = ''; decorer(cle); message(`✓ Valeur gardée${N}: ${affiche(srv.n) || 'vide'}.`, 'succes', true); inp.focus(); inp.select(); });
            } else if (inp) {
                const td = inp.closest('td'); td.classList.add('pm-flash'); setTimeout(() => td.classList.remove('pm-flash'), 1100);
                if (actif === 'c:' + cle) message(`ⓘ ${esc(srv.par || "Quelqu'un")} vient de modifier cette case${N}: ${affiche(avant) || 'vide'} → ${affiche(srv.n) || 'vide'}.`, 'info', true);
                annoncer(`${srv.par || "Quelqu'un"} a modifié ${position(cle)} : ${affiche(srv.n) || 'vide'}.`);
            }
        });
        // remarques et ordre des semaines : appliqués s'ils ne sont pas en cours de modification ici
        new Set([...Object.keys(E.remarques), ...Object.keys(base.remarques), ...Object.keys(base.ordre)]).forEach((s) => {
            const r = E.remarques[s] || {plan: '', peda: '', cmtd: false, tdtp: false};
            const srv = {plan: r.plan || '', peda: r.peda || '', cmtd: !!r.cmtd, tdtp: !!r.tdtp};
            if (JSON.stringify(srv) === JSON.stringify(semaineBase(s)) || JSON.stringify(semaineLocale(s)) !== JSON.stringify(semaineBase(s))) return;
            if (actif === 'r:' + s && ['rem-plan', 'rem-peda'].includes(document.activeElement?.id)) return;
            remarques[s] = {plan: srv.plan, peda: srv.peda}; ordre[s] = {cmtd: srv.cmtd, tdtp: srv.tdtp};
            base.remarques[s] = {...remarques[s]}; base.ordre[s] = {...ordre[s]};
            dessinerRem(s); change = true;
        });
        marquerAutre(); calculer();
        if (change && actif?.startsWith('c:') && !$('cellule').contains(document.activeElement)) majCellule();
    }
    // ---------- confirmation ancrée à l'élément cliqué, une seule à la fois ----------
    let ctxConfirm = null;
    function confirmer({ancre, titre, html, boutons}) {
        fermerConfirm(false);
        const c = $('confirm'), corps = $('entete-corps');
        c.innerHTML = `<p class="pm-confirm-titre" id="confirm-titre"><span aria-hidden="true">⚠ </span>${esc(titre)}</p>${html}<div class="pm-confirm-actions"></div>`;
        boutons.forEach((b) => {
            const bt = document.createElement('button'); bt.type = 'button'; bt.className = 'pm-btn ' + (b.cls || ''); bt.textContent = b.lib;
            bt.addEventListener('click', () => { fermerConfirm(false); b.action?.(); });
            c.querySelector('.pm-confirm-actions').append(bt);
        });
        [...corps.querySelectorAll('button, select, input'), ...$('onglets').querySelectorAll('button')].forEach((x) => { if (!c.contains(x)) { x.dataset.avant = x.disabled ? '1' : ''; x.disabled = true; } });
        c.hidden = false;
        const ra = ancre.getBoundingClientRect(), rc = corps.getBoundingClientRect();
        c.style.top = (ra.bottom - rc.top + corps.scrollTop + 4) + 'px';
        c.style.left = Math.max(8, Math.min(ra.left - rc.left - 8, rc.width - c.offsetWidth - 8)) + 'px';
        ctxConfirm = {ancre};
        (c.querySelector('.pm-leger') || c.querySelector('button')).focus(); // un Entrée réflexe n'applique rien
    }
    function fermerConfirm(rendreFocus) {
        if (!ctxConfirm) return;
        const c = $('confirm'); c.hidden = true;
        [...$('entete-corps').querySelectorAll('button, select, input'), ...$('onglets').querySelectorAll('button')].forEach((x) => { if (!c.contains(x) && 'avant' in x.dataset) { x.disabled = x.dataset.avant === '1'; delete x.dataset.avant; } });
        if (rendreFocus) ctxConfirm.ancre.focus();
        ctxConfirm = null;
    }
    $('confirm').addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); fermerConfirm(true); } });

    // ---------- annulation juste après un retrait ----------
    const photo = () => structuredClone({types, enseignants, autresEnseignants, promotions, autresPromotions, v, details});
    function restaurer(p) { ({types, enseignants, autresEnseignants, promotions, autresPromotions, v, details} = p); }
    let minuterieToast;
    function toast(texte, snap) {
        const t = $('toast');
        t.innerHTML = `<span>${esc(texte)}</span>`; // texte seul : les noms saisis n'y deviennent jamais du HTML
        if (snap) {
            const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Annuler';
            b.addEventListener('click', () => { if (typeof snap === 'function') snap(); else restaurer(snap); t.hidden = true; enregistrerSimple(); tout(); annoncer('Modification annulée.'); elementActif()?.focus({preventScroll: true}); });
            t.append(b);
        }
        t.hidden = false; annoncer(texte);
        clearTimeout(minuterieToast); minuterieToast = setTimeout(() => { t.hidden = true; }, 10000);
    }

    // retrait qui ferait perdre des séances : nombre, semaines, « Vider d'abord », « Retirer quand même »
    function retrait(ancre, quoi, filtre, faire) {
        const cles = Object.keys(v).filter((c) => v[c] && filtre(c.split('|')));
        const n = cles.reduce((a, c) => a + v[c], 0);
        if (!n) { const snap = photo(); faire(); enregistrerSimple(); tout(); toast(`Retiré : ${quoi}.`, snap); return; }
        const sems = [...new Set(cles.map((c) => c.split('|')[0]))];
        confirmer({
            ancre, titre: `Retirer ${quoi} ?`,
            html: `<p><strong>${pluriel(n, 'séance planifiée serait supprimée', 'séances planifiées seraient supprimées')}</strong>, sur ${sems.length > 1 ? sems.length + ' semaines' : '1 semaine'} : ${sems.map(libS).join(', ')}.</p>
                   <p class="pm-discret">${presents.length ? `${esc(presents.map((p) => p.nom).join(', '))} ${presents.length > 1 ? 'verront' : 'verra'} ce retrait. ` : ''}Vous pourrez l'annuler juste après.</p>`,
            boutons: [
                {lib: "Vider d'abord", action: () => { aVider = new Set(cles); tout(); allerCle(cles[0]); message(`Les ${cles.length} cases concernées par le retrait de ${esc(quoi)} sont encadrées en pointillés : videz-les, puis retirez-le.`, 'info', true); }},
                {lib: 'Retirer quand même', cls: 'pm-danger', action: () => { const snap = photo(); faire(); aVider.clear(); enregistrerSimple(); tout(); toast(`Retiré : ${quoi} (${pluriel(n, 'séance supprimée', 'séances supprimées')}).`, snap); }},
                {lib: 'Annuler', cls: 'pm-leger', action: () => ancre.focus()},
            ],
        });
    }
    function boutonRetirer(titre, action) {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'pm-btn pm-petit pm-danger pm-edit pm-ctrl';
        b.textContent = '×'; b.title = titre; b.setAttribute('aria-label', titre);
        b.addEventListener('click', () => action(b));
        return b;
    }

    // ---------- entête ----------
    function dessinerPromos() {
        const ul = $('promos'); ul.innerHTML = '';
        promotions.forEach((p, i) => {
            const li = document.createElement('li');
            const pastille = p.etat === 'verrouillée' ? '<span class="pm-pastille info">🔒 verrouillée</span>' : p.etat === 'fermée' ? '<span class="pm-pastille info">ⓘ fermée</span>' : '<span class="pm-pastille succes">✓ ouverte</span>';
            li.innerHTML = `<span class="pm-ens-nom">${esc(p.nom)}</span>${pastille}<span class="pm-actions-ligne"></span>`;
            li.querySelector('.pm-actions-ligne').append(boutonRetirer(`Retirer la promotion ${p.nom}`, (b) => {
                if (promotions.length === 1) { confirmer({ancre: b, titre: 'Une promotion au moins', html: '<p>Un module garde au moins une promotion : ajoutez-en une autre avant de retirer celle-ci.</p>', boutons: [{lib: 'Compris', action: () => b.focus()}]}); return; }
                const snap = photo(); promotions.splice(i, 1); autresPromotions.push(p); enregistrerSimple(); tout();
                toast(`Promotion ${p.nom} retirée : sa charge n'inclut plus ce module.`, snap);
            }));
            ul.append(li);
        });
        $('promo-choix').innerHTML = autresPromotions.map((p) => `<option>${esc(p.nom)}</option>`).join('');
        $('promo-ajout').disabled = !autresPromotions.length;
    }
    $('promo-ajout').addEventListener('click', (ev) => {
        const p = autresPromotions.find((x) => x.nom === $('promo-choix').value); if (!p) return;
        const actuelles = new Set(travaillees().map((c) => c[0]));
        const perdues = p.hors.filter((s) => actuelles.has(s));
        const n = seances(([s]) => perdues.includes(s));
        const faire = () => {
            const snap = photo(); autresPromotions.splice(autresPromotions.indexOf(p), 1); promotions.push(p); enregistrerSimple(); tout(); toast(`Promotion ${p.nom} ajoutée.`, snap);
            const n = types.filter((t) => t.sansDecoupage).length, m = $('promo-msg');
            m.className = n ? 'pm-msg bloquant' : 'pm-msg'; m.innerHTML = n ? `⛔ ${pluriel(n, 'découpage à choisir', 'découpages à choisir')} pour ${esc(p.nom)}. <button type="button" class="pm-lien" data-vers="types">→ Choisir dans Types de séance</button>` : '';
        };
        if (!perdues.length) { faire(); return; }
        confirmer({
            ancre: ev.currentTarget, titre: `Ajouter ${p.nom} au module ?`,
            // à maquetter plus tard : proposer une correspondance de semaines (règle 3.4.5)
            html: `<p>On ne place des séances que sur les semaines où <strong>toutes</strong> les promotions du module ont cours. ${esc(p.nom)} n'a pas cours en ${perdues.map(libS).join(' et ')} (période en entreprise) : ${perdues.length > 1 ? 'ces semaines resteraient' : 'cette semaine resterait'} dans la grille, mais grisée${perdues.length > 1 ? 's' : ''} et en lecture seule.</p>
                   ${n ? `<p><strong>${pluriel(n, 'séance est déjà placée', 'séances sont déjà placées')}</strong> sur ${perdues.length > 1 ? 'ces semaines' : 'cette semaine'}. Elles ne seraient pas supprimées et resteraient visibles, signalées « à replacer » dans les alertes, pour être déplacées sur d'autres semaines.</p>` : ''}`,
            boutons: [{lib: 'Ajouter quand même', cls: 'pm-principal', action: faire}, {lib: 'Annuler', cls: 'pm-leger', action: () => $('promo-ajout').focus()}],
        });
    });

    function dessinerTypes() {
        const tb = $('types'); tb.innerHTML = ''; dessinerAjoutType();
        $('types-tete').innerHTML = `<tr><th scope="col">Type</th><th scope="col">Durée</th>${promotions.map((p) => `<th scope="col">${esc(p.nom)}</th>`).join('')}${promotions.length > 1 && regleCommuns === 'choix' ? '<th scope="col">Réunir · promotion qui porte</th>' : ''}<th scope="col" class="pm-droite">Groupes</th><th scope="col">Salle par défaut</th><th scope="col"><span class="pm-sr">Retirer</span></th></tr>`;
        types.forEach((t, i) => {
            const tr = document.createElement('tr');
            const choixReunir = promotions.length > 1 && regleCommuns === 'choix', compo = composition(t);
            tr.innerHTML = `<th scope="row"><span class="pm-type-pastille" style="--pm-teinte: ${teinte(t)}">${esc(libType(t))}</span></th>
                <td><select class="pm-ctrl" data-k="duree" aria-label="Durée du ${esc(libType(t))}">${dureesDe(t.type, t.duree).map((d) => `<option value="${d}" ${d === t.duree ? 'selected' : ''}>${fmt(d)} h</option>`).join('')}</select></td>
                ${promotions.map((p) => { const ds = decoupagesDe(p.nom, t.type); return `<td class="pm-dec">${ds.length
                    ? `<select class="pm-ctrl" data-promo="${esc(p.nom)}" aria-label="Découpage du ${esc(libType(t))} pour ${esc(p.nom)}">${t.dec[p.nom] ? '' : '<option value="" selected>— à choisir —</option>'}${ds.map((x) => `<option value="${esc(x.nom)}" ${x.nom === t.dec[p.nom] ? 'selected' : ''}>${esc(x.nom)} · ${x.n} gr.</option>`).join('')}</select>${t.dec[p.nom] ? '' : `<span class="pm-msg attention">⚠ ${ds.length} découpages ${esc(t.type)}${N}: à choisir</span>`}`
                    : `<span class="pm-msg bloquant">⛔ aucun découpage ${esc(t.type)}</span> <span class="pm-discret">à créer dans la page de la promotion</span>`}</td>`; }).join('')}
                ${choixReunir ? `<td class="pm-reunir"><input type="checkbox" class="pm-ctrl" data-k="reunir" ${t.reunir ? 'checked' : ''} aria-label="Réunir les promotions pour le ${esc(libType(t))}">
                    <select class="pm-ctrl" data-k="porteuse" ${t.reunir ? '' : 'disabled'} title="Promotion qui porte la séance quand les promotions sont réunies : ses heures comptent sur l'élément de sa maquette" aria-label="Promotion qui porte le ${esc(libType(t))}">${promotions.map((p) => `<option ${p.nom === (t.porteuse || promotions[0].nom) ? 'selected' : ''}>${esc(p.nom)}</option>`).join('')}</select></td>` : ''}
                <td class="pm-dec-total">${t.sansDecoupage ? '<span class="pm-discret">—</span>' : `<details class="pm-compo"><summary><strong>${t.groupes} gr.</strong>${promotions.length > 1 ? ` <span class="pm-discret">${reunit(t) ? 'réunies' : 'additionnés'}</span>` : ''}</summary>
                    <ol>${compo.lignes.map((l) => `<li>${l}</li>`).join('')}</ol>${compo.inegal ? `<p class="pm-msg attention">⚠ Nombres de groupes différents${N}: certains groupes ne sont pas réunis.</p>` : ''}</details>`}</td>
                <td><select class="pm-ctrl" data-k="salle" aria-label="Salle par défaut du ${esc(libType(t))}">${SALLES.map((x) => `<option ${x === t.salle ? 'selected' : ''}>${esc(x)}</option>`).join('')}</select></td><td></td>`;
            const sd = tr.querySelector('[data-k=duree]');
            sd.addEventListener('change', () => {
                const nd = Number(sd.value), ancien = libType(t);
                if (types.some((x) => x !== t && x.type === t.type && x.duree === nd && decRef(x) === decRef(t))) {
                    sd.value = t.duree; $('type-msg').className = 'pm-msg attention';
                    $('type-msg').textContent = `⚠ ${t.type} ${fmt(nd)} h avec le découpage «${N}${decRef(t)}${N}» existe déjà${N}: la durée n'a pas été changée.`; return;
                }
                const n = seances(([s, , ty]) => Number(ty) === t.id && !hors().has(s));
                const avant = n * t.duree / t.groupes, apres = n * nd / t.groupes;
                sd.value = t.duree;
                const faire = () => { const snap = photo(); t.duree = nd; enregistrerSimple(); tout(); toast(`${ancien} devient ${libType(t)}.`, snap); };
                if (!n) { faire(); return; }
                confirmer({
                    ancre: sd, titre: `Passer le ${ancien} à ${fmt(nd)} h ?`,
                    html: `<p>Les ${pluriel(n, 'séance planifiée', 'séances planifiées')} représenteront <strong>${fmt(apres)} h étudiant</strong> au lieu de ${fmt(avant)} h (maquette ${t.type} : ${maquette[t.type] ?? 0} h).</p>`,
                    boutons: [{lib: 'Changer la durée', cls: 'pm-principal', action: faire}, {lib: 'Annuler', cls: 'pm-leger', action: () => sd.focus()}],
                });
            });
            // changer de découpage : si le nombre de groupes change et que des séances existent, on montre l'effet avant
            const changerGroupes = (ctrl, appliquer, annuler) => {
                const avantN = t.groupes, essai = structuredClone({dec: t.dec, reunir: t.reunir});
                appliquer(); const apresN = groupesDe(t); t.dec = essai.dec; t.reunir = essai.reunir; annuler();
                const n = seances(([s, , ty]) => Number(ty) === t.id && !hors().has(s));
                const faire = () => { const snap = photo(); appliquer(); enregistrerSimple(); tout(); toast(`${libType(t)} : ${apresN} groupes au lieu de ${avantN}.`, snap); };
                if (!n || apresN === avantN || !apresN) { faire(); return; }
                confirmer({
                    ancre: ctrl, titre: `${libType(t)} : passer à ${apresN} groupes ?`,
                    html: `<p>Les ${pluriel(n, 'séance planifiée', 'séances planifiées')} représenteront <strong>${fmt(n * t.duree / apresN)} h étudiant</strong> au lieu de ${fmt(n * t.duree / avantN)} h (maquette ${t.type} : ${maquette[t.type] ?? 0} h). Chaque groupe devra avoir le même nombre de séances.</p>`,
                    boutons: [{lib: 'Changer de découpage', cls: 'pm-principal', action: faire}, {lib: 'Annuler', cls: 'pm-leger', action: () => ctrl.focus()}],
                });
            };
            tr.querySelectorAll('select[data-promo]').forEach((sel) => sel.addEventListener('change', () => {
                const choix = sel.value; sel.value = t.dec[sel.dataset.promo] ?? ''; if (!choix) return;
                if (sel.dataset.promo === promotions[0].nom && types.some((x) => x !== t && x.type === t.type && x.duree === t.duree && decRef(x) === choix)) {
                    $('type-msg').className = 'pm-msg attention'; $('type-msg').textContent = `⚠ ${t.type} ${fmt(t.duree)} h avec le découpage «${N}${choix}${N}» existe déjà dans ce module${N}: découpage non changé.`; return;
                }
                changerGroupes(sel, () => { t.dec[sel.dataset.promo] = choix; }, () => {});
            }));
            tr.querySelector('[data-k=porteuse]')?.addEventListener('change', (e) => { t.porteuse = e.target.value; enregistrerSimple(); });
            const cr = tr.querySelector('[data-k=reunir]');
            if (cr) cr.addEventListener('change', () => { const oui = cr.checked; cr.checked = !oui; changerGroupes(cr, () => { t.reunir = oui; }, () => {}); });
            tr.querySelector('[data-k=salle]').addEventListener('change', (e) => { t.salle = e.target.value; enregistrerSimple(); tout(); });
            tr.lastElementChild.append(boutonRetirer(`Retirer le ${libType(t)}`, (b) => retrait(b, `le ${libType(t)}${(() => { const l = enseignants.filter((e) => e.t.has(t.id)).map(nomEns); return l.length ? `, décoché pour ${l.join(', ')}` : ''; })()}`, ([, , ty]) => Number(ty) === t.id,
                () => { Object.keys(v).forEach((c) => { if (Number(c.split('|')[2]) === t.id) delete v[c]; }); enseignants.forEach((e) => e.t.delete(t.id)); types.splice(types.indexOf(t), 1); })));
            tb.append(tr);
        });
    }
    // durées standard du type (1.5.4) ; celle déjà choisie reste, même si elle n'est plus proposée
    function dureesDe(type, gardee) { const l = (TYPES_ENS.find((x) => x.type === type)?.durees ?? []).map(Number); return gardee && !l.includes(gardee) ? [...l, gardee].sort((a, b) => a - b) : l; }
    function dessinerAjoutType() {
        const c = $('type-choix'), l = TYPES_ENS.map((x) => x.type), v = l.includes(c.value) ? c.value : l.includes('TP') ? 'TP' : l[0], d = Number($('duree-choix').value), ds = dureesDe(v);
        c.innerHTML = l.map((x) => `<option${x === v ? ' selected' : ''}>${esc(x)}</option>`).join('');
        $('duree-choix').innerHTML = ds.map((x) => `<option value="${x}"${x === (ds.includes(d) ? d : ds[0]) ? ' selected' : ''}>${fmt(x)} h</option>`).join('');
    }
    $('type-choix').addEventListener('change', dessinerAjoutType);
    $('type-ajout').addEventListener('click', () => {
        const type = $('type-choix').value, duree = Number($('duree-choix').value), msg = $('type-msg');
        // même couple déjà présent : le nouveau type prend un découpage encore libre de la première promotion
        const memes = types.filter((t) => t.type === type && t.duree === duree);
        let dec = {};
        if (memes.length) {
            const libre = decoupagesDe(promotions[0].nom, type).find((d) => !memes.some((t) => decRef(t) === d.nom));
            if (!libre) { msg.className = 'pm-msg attention'; msg.textContent = `⚠ ${type} ${fmt(duree)} h existe déjà avec chaque découpage ${type} de ${promotions[0].nom}.`; return; }
            dec = {[promotions[0].nom]: libre.nom};
        }
        types.push({id: ++nId, type, duree, groupes: 1, dec, reunir: type === 'CM' || type === 'Contrôle', salle: ['CM', 'Contrôle'].includes(type) && SALLES.includes('Amphi') ? 'Amphi' : SALLES.includes(type) ? type : SALLES[0]});
        enregistrerSimple(); tout();
        msg.className = 'pm-msg info'; msg.innerHTML = `ⓘ ${esc(type)} ${fmt(duree)} h ajouté. <button type="button" class="pm-lien" data-vers="ens">→ Le cocher pour les enseignants qui l'assurent</button>`;
    });

    let nouvelEns = null;
    function dessinerEnseignants() {
        const ul = $('enseignants'); ul.innerHTML = '';
        enseignants.forEach((e, i) => {
            const li = document.createElement('li');
            if (e.id === nouvelEns) li.classList.add('pm-nouveau');
            const monter = document.createElement('button'), descendre = document.createElement('button');
            [[monter, '▲', -1, 'Monter'], [descendre, '▼', 1, 'Descendre']].forEach(([b, txt, d, lib]) => {
                b.type = 'button'; b.className = 'pm-btn pm-petit pm-leger pm-edit pm-ctrl'; b.textContent = txt; b.setAttribute('aria-label', `${lib} ${nomEns(e)}`); b.title = `${lib} dans la liste et dans la grille`;
                const j = i + d;
                b.disabled = special(e.id) || j < 0 || j >= enseignants.length || special(enseignants[j].id);
                b.addEventListener('click', () => { enseignants.splice(i, 1); enseignants.splice(j, 0, e); enregistrerSimple(); tout(); $('enseignants').children[j]?.querySelector(`[aria-label^="${lib}"]`)?.focus(); });
            });
            li.append(monter, descendre);
            const nom = document.createElement('span'); nom.className = 'pm-ens-nom' + (e.id === SANS ? ' sans' : e.id === POURVOIR ? ' pourvoir' : ''); nom.textContent = e.nom; nom.title = e.complet || e.nom; li.append(nom);
            const puces = document.createElement('span'); puces.className = 'pm-puces';
            types.forEach((t) => {
                const lab = document.createElement('label'); lab.className = 'pm-puce' + (e.t.has(t.id) ? ' on' : '');
                const cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'pm-ctrl'; cb.checked = e.t.has(t.id);
                cb.setAttribute('aria-label', `${libType(t)} — ${e.nom}`);
                cb.addEventListener('change', () => {
                    if (cb.checked) { e.t.add(t.id); nouvelEns = null; enregistrerSimple(); tout(); grille.querySelector(`th.pm-type[data-ens="${e.id}"]`)?.scrollIntoView({block: 'nearest', inline: 'nearest'}); return; }
                    cb.checked = true;
                    retrait(cb, `le ${libType(t)} de ${nomEns(e)}`, ([, ee, tt]) => Number(ee) === e.id && Number(tt) === t.id,
                        () => { e.t.delete(t.id); Object.keys(v).forEach((c) => { const [, ee, tt] = c.split('|'); if (Number(ee) === e.id && Number(tt) === t.id) delete v[c]; }); });
                });
                lab.append(cb, document.createTextNode(libType(t))); puces.append(lab);
            });
            li.append(puces);
            const actions = document.createElement('span'); actions.className = 'pm-actions-ligne';
            if (e.id !== SANS) {
                const rb = document.createElement('button'); rb.type = 'button'; rb.className = 'pm-btn pm-petit pm-edit pm-ctrl'; rb.textContent = e.id === POURVOIR ? 'Attribuer…' : 'Remplacer…';
                rb.title = e.id === POURVOIR ? 'Attribuer les séances à pourvoir à la personne trouvée' : `Remplacer ${e.nom} par une autre personne en gardant ses séances`;
                rb.addEventListener('click', () => ouvrirRemplacement(li, e, rb));
                actions.append(rb);
            }
            actions.append(boutonRetirer(`Retirer ${nomEns(e)}`, (b) => retrait(b, nomEns(e), ([, ee]) => Number(ee) === e.id,
                () => { Object.keys(v).forEach((c) => { if (Number(c.split('|')[1]) === e.id) delete v[c]; }); enseignants.splice(enseignants.indexOf(e), 1); if (!special(e.id)) autresEnseignants.push({id: e.personne, nom: e.nom, complet: e.complet, f: true}); })));
            li.append(actions);
            if (e.id === nouvelEns) { const p = document.createElement('span'); p.className = 'pm-msg info'; p.style.flexBasis = '100%'; p.textContent = 'ⓘ Cochez ses types de séance : ses colonnes apparaîtront dans la grille.'; li.append(p); }
            ul.append(li);
        });
        const options = optionsPersonnes();
        if (!enseignants.some((e) => e.id === POURVOIR)) options.push('<option value="__pourvoir">À pourvoir (enseignant à trouver)</option>');
        if (!enseignants.some((e) => e.id === SANS)) options.push('<option value="__sans">Autonomie (sans enseignant)</option>');
        $('ens-choix').innerHTML = options.join('');
        $('ens-ajout').disabled = !options.length;
        $('ens-tous').hidden = toutLeMonde || !autresEnseignants.some((x) => !x.f);
    }
    // d'abord les personnes de la formation porteuse ; « Chercher quelqu'un d'autre » ajoute toutes les autres (3.4.4)
    function optionsPersonnes() {
        const op = (x) => `<option value="${x.id}">${esc(x.complet)}</option>`, ici = autresEnseignants.filter((x) => x.f).map(op), ailleurs = autresEnseignants.filter((x) => !x.f).map(op);
        return !toutLeMonde || !ailleurs.length ? ici : [`<optgroup label="Dans la formation">${ici.join('')}</optgroup>`, `<optgroup label="Autres personnes, ajoutées à la formation">${ailleurs.join('')}</optgroup>`];
    }
    $('ens-tous').addEventListener('click', () => {
        toutLeMonde = true; dessinerEnseignants(); const s = $('ens-choix');
        s.value = autresEnseignants.find((x) => !x.f)?.id ?? s.value; s.focus();
    });
    function ouvrirRemplacement(li, e, bouton) {
        if (li.querySelector('.pm-remplacer')) return;
        const n = seances(([, ee]) => Number(ee) === e.id);
        const f = document.createElement('div'); f.className = 'pm-remplacer';
        const attribuer = e.id === POURVOIR;
        f.innerHTML = `<label>${attribuer ? 'Attribuer les séances à pourvoir à' : `Remplacer ${esc(e.nom)} par`} <select>${optionsPersonnes().join('')}</select></label>
            <button type="button" class="pm-btn pm-principal">${attribuer ? 'Attribuer' : 'Remplacer'}</button><button type="button" class="pm-btn pm-leger">Annuler</button>
            ${!toutLeMonde && autresEnseignants.some((x) => !x.f) ? '<button type="button" class="pm-lien">Chercher quelqu\'un d\'autre</button>' : ''}
            <span class="pm-discret">Ses ${pluriel(n, 'séance', 'séances')} et ses types de séance passent à la personne choisie.</span>`;
        const [ok, non, tous] = f.querySelectorAll('button'), sel = f.querySelector('select');
        ok.disabled = !sel.options.length;
        tous?.addEventListener('click', () => { toutLeMonde = true; sel.innerHTML = optionsPersonnes().join(''); tous.remove(); ok.disabled = false; sel.value = autresEnseignants.find((x) => !x.f).id; sel.focus(); });
        non.addEventListener('click', () => { f.remove(); bouton.focus(); });
        f.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') { f.remove(); bouton.focus(); } });
        ok.addEventListener('click', () => {
            // la colonne garde son identifiant : seule la personne change, avec ses séances (3.4.4) ;
            // « Attribuer » une colonne à pourvoir (3.5.11) : le serveur en fait une colonne ordinaire et renvoie son identifiant
            const snap = photo(), ancien = e.nom, p = autresEnseignants.find((x) => String(x.id) === sel.value), nouveau = p.nom;
            autresEnseignants.splice(autresEnseignants.indexOf(p), 1); if (!attribuer) autresEnseignants.push({id: e.personne, nom: e.nom, complet: e.complet, f: true});
            e.personne = p.id; e.nom = p.nom; e.complet = p.complet;
            if (attribuer) { enseignants.splice(enseignants.indexOf(e), 1); const pos = enseignants.findIndex((x) => special(x.id) && x !== e); enseignants.splice(pos < 0 ? enseignants.length : pos, 0, e); }
            enregistrerSimple(); tout();
            toast(attribuer ? `Séances à pourvoir attribuées à ${nouveau}${N}: ${pluriel(n, 'séance', 'séances')}.` : `${ancien} remplacé par ${nouveau} : ${pluriel(n, 'séance conservée', 'séances conservées')}.`, snap);
        });
        li.append(f); sel.focus();
    }
    $('ens-ajout').addEventListener('click', () => {
        const n = $('ens-choix').value; if (!n) return;
        if (n === '__sans') { enseignants.push({...ENS_SANS(), personne: null}); nouvelEns = SANS; }
        else if (n === '__pourvoir') { const pos = enseignants.findIndex((e) => e.id === SANS); enseignants.splice(pos < 0 ? enseignants.length : pos, 0, {...ENS_POURVOIR(), personne: null}); nouvelEns = POURVOIR; }
        else {
            const p = autresEnseignants.find((x) => String(x.id) === n);
            autresEnseignants.splice(autresEnseignants.indexOf(p), 1);
            const pos = enseignants.findIndex((e) => special(e.id));
            enseignants.splice(pos < 0 ? enseignants.length : pos, 0, {id: ++nId, personne: p.id, nom: p.nom, complet: p.complet, t: new Set()}); nouvelEns = nId;
        }
        enregistrerSimple(); tout();
        const li = [...$('enseignants').children].find((x) => x.classList.contains('pm-nouveau'));
        li?.querySelector('.pm-puce input')?.focus();
    });
    // identité (3.4.1) : chaque champ s'enregistre quand on le quitte
    function dessinerIdentite() {
        $('titre').textContent = `${identite.code ? identite.code + ' — ' : ''}${identite.nomUsuel}`;
        $('porteuse-badge').textContent = identite.porteuse; $('id-porteuse').textContent = identite.porteuse;
        $('id-officiel').textContent = identite.nomOfficiel;
        if (document.activeElement !== $('id-usuel')) $('id-usuel').value = identite.nomUsuel;
        if (document.activeElement !== $('id-edt')) $('id-edt').value = identite.nomEdt;
        $('id-pole').innerHTML = '<option value="">— aucun —</option>' + POLES.map((p) => `<option value="${p.id}" ${p.id === identite.pole ? 'selected' : ''}>${esc(p.nom)}</option>`).join('');
        $('id-couleur').value = identite.couleur; $('pastille-couleur').style.background = identite.couleur;
        $('id-hors').checked = identite.horsPresence;
        $('elements').innerHTML = identite.elements.map((el) => `<tr><td>${esc(el.maquette)}${el.porteuse ? ' <span class="pm-badge">porteuse</span>' : ''}</td><td>${esc(el.code)} ${esc(el.libelle)}</td>
            <td>${!el.codes.length ? '<span class="pm-discret">aucun code dans la maquette</span>' : ''}<select${el.codes.length ? '' : ' hidden'} class="pm-ctrl" data-me="${el.id}" aria-label="Code Apogée de l'élément ${esc(el.code)}">${el.codes.includes(el.codeApogee) ? '' : `<option value="${esc(el.codeApogee)}" selected>${el.codeApogee ? esc(el.codeApogee) : 'à choisir'}</option>`}${el.codes.map((c) => `<option ${c === el.codeApogee ? 'selected' : ''}>${esc(c)}</option>`).join('')}</select></td></tr>`).join('')
            || '<tr><td colspan="3" class="pm-discret">Module hors maquette (aucun élément)</td></tr>';
        $('elements').querySelectorAll('[data-me]').forEach((x) => x.addEventListener('change', () => { identite.elements.find((el) => String(el.id) === x.dataset.me).codeApogee = x.value; enregistrerSimple(); }));
        $('maq-libelle').innerHTML = `Maquette ${esc(ELEMENTS[0]?.code ?? '')} (h étudiant) <span class="pm-ref">3.6</span>`;
        document.title = `${identite.code ? identite.code + ' — ' : ''}${identite.nomUsuel} — La planif`;
    }
    $('id-usuel').addEventListener('input', (e) => { $('titre').textContent = `${identite.code ? identite.code + ' — ' : ''}${e.target.value.trim() || identite.nomOfficiel}`; });
    $('id-usuel').addEventListener('change', (e) => { const x = e.target.value.trim(); if (!x) { e.target.value = identite.nomUsuel; return; } identite.nomUsuel = x; enregistrerSimple(); });
    $('id-edt').addEventListener('change', (e) => { const x = e.target.value.trim(); if (!x) { e.target.value = identite.nomEdt; return; } identite.nomEdt = x; enregistrerSimple(); });
    $('id-pole').addEventListener('change', (e) => { identite.pole = Number(e.target.value) || null; enregistrerSimple(); });
    $('id-couleur').addEventListener('input', (e) => { $('pastille-couleur').style.background = e.target.value; });
    $('id-couleur').addEventListener('change', (e) => { identite.couleur = e.target.value; enregistrerSimple(); });
    $('id-hors').addEventListener('change', (e) => { identite.horsPresence = e.target.checked; enregistrerSimple(); });

    // ---------- onglets de l'entête (motif d'onglets ARIA ; dernier onglet retenu par navigateur, « Enseignants » à la première visite) ----------
    const ONGLETS = ['noms', 'promos', 'types', 'ens'];
    let onglet = (() => { try { const x = localStorage.getItem('planif-entete-onglet'); return ONGLETS.includes(x) ? x : 'ens'; } catch (e) { return 'ens'; } })();
    function choisirOnglet(o, focus) {
        onglet = o;
        try { localStorage.setItem('planif-entete-onglet', o); } catch (e) { /* stockage indisponible */ }
        ONGLETS.forEach((x) => {
            const b = $('ong-' + x), on = x === o;
            b.setAttribute('aria-selected', on); b.tabIndex = on ? 0 : -1;
            $('pan-' + x).hidden = !on;
        });
        $('entete-corps').scrollTop = 0;
        if (focus) $('ong-' + o).focus();
    }
    // ouvre l'entête sur un onglet ; avec premier : place le focus sur ce qui bloque (découpage « à choisir »)
    function ouvrirOnglet(o, premier) {
        $('entete').open = true; choisirOnglet(o);
        const cible = premier && o === 'types' ? [...$('types').querySelectorAll('select[data-promo]')].find((x) => x.value === '') : null;
        (cible || $('ong-' + o)).focus();
        cible?.scrollIntoView({block: 'nearest'});
    }
    $('onglets').addEventListener('click', (e) => { const b = e.target.closest('[role=tab]'); if (b) choisirOnglet(b.dataset.onglet); });
    $('onglets').addEventListener('keydown', (e) => {
        const i = ONGLETS.indexOf(onglet);
        const j = {ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: ONGLETS.length - 1}[e.key];
        if (j === undefined) return;
        e.preventDefault(); choisirOnglet(ONGLETS[(j + ONGLETS.length) % ONGLETS.length], true);
    });
    // liens d'un onglet vers un autre (« → Le cocher pour les enseignants »)
    $('entete-corps').addEventListener('click', (e) => { const b = e.target.closest('[data-vers]'); if (b) ouvrirOnglet(b.dataset.vers); });
    $('b-types').addEventListener('click', (e) => { if (e.target.closest('[data-vers]')) ouvrirOnglet('types', true); });
    // pastille sur l'onglet qui contient un blocage : texte en plus de la couleur, nom accessible complet
    function pastillesOnglets() {
        const n = types.filter((t) => t.sansDecoupage).length;
        ONGLETS.forEach((x) => {
            const b = $('ong-' + x), past = b.querySelector('.pm-onglet-pastille'), k = x === 'types' ? n : 0;
            past.hidden = !k; past.textContent = k ? `⛔ ${k}` : '';
            const nom = `${b.querySelector('.pm-onglet-nom').textContent} ${b.querySelector('.pm-onglet-q').textContent.trim()}`;
            b.setAttribute('aria-label', k ? `${nom}, ${pluriel(k, 'blocage', 'blocages')} : découpage à choisir` : nom);
        });
    }
    choisirOnglet(onglet);
    if (location.hash === '#entete-types') setTimeout(() => ouvrirOnglet('types', true));

    function libelleEntete() {
        $('lien-entete').textContent = $('entete').open ? "Réduire l'entête" : roEntete() ? "Voir l'entête" : "Modifier l'entête";
    }
    $('entete').addEventListener('toggle', libelleEntete);
    // promotions, puis chaque découpage utilisé et son nombre de groupes : « S3 A FI, S3 D FI · CM 1 · TD 3 · TP dangereux 6 »
    function resume() {
        const dec = new Map();
        types.forEach((t) => { if (!t.sansDecoupage) { const d = decRef(t) || t.type; dec.set(d, Math.max(dec.get(d) || 0, t.groupes)); } });
        const aChoisir = types.filter((t) => t.sansDecoupage).length;
        $('resume').textContent = [promotions.map((p) => p.nom).join(', '), ...[...dec].map(([d, n]) => `${d} ${n}`), ...(aChoisir ? [`⛔ ${pluriel(aChoisir, 'découpage à choisir', 'découpages à choisir')}`] : [])].join(' · ');
        pastillesOnglets(); libelleEntete();
    }

    // ---------- grille ----------
    function dessinerGrille() {
        const cols = colonnes(), nC = cols.length;
        const debutBloc = (i) => i === 0 || cols[i - 1].e !== cols[i].e;
        let h = '<thead><tr><th rowspan="2" scope="col" class="pm-sem">Semaine</th>';
        enseignants.forEach((e) => {
            const n = cols.filter((c) => c.e === e).length;
            if (n) h += `<th colspan="${n}" scope="colgroup" class="pm-ens pm-bloc${e.id === SANS ? ' sans' : e.id === POURVOIR ? ' pourvoir' : ''}" data-ens="${e.id}" title="${esc(e.complet || e.nom)}">${e.id === POURVOIR ? '⛔ ' : ''}${esc(e.nom)}</th>`;
        });
        // sans type (encadrement, module hors maquette) : pas de colonnes de calcul
        h += `${types.length ? `<th colspan="${types.length}" scope="colgroup" class="pm-calc pm-bloc" title="Séances de la semaine divisées par le nombre de groupes : chaque groupe doit avoir le même nombre">Séances par groupe</th>` : ''}
              <th rowspan="2" scope="col" class="pm-remcol pm-bloc">Remarques<button type="button" class="pm-poignee" id="poignee-rem" aria-label="Largeur de la colonne Remarques : flèches gauche et droite" title="Glisser pour élargir ou réduire la colonne Remarques"></button></th>
              <th rowspan="2" scope="col" class="pm-charge" title="Charge de la promotion, tous modules : heures étudiant de la semaine">Charge promo<br><span class="pm-unite">${plafondCommun() ? `h / ${fmt(plafondCommun())}` : 'h'}</span></th></tr><tr>`;
        cols.forEach((c, i) => { h += `<th scope="col" class="pm-type${debutBloc(i) ? ' pm-bloc' : ''}" data-type="${esc(c.t.type)}" style="--pm-teinte: ${teinte(c.t)}" data-c="${i}" data-ens="${c.e.id}" title="${esc(c.e.complet || c.e.nom)} — ${esc(libType(c.t))} — salle par défaut : ${esc(c.t.salle)}">${esc(libType(c.t))}</th>`; });
        types.forEach((t, i) => { h += `<th scope="col" class="pm-calc${i === 0 ? ' pm-bloc' : ''}" data-type="${esc(t.type)}" style="--pm-teinte: ${teinte(t)}" title="${t.groupes} groupe(s)">${esc(libType(t))}</th>`; });
        h += '</tr></thead><tbody>';
        let r = 0;
        semaines().forEach(([s, date, note, vac]) => {
            if (vac) { // une case par colonne, pour que la croix de sélection la traverse
                h += `<tr class="pm-vac"><th scope="row" class="pm-sem"><span class="pm-s">${libS(s)}</span> sans cours</th>`
                    + cols.map((c, i) => `<td class="${debutBloc(i) ? 'pm-bloc' : ''}" data-c="${i}"></td>`).join('')
                    + types.map((t, i) => `<td class="${i === 0 ? 'pm-bloc' : ''}"></td>`).join('')
                    + `<td class="pm-remcol pm-bloc" title="${esc(vac)}">${esc(vac)}</td><td class="pm-charge"></td></tr>`;
                return;
            }
            if (hors().has(s)) { // une promotion du module n'a pas cours : semaine visible, grisée, en lecture seule
                const qui = absentes(s).join(', '), nS = seances(([ss]) => ss === s);
                h += `<tr class="pm-absente" data-s="${s}"><th scope="row" class="pm-sem"><span class="pm-s">${libS(s)}</span> <span class="pm-date">${date}</span><span class="pm-note">🔒 ${esc(qui)} sans cours</span></th>`
                    + cols.map((c, i) => { const n = v[k(s, c.e.id, c.t.id)]; return `<td class="${debutBloc(i) ? 'pm-bloc' : ''}" data-c="${i}"${n ? ` title="${esc(position(k(s, c.e.id, c.t.id)))}${N}: à replacer"` : ''}>${n ? `<span class="pm-a-replacer">${affiche(n)}</span>` : ''}</td>`; }).join('')
                    + `<td class="pm-remcol pm-bloc pm-absente-rem" colspan="${types.length + 1}" title="Lecture seule${N}: ${esc(qui)} n'a pas cours cette semaine">${nS
                        ? (ro() ? `⚠ ${pluriel(nS, 'séance à replacer', 'séances à replacer')}` : `<label class="pm-deplacer"><span>⚠ ${nS} à replacer</span><select class="pm-deplacer-choix" data-s="${s}" aria-label="Déplacer les ${nS} séances de ${libS(s)} vers une autre semaine"><option value="">Déplacer vers…</option>${travaillees().map(([x, dx]) => `<option value="${x}">${libS(x)} (${dx})</option>`).join('')}<option value="-">Retirer ces séances</option></select></label>`)
                        : `Lecture seule${N}: ${esc(qui)} sans cours`}</td><td class="pm-charge"></td></tr>`;
                return;
            }
            h += `<tr data-r="${r}" data-s="${s}"><th scope="row" class="pm-sem"><span class="pm-s">${libS(s)}</span> <span class="pm-date">${date}</span>${note ? `<span class="pm-note">ⓘ ${esc(note)}</span>` : ''}</th>`;
            cols.forEach((c, i) => {
                const cle = k(s, c.e.id, c.t.id);
                h += `<td class="pm-case${debutBloc(i) ? ' pm-bloc' : ''}" data-cle="${cle}" data-c="${i}"><input class="pm-saisie" type="text" inputmode="decimal" autocomplete="off" spellcheck="false" tabindex="-1" data-r="${r}" data-c="${i}" data-cle="${cle}" aria-label="${esc(`${libS(s)}, ${nomEns(c.e)}, ${libType(c.t)}`)}" value="${affiche(v[cle])}"><span class="pm-m"></span></td>`;
            });
            types.forEach((t, i) => { h += `<td class="pm-calc${i === 0 ? ' pm-bloc' : ''}" data-pg="${s}|${t.id}"></td>`; });
            h += `<td class="pm-remcol pm-bloc"><button type="button" class="pm-rem" tabindex="-1" data-r="${r}" data-c="${nC}" data-s="${s}"></button></td><td class="pm-charge" data-ch="${s}"></td></tr>`;
            r++;
        });
        h += '</tbody><tfoot><tr><th scope="row" class="pm-sem">Total <span class="pm-unite">séances</span></th>';
        cols.forEach((c, i) => { h += `<td class="pm-tot${debutBloc(i) ? ' pm-bloc' : ''}" data-c="${i}" data-tot="${c.e.id}|${c.t.id}"></td>`; });
        types.forEach((t, i) => { h += `<td class="pm-calc${i === 0 ? ' pm-bloc' : ''}" data-totpg="${t.id}"></td>`; });
        h += '<td class="pm-remcol pm-bloc"></td><td class="pm-charge"></td></tr></tfoot>';
        grille.innerHTML = h;
        grille.setAttribute('aria-readonly', ro() ? 'true' : 'false');
        grille.querySelectorAll('.pm-saisie').forEach((inp) => { inp.readOnly = ro(); decorer(inp.dataset.cle); });
        travaillees().forEach(([s]) => dessinerRem(s));
        marquerAutre();
        // une seule entrée au clavier dans la grille : la case active, ou la première
        if (actif && !elementActif()) actif = null;
        (elementActif() || elem(0, 0))?.setAttribute('tabindex', '0');
        if (elementActif()) { croix(elementActif()); marquerSelection(); }
        mesurer();
    }
    const elementActif = () => !actif ? null : actif.startsWith('c:') ? inputDe(actif.slice(2)) : grille.querySelector(`button.pm-rem[data-s="${actif.slice(2)}"]`);

    function dessinerRem(s) {
        const b = grille.querySelector(`button.pm-rem[data-s="${s}"]`); if (!b) return;
        const r = remarques[s] || {};
        b.innerHTML = `<span class="pm-rem-txt">${esc(r.plan || '')}</span>${r.peda ? '<span class="pm-peda" title="Remarque pédagogique">péda</span>' : ''}`;
        b.title = [r.plan && `Planification : ${r.plan}`, r.peda && `Pédagogique : ${r.peda}`].filter(Boolean).join('\n');
        b.setAttribute('aria-label', `${libS(s)}, remarques de la semaine${r.plan ? ', planification : ' + r.plan : ''}${r.peda ? ', pédagogique : ' + r.peda : ''}${!r.plan && !r.peda ? ', aucune' : ''}`);
    }

    const COURT = {'TP double': 'TP dbl', 'Pas de salle': '—', 'Salle du groupe': 'Gpe'}; // noms de salle courts pour une case de 52 px
    function decorer(cle) {
        const td = grille.querySelector(`td[data-cle="${cle}"]`); if (!td) return;
        const n = v[cle] || 0, d = details[cle] || {}, t = typeDe(Number(cle.split('|')[2]));
        const salle = n && d.salle, ev = n && d.eval;
        td.classList.toggle('pm-nonentier', n % 1 !== 0);
        td.classList.toggle('pm-salle-changee', !!salle);
        td.classList.toggle('pm-nonconf', (nonConfirmees.has(cle) || conflits.has(cle)));
        td.classList.toggle('pm-avider', aVider.has(cle));
        td.classList.toggle('pm-grp-choisi', !!(n && d.grp));
        let h = '';
        if (n) h += `<span class="pm-nomsalle${salle ? '' : ' defaut'}" title="${esc(salle ? d.salle : t?.salle)}">${esc(COURT[salle ? d.salle : t?.salle] ?? (salle ? d.salle : t?.salle))}</span>`;
        if (ev) h += '<span class="pm-e" title="Évaluation pendant la séance">É</span>';
        if ((nonConfirmees.has(cle) || conflits.has(cle))) h += '<span class="pm-i" title="Non enregistrée">⛔</span>';
        else if (n % 1 !== 0) h += '<span class="pm-i" title="Nombre non entier : bloque l\'export">⛔</span>';
        else if (attente.has(cle)) h += '<span class="pm-i att" title="Enregistrement en cours">•</span>';
        else if (incoherente(cle)) h += `<span class="pm-i pm-i-att" title="${d.grp.length} groupe(s) coché(s) pour ${affiche(n)} séance(s)">⚠</span>`;
        td.querySelector('.pm-m').innerHTML = h;
        const gr = n && t ? groupesCase(cle).map((x) => libCreneau(t, x, parGroupe(cle.split('|')[0], t) || 1)) : [];
        td.title = [salle && `Salle : ${d.salle} (par défaut : ${t?.salle})`, gr.length && `Groupes${N}: ${gr.join(', ')}${d.grp ? ' (choisis)' : ' (ordre des colonnes)'}`].filter(Boolean).join('\n');
        const desc = [gr.length && 'groupes ' + gr.join(', ') + (d.grp ? ', choisis' : ''), salle && 'salle ' + d.salle, ev && 'évaluation', n % 1 !== 0 && 'nombre non entier', (nonConfirmees.has(cle) || conflits.has(cle)) && 'non enregistrée', aVider.has(cle) && 'à vider'].filter(Boolean);
        td.querySelector('input').setAttribute('aria-description', desc.join(', '));
    }
    // cases où travaillent les autres personnes présentes : cadre de couleur et initiales (nom au survol)
    function marquerAutre() {
        grille.querySelectorAll('td.pm-autre').forEach((x) => { x.classList.remove('pm-autre'); delete x.dataset.nom; x.style.removeProperty('--pm-presence'); });
        presents.forEach((p, i) => {
            if (!p.cle?.startsWith('c:')) return;
            const td = grille.querySelector(`td[data-cle="${p.cle.slice(2)}"]`);
            if (td) { td.classList.add('pm-autre'); td.dataset.nom = p.initiales; td.style.setProperty('--pm-presence', `var(--pl-presence-${(i % 5) + 2})`); td.title = `${p.nom} travaille sur cette case`; }
        });
    }
    function dessinerAvatars() {
        const a = $('avatars');
        a.setAttribute('aria-label', `Personnes présentes sur ce module${N}: vous${presents.map((p) => ', ' + p.nom).join('')}`);
        a.innerHTML = '<span class="pm-avatar" style="background: var(--pl-presence-1)" title="Vous">VS</span>'
            + presents.map((p, i) => `<span class="pm-avatar" style="background: var(--pl-presence-${(i % 5) + 2})" title="${esc(p.nom)}">${esc(p.initiales)}</span>`).join('');
    }
    // petite pointe sous le détail, au-dessus de la colonne active : relie la case à son détail
    function placerPointe() {
        const p = $('cel-pointe'), el = elementActif();
        if (!el || $('cellule').classList.contains('pm-fermee')) { p.hidden = true; return; }
        const rc = $('cellule').getBoundingClientRect(), rt = el.closest('td').getBoundingClientRect();
        const x = rt.left + rt.width / 2 - rc.left;
        p.hidden = x < 8 || x > rc.width - 8;
        p.style.left = x + 'px';
    }
    $('boite').addEventListener('scroll', placerPointe, {passive: true});
    function croix(el) {
        grille.querySelectorAll('.pm-croix').forEach((x) => x.classList.remove('pm-croix'));
        el.closest('tr').classList.add('pm-croix');
        if (el.matches('.pm-saisie')) {
            const c = el.dataset.c;
            grille.querySelectorAll(`td[data-c="${c}"], th[data-c="${c}"]`).forEach((x) => x.classList.add('pm-croix'));
            grille.querySelector(`th.pm-ens[data-ens="${el.dataset.cle.split('|')[1]}"]`)?.classList.add('pm-croix');
        }
    }

    // ---------- calculs : totaux, séances par groupe, charge, alertes ----------
    let alertes = [], bilanMaquette = [], retourMaq = null;
    function dessinerMaquette() {
        const p = $('maq-panneau'); if (p.hidden) return;
        const fr = (n) => n ? fmt(n) : '–';
        const reste = (l) => l.reste === 0 ? '<span aria-hidden="true">✓</span> 0<span class="pm-sr"> : conforme</span>'
            : l.reste > 0 ? `${fmt(l.reste)}<span class="pm-sr"> h à planifier</span>` : `<strong>⚠ +${fmt(-l.reste)}</strong><span class="pm-sr"> : ${fmt(-l.reste)} h de trop</span>`;
        const total = (f) => fmt(bilanMaquette.length ? f : 0);
        p.innerHTML = `<div class="pm-maq-tete"><h2 id="maq-titre">Heures étudiant face à la maquette <span class="pm-ref">3.6.1</span></h2>
            <button type="button" class="pm-btn pm-petit pm-leger" id="maq-fermer" aria-label="Fermer le détail de la maquette">×</button></div>
            <p class="pm-discret">Par élément de maquette et code Apogée, tous les modules de ce code confondus. Un type aux promotions réunies compte sur l'élément de la promotion qui porte ; sinon, chaque promotion compte ses heures sur l'élément de sa maquette.</p>` +
            bilanMaquette.map((bm) => {
                const L = bm.lignes, S = (f) => L.reduce((a, l) => a + f(l), 0);
                const rTot = Math.round(S((l) => l.reste) * 10) / 10;
                return `<table class="pm-maq-table">
                <caption>${esc(bm.el.code)} ${esc(bm.el.libelle)}${bm.el.apogee ? ` · code Apogée ${esc(bm.el.apogee)}` : ''}, ${esc(bm.el.maquette)}${bm.el.porteuse ? ' (porteuse)' : ''}</caption>
                <thead><tr><th scope="col">Module</th>${L.map((l) => `<th scope="col">${esc(l.nature)}</th>`).join('')}<th scope="col">Total</th></tr></thead>
                <tbody>
                    <tr class="pm-maq-ce"><th scope="row">${esc(identite.nomUsuel)} <span class="pm-discret">(ce module${bm.promosEl.length ? ' : ' + esc(bm.promosEl.join(', ')) : ', aucune promotion de cette maquette'})</span></th>${L.map((l) => `<td>${fr(l.ce)}</td>`).join('')}<td>${fr(S((l) => l.ce))}</td></tr>
                    ${bm.el.autres.map((m) => `<tr><th scope="row"><a href="${esc(m.url)}">${esc(m.nom)}</a></th>${L.map((l) => `<td>${fr(m.heures[l.nature] ?? 0)}</td>`).join('')}<td>${fr(Object.values(m.heures).reduce((a, b) => a + b, 0))}</td></tr>`).join('')}
                    <tr class="pm-maq-somme"><th scope="row">Planifié</th>${L.map((l) => `<td>${fmt(l.planifie)}</td>`).join('')}<td>${fmt(S((l) => l.planifie))}</td></tr>
                    <tr><th scope="row">Maquette</th>${L.map((l) => `<td>${fmt(l.maq)}</td>`).join('')}<td>${fmt(S((l) => l.maq))}</td></tr>
                </tbody>
                <tfoot><tr><th scope="row">Reste</th>${L.map((l) => `<td class="${l.reste < 0 ? 'pm-maq-trop' : l.reste === 0 ? 'pm-maq-ok' : ''}">${reste(l)}</td>`).join('')}<td class="${rTot < 0 ? 'pm-maq-trop' : ''}">${reste({reste: rTot})}</td></tr></tfoot>
            </table>${bm === bilanMaquette[bilanMaquette.length - 1] && bm.nonComptes.length ? `<p class="pm-discret">⛔ Non compté : ${esc(bm.nonComptes.join(', '))} (découpage en groupes à choisir dans l'entête).</p>` : ''}`;
            }).join('');
        $('maq-fermer').addEventListener('click', () => basculerMaquette(false));
    }
    function basculerMaquette(forcer, depuis) {
        const p = $('maq-panneau'); p.hidden = forcer !== undefined ? !forcer : !p.hidden;
        if (!p.hidden) { retourMaq = depuis ?? null; $('alertes').hidden = true; dessinerAlertes(); }
        calculer();
        if (!p.hidden) p.focus(); else (retourMaq && document.body.contains(retourMaq) ? retourMaq : $('totaux').querySelector('button'))?.focus();
    }
    function calculer() {
        const h = hors();
        colonnes().forEach((c) => {
            const n = seances(([s, e, t]) => !h.has(s) && Number(e) === c.e.id && Number(t) === c.t.id);
            const cell = grille.querySelector(`[data-tot="${c.e.id}|${c.t.id}"]`); if (cell) cell.textContent = n ? fmt(n) : '';
        });
        alertes = [];
        // séances non entières : bloquent l'export
        Object.keys(v).filter((c) => v[c] % 1 !== 0 && !h.has(c.split('|')[0])).forEach((c) => alertes.push({niv: 'bloquant', txt: `${position(c)} : ${affiche(v[c])} séance, nombre non entier. Bloque l'export vers Hyperplanning.`, cle: c}));
        types.filter((t) => t.sansDecoupage).forEach((t) => alertes.push({niv: 'bloquant', txt: `${libType(t)} : découpage en groupes à choisir pour ${promotions.filter((p) => !decoupagesDe(p.nom, t.type).some((x) => x.nom === t.dec?.[p.nom])).map((p) => p.nom).join(', ')} (entête). Bloque l'export vers Hyperplanning.`, ent: 'types'}));
        if (nonConfirmees.size) alertes.push({niv: 'bloquant', txt: `${pluriel(nonConfirmees.size, 'saisie non enregistrée', 'saisies non enregistrées')} : renvoi à la reconnexion.`, cle: [...nonConfirmees][0]});
        // séances à pourvoir (3.5.11) : enseignant à trouver, bloquent l'export
        const np = seances(([s, e]) => Number(e) === POURVOIR && !h.has(s));
        if (np) alertes.push({niv: 'bloquant', txt: `${pluriel(np, 'séance', 'séances')} à pourvoir${N}: enseignant à trouver. Bloque l'export vers Hyperplanning.`, cle: Object.keys(v).find((c) => v[c] && Number(c.split('|')[1]) === POURVOIR)});
        conflits.forEach((c, cle) => alertes.push({niv: 'bloquant', txt: `${position(cle)}${N}: ${c.par || "quelqu'un"} a enregistré ${affiche(c.n) || 'vide'} avant vous ; votre valeur (${affiche(v[cle]) || 'vide'}) n'est pas enregistrée.`, cle}));
        const nh = seances(([s]) => h.has(s));
        if (nh) alertes.push({niv: 'bloquant', txt: `${pluriel(nh, 'séance', 'séances')} sur des semaines où une promotion du module n'a pas cours (lignes grisées)${N}: à replacer sur d'autres semaines.`, semaines: [...new Set(Object.keys(v).filter((c) => v[c] && h.has(c.split('|')[0])).map((c) => c.split('|')[0]))]});
        // maquette (3.6.1) : heures étudiant par élément, tous modules de l'élément confondus
        bilanMaquette = ELEMENTS.map((el) => {
            const natures = [...new Set([...Object.keys(el.heures), ...el.autres.flatMap((m) => Object.keys(m.heures))])];
            const promosEl = promotions.filter((p) => ELEMENT_DE[p.nom] === el.code).map((p) => p.nom);
            const ce = {}; natures.forEach((x) => { ce[x] = 0; });
            types.forEach((t) => {
                const porte = reunit(t) ? ELEMENT_DE[t.porteuse || promotions[0].nom] === el.code : promosEl.length > 0;
                if (!porte || t.sansDecoupage) return;
                const x = seances(([s, , ty]) => !h.has(s) && Number(ty) === t.id);
                ce[t.type] = (ce[t.type] ?? 0) + x * t.duree / t.groupes;
                if (!natures.includes(t.type)) natures.push(t.type);
            });
            const lignes = natures.map((nat) => {
                const planifie = Math.round(((ce[nat] ?? 0) + el.autres.reduce((a, m) => a + (m.heures[nat] ?? 0), 0)) * 10) / 10;
                const maq = el.heures[nat] ?? 0;
                return {nature: nat, ce: ce[nat] ?? 0, planifie, maq, reste: Math.round((maq - planifie) * 10) / 10};
            });
            return {el, promosEl, natures, ce, lignes, nonComptes: types.filter((t) => t.sansDecoupage).map(libType)};
        });
        const tot = $('totaux'); tot.innerHTML = bilanMaquette[0]?.lignes.length ? '' : `<span class="pm-pastille neutre">${bilanMaquette.length ? 'Sans heures étudiant dans la maquette' : 'Module hors maquette'}</span>`;
        const ouvertMaq = !$('maq-panneau').hidden;
        (bilanMaquette[0]?.lignes ?? []).forEach((l) => {
            const b = document.createElement('button'); b.type = 'button';
            b.className = 'pm-pastille ' + (l.reste < 0 ? 'attention' : l.reste === 0 ? 'succes' : 'neutre');
            b.setAttribute('aria-controls', 'maq-panneau'); b.setAttribute('aria-expanded', ouvertMaq);
            b.innerHTML = esc(l.reste === 0 ? `✓ ${l.nature} ${fmt(l.planifie)} / ${fmt(l.maq)} h` : l.reste > 0 ? `${l.nature} ${fmt(l.planifie)} / ${fmt(l.maq)} h · reste ${fmt(l.reste)} h` : `⚠ ${l.nature} ${fmt(l.planifie)} / ${fmt(l.maq)} h · +${fmt(-l.reste)} h`) + '<span class="pm-sr">, détail</span> <span aria-hidden="true">▾</span>';
            tot.append(b);
            if (l.reste < 0) alertes.push({niv: 'attention', txt: `${bilanMaquette[0].el.code} ${l.nature} : ${fmt(-l.reste)} h étudiant de plus que la maquette, tous modules de l'élément confondus.`, maq: true});
        });
        bilanMaquette.slice(1).forEach((bm) => {
            const trop = bm.lignes.filter((l) => l.reste < 0);
            if (!trop.length) return;
            const b = document.createElement('button'); b.type = 'button'; b.className = 'pm-pastille attention';
            b.setAttribute('aria-controls', 'maq-panneau'); b.setAttribute('aria-expanded', ouvertMaq);
            b.innerHTML = esc(`⚠ ${bm.el.code} ${bm.el.court} : écart`) + '<span class="pm-sr">, détail</span> <span aria-hidden="true">▾</span>';
            tot.append(b);
            trop.forEach((l) => alertes.push({niv: 'attention', txt: `${bm.el.code} ${bm.el.court} ${l.nature} : ${fmt(-l.reste)} h étudiant de plus que la maquette.`, maq: true}));
        });
        tot.querySelectorAll('button').forEach((x) => x.addEventListener('click', () => basculerMaquette(undefined, x)));
        dessinerMaquette();
        // séances par groupe
        types.forEach((t) => {
            let total = 0, premiere = null;
            travaillees().forEach(([s]) => {
                const n = seances(([ss, , ty]) => ss === s && Number(ty) === t.id) / t.groupes;
                total += n;
                const cell = grille.querySelector(`[data-pg="${s}|${t.id}"]`);
                if (cell) {
                    const inegal = n % 1 !== 0;
                    cell.textContent = n ? (inegal ? '⚠ ' : '') + fmt(n) : '';
                    cell.classList.toggle('pm-alerte', inegal);
                    cell.title = inegal ? `${libType(t)} : ${fmt(n * t.groupes)} séances pour ${t.groupes} groupes, les groupes n'ont pas tous le même nombre de séances cette semaine` : '';
                    if (inegal && !premiere) premiere = s;
                }
            });
            const cell = grille.querySelector(`[data-totpg="${t.id}"]`); if (cell) cell.textContent = total ? fmt(total) : '';
            const nT = seances(([s, , ty]) => !h.has(s) && Number(ty) === t.id);
            if (t.groupes > 1 && nT % t.groupes !== 0) alertes.push({niv: 'attention', txt: `${libType(t)} : ${fmt(nT)} séances pour ${t.groupes} groupes, les groupes n'auront pas tous le même nombre de séances.`, s: premiere});
        });
        // groupes choisis à la main : nombre de groupes cochés différent du nombre de séances, créneau pris deux fois ou oublié
        Object.keys(v).filter((c) => incoherente(c) && !h.has(c.split('|')[0])).forEach((c) => alertes.push({niv: 'attention', txt: `${position(c)}${N}: ${pluriel(details[c].grp.length, 'groupe coché', 'groupes cochés')} pour ${pluriel(v[c], 'séance', 'séances')}.`, cle: c}));
        types.forEach((t) => travaillees().forEach(([s]) => {
            const a = affectation(s, t), cles = Object.keys(a); if (!cles.some((c) => details[c]?.grp) || parGroupe(s, t) === null) return;
            const n = parGroupe(s, t), compte = {}; Object.values(a).flat().forEach((x) => { compte[x] = (compte[x] || 0) + 1; });
            const doubles = Object.keys(compte).filter((x) => compte[x] > 1), oublies = creneaux(s, t).filter((x) => !compte[x]);
            if (doubles.length || oublies.length) alertes.push({niv: 'attention', txt: `${libS(s)} · ${libType(t)}${N}: ${[doubles.length && `en double ${doubles.map((x) => libCreneau(t, x, n)).join(', ')}`, oublies.length && `sans séance ${oublies.map((x) => libCreneau(t, x, n)).join(', ')}`].filter(Boolean).join(' ; ')}.`.replace(' ; ', N + '; '), cle: cles.find((c) => details[c]?.grp)});
        }));
        // charge de la promotion et plafond
        const depasse = [];
        travaillees().forEach(([s]) => {
            const ch = charge(s), cell = grille.querySelector(`[data-ch="${s}"]`);
            const plaf = plafonds[s] ?? PLAFOND_DEFAUT, trop = ch.total > plaf;
            if (cell) { cell.textContent = (trop ? '⚠ ' : '') + fmt(ch.total); cell.classList.toggle('pm-alerte', trop); cell.title = `Ce module : ${fmt(ch.module)} h · autres modules : ${autresModules[s] ?? 0} h${trop ? ` · au-dessus du plafond de ${fmt(plaf)} h` : ''}`; }
            if (trop) depasse.push(s);
        });
        if (depasse.length) alertes.push({niv: 'attention', txt: `${depasse.length > 1 ? depasse.length + ' semaines' : '1 semaine'} au-dessus du plafond de la promotion${N}:`, semaines: depasse});
        dessinerAlertes();
    }
    function dessinerAlertes() {
        const nb = (niv) => alertes.filter((a) => a.niv === niv).length;
        const b = nb('bloquant'), a = nb('attention'), c = $('compteurs');
        const ouvert = !$('alertes').hidden;
        c.innerHTML = !b && !a ? '<span class="pm-pastille succes">✓ Aucune alerte</span>'
            : (b ? `<button type="button" class="pm-pastille bloquant" aria-controls="alertes" aria-expanded="${ouvert}">⛔ ${b} bloque${b > 1 ? 'nt' : ''} l'export</button>` : '')
            + (a ? `<button type="button" class="pm-pastille attention" aria-controls="alertes" aria-expanded="${ouvert}">⚠ ${a} à vérifier</button>` : '');
        c.querySelectorAll('button').forEach((x) => x.addEventListener('click', () => basculerAlertes()));
        const ic = {bloquant: '⛔', attention: '⚠'};
        const section = (niv, titre) => {
            const l = alertes.filter((x) => x.niv === niv); if (!l.length) return '';
            return `<h2>${titre}</h2><ul>${l.map((x, i) => `<li><span class="pm-ic ${niv}">${ic[niv]}</span><span>${esc(x.txt)}
                ${x.cle ? ` <button type="button" class="pm-lien" data-aller="${x.cle}">aller à la case</button>` : ''}
                ${x.ent ? ` <button type="button" class="pm-lien" data-ent="${x.ent}">choisir dans l'entête</button>` : ''}
                ${x.s ? ` <button type="button" class="pm-lien" data-sem="${x.s}">aller à ${libS(x.s)}</button>` : ''}
                ${x.maq ? ` <button type="button" class="pm-lien" data-maq="1">voir le détail par module</button>` : ''}
                ${x.semaines ? x.semaines.map((s) => ` <button type="button" class="pm-lien" data-sem="${s}">${libS(s)}</button>`).join('') : ''}</span></li>`).join('')}</ul>`;
        };
        const p = $('alertes');
        p.innerHTML = section('bloquant', "Bloque l'export") + section('attention', 'À vérifier') || '<p>✓ Aucune alerte.</p>';
        p.querySelectorAll('[data-ent]').forEach((x) => x.addEventListener('click', () => { p.hidden = true; dessinerAlertes(); ouvrirOnglet(x.dataset.ent, true); }));
        p.querySelectorAll('[data-aller]').forEach((x) => x.addEventListener('click', () => { p.hidden = true; dessinerAlertes(); allerCle(x.dataset.aller); }));
        p.querySelectorAll('[data-maq]').forEach((x) => x.addEventListener('click', () => basculerMaquette(true)));
        p.querySelectorAll('[data-sem]').forEach((x) => x.addEventListener('click', () => { p.hidden = true; dessinerAlertes(); const tr = grille.querySelector(`tr[data-s="${x.dataset.sem}"]`); if (tr?.dataset.r) aller(Number(tr.dataset.r), 0); else tr?.scrollIntoView({block: 'center'}); }));
    }
    function basculerAlertes(forcer) {
        const p = $('alertes'); p.hidden = forcer !== undefined ? !forcer : !p.hidden;
        if (!p.hidden && !$('maq-panneau').hidden) { $('maq-panneau').hidden = true; calculer(); }
        dessinerAlertes();
        if (!p.hidden) p.querySelector('button')?.focus();
    }
    $('alertes').addEventListener('keydown', (e) => { if (e.key === 'Escape') { basculerAlertes(false); $('compteurs').querySelector('button')?.focus(); } });
    $('maq-panneau').addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); basculerMaquette(false); } });

    // ---------- navigation et saisie de type tableur ----------
    function aller(r, c) {
        const el = elem(r, c); if (!el) return;
        el.focus({preventScroll: true});
        el.closest('td').scrollIntoView({block: 'nearest', inline: 'nearest'});
    }
    function allerCle(cle) {
        const el = inputDe(cle);
        if (el) aller(Number(el.dataset.r), Number(el.dataset.c));
    }
    function message(html, niv, garder) {
        const m = $('cel-msg'); m.className = 'pm-msg ' + (niv || ''); m.innerHTML = html;
        msgPour = garder ? actif : null;
    }
    function lectureSeuleTexte() {
        return coupe ? '⛔ Connexion perdue : la saisie est suspendue.' : lecture === 'close' ? 'ⓘ Année close : lecture seule.' : $('b-lecture').textContent || 'ⓘ Lecture seule.';
    }

    // taper avec plusieurs cases sélectionnées : la valeur validée va dans toutes ces cases (demandé le 24/12/2026)
    let aRemplir = null;
    function remplirCases(cles, n) {
        const snap = photo(), lot = cles.filter((c) => inputDe(c) && !inputDe(c).readOnly && (v[c] || 0) !== n).map((c) => ({cle: c, avant: v[c] || 0}));
        cles.forEach((c) => { const i = inputDe(c); if (i && !i.readOnly) i.value = affiche(n); });
        if (!lot.length) return;
        lot.forEach(({cle}) => { if (n) v[cle] = n; else delete v[cle]; aVider.delete(cle); envoyer(cle); });
        journal.push({lot});
        calculer(); majCellule();
        toast(`${pluriel(cles.length, 'case remplie', 'cases remplies')}${N}: ${affiche(n) || 'vide'}.`, snap);
    }
    function valider(el) {
        const cles = aRemplir; aRemplir = null;
        if (el.readOnly) { el.dataset.mode = ''; return true; }
        const cle = el.dataset.cle, avant = v[cle] || 0, brut = el.value.trim();
        if (conflit && conflit.cle === cle) conflit = null;
        let n;
        if (brut === '') n = 0;
        else if (/^\d+([.,]\d+)?$/.test(brut)) n = parseFloat(brut.replace(',', '.'));
        else {
            el.value = affiche(avant); el.dataset.mode = '';
            const td = el.closest('td'); td.classList.add('pm-refus'); setTimeout(() => td.classList.remove('pm-refus'), 2500);
            message(`⛔ « ${esc(brut)} » n'est pas un nombre de séances : valeur précédente conservée (${affiche(avant) || 'case vide'}). La virgule est acceptée : 1,5.`, 'bloquant', true);
            annoncer(`Valeur refusée : ${brut} n'est pas un nombre. Valeur précédente conservée.`);
            el.select();
            return false;
        }
        el.dataset.mode = '';
        el.value = affiche(n);
        if (cles) {
            remplirCases(cles, n);
            if (n % 1 !== 0) message(`⛔ ${affiche(n)} séance : un nombre non entier bloque l'export vers Hyperplanning.`, 'bloquant', true);
            return true;
        }
        if (n === avant) return true;
        if (n) v[cle] = n; else delete v[cle];
        if (incoherente(cle)) message(`⚠ ${pluriel(details[cle].grp.length, 'groupe coché', 'groupes cochés')} pour ${pluriel(n, 'séance', 'séances')}${N}: vérifiez les groupes dans le détail.`, 'attention', true);
        aVider.delete(cle);
        journal.push({cle, avant, apres: n});
        envoyer(cle); calculer();
        if (n % 1 !== 0) message(`⛔ ${affiche(n)} séance : un nombre non entier bloque l'export vers Hyperplanning.`, 'bloquant', true);
        if (actif === 'c:' + cle) majCellule();
        return true;
    }
    function annulerSaisie(el) {
        if (aRemplir) { aRemplir = null; message('', ''); }
        el.value = affiche(v[el.dataset.cle] || 0); el.dataset.mode = ''; el.select();
        if (conflit && conflit.cle === el.dataset.cle) { conflit = null; message('', ''); }
    }

    // ---------- sélection de plusieurs cases ----------
    // rectangle (Maj) autour de la case active, plus des groupes ajoutés ou retirés avec Ctrl (non adjacents)
    let ancre = null;          // {r, c} : coin opposé à la case active ; null = pas de rectangle
    const fixes = new Set();   // cases retenues par Ctrl+clic (colonnes, enseignants, semaines ou cases)
    const posActif = () => { const el = elementActif(); return el ? {r: Number(el.dataset.r), c: Number(el.dataset.c)} : null; };
    function rect() {
        const p = posActif(), nC = colonnes().length;
        if (!ancre || !p || p.c >= nC) return null;
        return {r0: Math.min(ancre.r, p.r), r1: Math.max(ancre.r, p.r), c0: Math.min(ancre.c, p.c), c1: Math.max(ancre.c, p.c)};
    }
    function clesRect(r0, r1, c0, c1) {
        const l = [];
        for (let r = r0; r <= r1; r++) for (let c = c0; c <= c1; c++) { const el = elem(r, c); if (el?.dataset.cle) l.push(el.dataset.cle); }
        return l;
    }
    function clesSelection() {
        const R = rect();
        if (!R && !fixes.size) return actif?.startsWith('c:') ? [actif.slice(2)] : [];
        const l = new Set(fixes);
        if (R) clesRect(R.r0, R.r1, R.c0, R.c1).forEach((c) => l.add(c));
        else if (actif?.startsWith('c:') && fixes.has(actif.slice(2))) l.add(actif.slice(2));
        return [...l].filter((c) => inputDe(c));
    }
    const multi = () => clesSelection().length > 1;
    // sélection de plusieurs semaines dans la colonne Remarques (pour l'ordre dans la semaine)
    let ancreSem = null;        // ligne opposée à la semaine active
    const semFixes = new Set(); // semaines retenues par Ctrl+clic
    const remDe = (r) => grille.querySelector(`button.pm-rem[data-r="${r}"]`);
    function semainesSelection() {
        if (!actif?.startsWith('r:')) return [];
        const s0 = actif.slice(2);
        if (ancreSem === null && !semFixes.size) return [s0];
        const l = new Set(semFixes);
        if (ancreSem !== null) {
            const r = Number(remDe(0) && grille.querySelector(`button.pm-rem[data-s="${s0}"]`).dataset.r);
            for (let i = Math.min(r, ancreSem); i <= Math.max(r, ancreSem); i++) { const b = remDe(i); if (b) l.add(b.dataset.s); }
        } else if (semFixes.has(s0)) l.add(s0);
        return travaillees().map((x) => x[0]).filter((x) => l.has(x));
    }
    function deselect() {
        const avait = ancre || fixes.size || ancreSem !== null || semFixes.size;
        ancre = null; fixes.clear(); ancreSem = null; semFixes.clear();
        if (avait) marquerSelection();
        return avait;
    }
    function basculerSemaines(liste) {
        semainesSelection().forEach((x) => semFixes.add(x)); ancreSem = null;
        const dejaLa = liste.every((x) => semFixes.has(x));
        liste.forEach((x) => (dejaLa ? semFixes.delete(x) : semFixes.add(x)));
        const cible = dejaLa ? [...semFixes][0] : liste[0];
        if (cible) grille.querySelector(`button.pm-rem[data-s="${cible}"]`)?.focus({preventScroll: true});
        marquerSelection(); majCellule();
    }
    function marquerSelection() {
        grille.querySelectorAll('.pm-sel').forEach((x) => x.classList.remove('pm-sel'));
        const sems = semainesSelection();
        if (sems.length > 1) { // plusieurs semaines dans la colonne Remarques
            pm.classList.add('pm-multi');
            grille.querySelectorAll('.pm-croix').forEach((x) => x.classList.remove('pm-croix'));
            sems.forEach((x) => { const b = grille.querySelector(`button.pm-rem[data-s="${x}"]`); b.closest('td').classList.add('pm-sel'); b.closest('tr').querySelector('th.pm-sem').classList.add('pm-croix'); });
            grille.querySelector('thead th.pm-remcol')?.classList.add('pm-croix');
            return;
        }
        const plusieurs = multi();
        pm.classList.toggle('pm-multi', plusieurs);
        if (!plusieurs) { const el = elementActif(); if (el) croix(el); return; }
        // avec plusieurs cases : fond de sélection, et en-têtes des lignes et colonnes concernées
        grille.querySelectorAll('.pm-croix').forEach((x) => x.classList.remove('pm-croix'));
        const lignes = new Set(), cols = new Set();
        clesSelection().forEach((cle) => {
            const inp = inputDe(cle); inp.closest('td').classList.add('pm-sel');
            lignes.add(inp.dataset.r); cols.add(inp.dataset.c);
        });
        cols.forEach((c) => grille.querySelectorAll(`th[data-c="${c}"], tfoot td[data-c="${c}"]`).forEach((x) => x.classList.add('pm-croix')));
        lignes.forEach((r) => grille.querySelector(`tr[data-r="${r}"] > th.pm-sem`)?.classList.add('pm-croix'));
    }
    function selectionner(nouvelleAncre, r, c) { fixes.clear(); ancre = nouvelleAncre; aller(r, c); marquerSelection(); majCellule(); }
    // Ctrl+clic : ajoute un groupe de cases à la sélection, ou le retire s'il y est déjà en entier
    function basculerGroupe(cles) {
        if (!cles.length) return;
        clesSelection().forEach((c) => fixes.add(c)); // la sélection actuelle devient fixe
        ancre = null;
        const dejaLa = cles.every((c) => fixes.has(c));
        cles.forEach((c) => (dejaLa ? fixes.delete(c) : fixes.add(c)));
        const cible = dejaLa ? [...fixes][0] : cles[0];
        if (cible) { const el = inputDe(cible); el.focus({preventScroll: true}); el.closest('td').scrollIntoView({block: 'nearest', inline: 'nearest'}); }
        marquerSelection(); majCellule();
    }
    // clic sur un en-tête : toute la colonne, toutes les colonnes d'un enseignant, ou toute la semaine
    // Maj : étendre jusqu'à cet en-tête ; Ctrl : ajouter ou retirer (non adjacent)
    grille.addEventListener('click', (e) => {
        const th = e.target.closest('th'); if (!th || !grille.contains(th)) return;
        const nC = colonnes().length, nbR = travaillees().length, p = posActif(), ctrl = e.ctrlKey || e.metaKey;
        if (th.matches('thead th.pm-remcol') && !e.target.closest('.pm-poignee')) {
            const nbS = travaillees().length;
            if (ctrl) { basculerSemaines(travaillees().map((x) => x[0])); return; }
            fixes.clear(); ancre = null; semFixes.clear(); ancreSem = nbS - 1;
            remDe(0)?.focus({preventScroll: true}); remDe(0)?.closest('td').scrollIntoView({block: 'nearest', inline: 'nearest'});
            marquerSelection(); majCellule();
            return;
        }
        if (th.matches('.pm-type')) {
            const c = Number(th.dataset.c);
            if (ctrl) basculerGroupe(clesRect(0, nbR - 1, c, c));
            else selectionner({r: nbR - 1, c: e.shiftKey && ancre ? ancre.c : e.shiftKey && p && p.c < nC ? p.c : c}, 0, c);
        } else if (th.matches('.pm-ens')) {
            const idx = colonnes().map((x, i) => (String(x.e.id) === th.dataset.ens ? i : -1)).filter((i) => i >= 0);
            if (!idx.length) return;
            if (ctrl) basculerGroupe(clesRect(0, nbR - 1, Math.min(...idx), Math.max(...idx)));
            else selectionner({r: nbR - 1, c: Math.max(...idx)}, 0, Math.min(...idx));
        } else if (th.matches('tbody th.pm-sem') && th.parentElement.dataset.r !== undefined && nC) {
            const r = Number(th.parentElement.dataset.r);
            if (ctrl) basculerGroupe(clesRect(r, r, 0, nC - 1));
            else selectionner({r: e.shiftKey && ancre ? ancre.r : e.shiftKey && p ? p.r : r, c: nC - 1}, r, 0);
        }
    });

    grille.addEventListener('mousedown', (e) => {
        const el = e.target.closest('.pm-saisie, .pm-rem'); if (!el) return;
        if ((e.ctrlKey || e.metaKey) && el.matches('.pm-saisie')) { // Ctrl+clic : ajouter ou retirer une case
            e.preventDefault(); basculerGroupe([el.dataset.cle]); return;
        }
        if (el.matches('.pm-rem') && (e.ctrlKey || e.metaKey)) { // Ctrl+clic : ajouter ou retirer une semaine
            e.preventDefault();
            if (!actif?.startsWith('r:')) { ancre = null; fixes.clear(); }
            basculerSemaines([el.dataset.s]); return;
        }
        if (el.matches('.pm-rem') && e.shiftKey) { // Maj+clic : plage de semaines
            e.preventDefault();
            if (ancreSem === null) ancreSem = actif?.startsWith('r:') ? Number(elementActif().dataset.r) : Number(el.dataset.r);
            el.focus({preventScroll: true}); marquerSelection(); majCellule(); return;
        }
        if (e.shiftKey && el.matches('.pm-saisie')) { // Maj+clic : étendre la sélection
            e.preventDefault();
            const p = posActif();
            if (!ancre) ancre = p && p.c < colonnes().length ? p : {r: Number(el.dataset.r), c: Number(el.dataset.c)};
            el.focus({preventScroll: true}); marquerSelection(); majCellule();
            return;
        }
        deselect();
        if (document.activeElement !== el) { e.preventDefault(); el.focus({preventScroll: true}); }
    });
    grille.addEventListener('dblclick', (e) => {
        // double-clic : ouvre le détail si besoin ; le curseur reste sur la case
        const el = e.target.closest('.pm-saisie, .pm-rem'); if (!el) return;
        if ($('cellule').classList.contains('pm-fermee')) basculerDetail(true);
        el.focus({preventScroll: true});
        if (el.matches('.pm-saisie')) el.select();
    });
    grille.addEventListener('focusin', (e) => {
        const el = e.target; if (!el.matches('.pm-saisie, .pm-rem')) return;
        grille.querySelectorAll('[tabindex="0"]').forEach((x) => { if (x !== el) x.tabIndex = -1; });
        el.tabIndex = 0;
        actif = el.matches('.pm-saisie') ? 'c:' + el.dataset.cle : 'r:' + el.dataset.s;
        if (!el.matches('.pm-saisie')) { ancre = null; fixes.clear(); } else { ancreSem = null; semFixes.clear(); }
        el.dataset.mode = '';
        if (el.matches('.pm-saisie')) el.select();
        croix(el); marquerSelection(); majCellule(); placerPointe();
    });
    grille.addEventListener('focusout', (e) => {
        const el = e.target;
        if (el.matches?.('.pm-saisie') && el.dataset.mode) valider(el); // quitter la case enregistre
    });
    // semaine grisée : ses séances se déplacent ensemble vers une semaine commune (ou se retirent), action annulable
    grille.addEventListener('change', (e) => {
        const sel = e.target.closest('.pm-deplacer-choix'); if (!sel || !sel.value) return;
        const de = sel.dataset.s, vers = sel.value, snap = photo();
        const cles = Object.keys(v).filter((c) => v[c] && c.split('|')[0] === de);
        const n = cles.reduce((a, c) => a + v[c], 0);
        cles.forEach((c) => {
            if (vers !== '-') { const [, e2, t2] = c.split('|'), cible = k(vers, e2, t2); v[cible] = (v[cible] || 0) + v[c]; if (details[c] && !details[cible]) details[cible] = details[c]; }
            delete v[c]; delete details[c];
        });
        enregistrerSimple(); tout();
        toast(vers === '-' ? `${pluriel(n, 'séance retirée', 'séances retirées')} de ${libS(de)}.` : `${pluriel(n, 'séance déplacée', 'séances déplacées')} de ${libS(de)} vers ${libS(vers)}${N}: vérifiez cette semaine.`, snap);
        const tr = grille.querySelector(`tr[data-s="${vers}"]`); if (tr?.dataset.r) aller(Number(tr.dataset.r), 0);
    });
    grille.addEventListener('input', (e) => { if (e.target.matches('.pm-saisie') && !e.target.dataset.mode) e.target.dataset.mode = 'saisie'; });
    grille.addEventListener('keydown', (e) => {
        const el = e.target; if (!el.matches('.pm-saisie, .pm-rem')) return;
        const r = Number(el.dataset.r), c = Number(el.dataset.c), estCase = el.matches('.pm-saisie'), mode = el.dataset.mode || '';
        const nbC = colonnes().length, nbR = travaillees().length;
        const bouger = (dr, dc) => {
            if (estCase && !valider(el)) return;
            deselect();
            const nr = Math.max(0, Math.min(nbR - 1, r + dr)), nc = Math.max(0, Math.min(nbC, c + dc));
            if (nr === r && nc === c) { if (estCase) { el.select(); majCellule(); } return; }
            aller(nr, nc);
        };
        if (e.key === 'Enter' && e.altKey) { e.preventDefault(); if (estCase && !valider(el)) return; ouvrirDetail(); return; }
        if ((e.key === 'z' || e.key === 'Z') && (e.ctrlKey || e.metaKey) && !mode) { e.preventDefault(); annulerDerniere(); return; }
        if (e.shiftKey && !estCase && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) {
            e.preventDefault();
            if (ancreSem === null) ancreSem = r;
            remDe(Math.max(0, Math.min(nbR - 1, r + (e.key === 'ArrowUp' ? -1 : 1))))?.focus();
            marquerSelection(); majCellule();
            return;
        }
        // Maj+flèches : étendre la sélection (cases de séances)
        if (e.shiftKey && estCase && mode !== 'edition' && e.key.startsWith('Arrow')) {
            e.preventDefault();
            if (!valider(el)) return;
            if (!ancre) ancre = {r, c};
            const dr = e.key === 'ArrowUp' ? -1 : e.key === 'ArrowDown' ? 1 : 0, dc = e.key === 'ArrowLeft' ? -1 : e.key === 'ArrowRight' ? 1 : 0;
            aller(Math.max(0, Math.min(nbR - 1, r + dr)), Math.max(0, Math.min(nbC - 1, c + dc)));
            marquerSelection(); majCellule();
            return;
        }
        switch (e.key) {
            case 'ArrowUp': e.preventDefault(); bouger(-1, 0); return;
            case 'ArrowDown': e.preventDefault(); bouger(1, 0); return;
            case 'ArrowLeft': case 'ArrowRight':
                if (mode === 'edition') return;
                e.preventDefault(); bouger(0, e.key === 'ArrowLeft' ? -1 : 1); return;
            case 'Enter':
                e.preventDefault();
                if (!estCase) { ouvrirDetail(); return; }
                if (aRemplir) { if (valider(el)) { el.select(); marquerSelection(); } return; } // la sélection reste, pour voir le résultat
                bouger(e.shiftKey ? -1 : 1, 0); return;
            case 'Tab': {
                let nc = c + (e.shiftKey ? -1 : 1), nr = r;
                if (nc > nbC) { nc = 0; nr++; }
                if (nc < 0) { nc = nbC; nr--; }
                if (nr < 0 || nr >= nbR) { if (estCase) valider(el); return; } // sortie de la grille
                e.preventDefault();
                if (estCase && !valider(el)) return;
                deselect();
                aller(nr, nc); return;
            }
            case 'Escape':
                if (!estCase) { if (deselect()) { e.preventDefault(); majCellule(); } return; }
                e.preventDefault();
                if (!mode && deselect()) { majCellule(); return; }
                annulerSaisie(el); return;
            case 'F2':
                if (estCase && !el.readOnly) { e.preventDefault(); if (deselect()) majCellule(); el.dataset.mode = 'edition'; const l = el.value.length; el.setSelectionRange(l, l); }
                return;
            case 'Delete': case 'Backspace':
                if (!estCase) return;
                if (el.readOnly) { e.preventDefault(); message(esc(lectureSeuleTexte()), 'info'); return; }
                if (!mode && multi()) { e.preventDefault(); viderSelection(); return; }
                if (!mode) { e.preventDefault(); el.value = ''; valider(el); el.select(); }
                return;
        }
        if (e.key === '?' && !mode) { e.preventDefault(); basculerAide(); return; }
        if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
            if (!estCase) { e.preventDefault(); return; }
            if (el.readOnly) { e.preventDefault(); message(esc(lectureSeuleTexte()), 'info'); return; }
            if (!mode && multi() && clesSelection().includes(el.dataset.cle)) {
                aRemplir = clesSelection();
                message(`ⓘ ${aRemplir.length} cases sélectionnées${N}: <kbd>Entrée</kbd> met cette valeur dans toutes. <kbd>Échap</kbd> annule.`, 'info');
            } else if (!aRemplir && deselect()) majCellule();
            if (!mode) { el.value = ''; el.dataset.mode = 'saisie'; } // taper remplace la valeur
        }
    });
    function viderSelection() {
        const cles = clesSelection().filter((c) => v[c]);
        if (!cles.length) { message('ⓘ Aucune séance dans la sélection.', 'info'); return; }
        const n = cles.reduce((a, c) => a + v[c], 0), snap = photo();
        cles.forEach((c) => { delete v[c]; const i = inputDe(c); if (i) i.value = ''; envoyer(c); });
        calculer(); majCellule();
        toast(`${cles.length} cases vidées (${pluriel(n, 'séance supprimée', 'séances supprimées')}).`, snap);
    }
    function annulerDerniere() {
        const d = journal.pop();
        if (!d) { message('ⓘ Aucune de vos saisies à annuler.', 'info'); return; }
        if (d.lot) {
            d.lot.forEach(({cle, avant}) => { if (avant) v[cle] = avant; else delete v[cle]; const i = inputDe(cle); if (i) i.value = affiche(avant); envoyer(cle); });
            calculer(); majCellule();
            message(`ⓘ Annulé${N}: ${pluriel(d.lot.length, 'case revient à sa valeur précédente', 'cases reviennent à leur valeur précédente')}.`, 'info', true);
            return;
        }
        if (d.avant) v[d.cle] = d.avant; else delete v[d.cle];
        const inp = inputDe(d.cle); if (inp) inp.value = affiche(d.avant);
        envoyer(d.cle); calculer();
        ancre = null; fixes.clear(); allerCle(d.cle);
        message(`ⓘ Annulé : ${esc(position(d.cle))} revient à ${affiche(d.avant) || 'vide'}.`, 'info', true);
    }
    // ouvrir, fermer ou changer le détail sans que la grille saute
    function stable(faire) {
        const boite = $('boite'), avant = boite.getBoundingClientRect().top;
        faire();
        const d = boite.getBoundingClientRect().top - avant;
        if (d) boite.scrollTop += d;
    }
    function basculerDetail(ouvert) {
        stable(() => $('cellule').classList.toggle('pm-fermee', !ouvert));
        mesurer();
        if (ouvert) elementActif()?.closest('td')?.scrollIntoView({block: 'nearest', inline: 'nearest'});
        placerPointe();
        $('cel-ouvrir').hidden = ouvert; $('cel-fermer').hidden = !ouvert;
        try { localStorage.setItem('planif-detail-ferme', ouvert ? '' : '1'); } catch (e) { /* stockage indisponible */ }
    }
    $('cel-fermer').addEventListener('click', () => { basculerDetail(false); (elementActif() || $('cel-ouvrir')).focus(); });
    $('cel-ouvrir').addEventListener('click', () => { basculerDetail(true); ouvrirDetail(); });
    try { if (localStorage.getItem('planif-detail-ferme')) basculerDetail(false); } catch (e) { /* stockage indisponible */ }
    function ouvrirDetail() {
        if ($('cellule').classList.contains('pm-fermee')) basculerDetail(true);
        if (actif?.startsWith('r:')) $('rem-plan').focus();
        else if (!$('cel-salle').disabled) $('cel-salle').focus();
    }

    // ---------- détail : d'une ou plusieurs cases, ou de la semaine (colonne Remarques) ----------
    let SALLES = [];
    function majCellule() { stable(remplirDetail); proposerConflit(); }
    function remplirDetail() {
        const modeSemaine = !!actif?.startsWith('r:');
        const cles = actif?.startsWith('c:') ? clesSelection() : [];
        const s = modeSemaine ? actif.slice(2) : null;
        if (msgPour !== actif || !actif) message('', '');
        $('cel-case').hidden = !cles.length;
        const sems = semainesSelection(), plusieursSem = sems.length > 1;
        $('cel-ordre').hidden = !modeSemaine;
        $('cel-semaine').hidden = !modeSemaine || plusieursSem; // les remarques se saisissent semaine par semaine
        $('cellule').setAttribute('aria-label', modeSemaine ? 'Détail de la semaine' : 'Détail de la case active');
        // pastille du type de séance, comme dans l'en-tête de colonne (une seule case)
        const tUnique = cles.length === 1 ? typeDe(Number(cles[0].split('|')[2])) : null;
        $('cel-type').hidden = !tUnique;
        if (tUnique) { $('cel-type').dataset.type = tUnique.type; $('cel-type').style.setProperty('--pm-teinte', teinte(tUnique)); $('cel-type').textContent = libType(tUnique); }
        $('cel-indice').innerHTML = ro()
            ? esc(lectureSeuleTexte())
            : '<kbd>Alt</kbd>+<kbd>Entrée</kbd> venir ici · <kbd>Échap</kbd> revenir à la grille';
        if (!actif) {
            $('cel-pos').textContent = 'Aucune case sélectionnée';
        } else if (plusieursSem) {
            $('cel-pos').textContent = `${sems.length} semaines sélectionnées · ${sems.length > 6 ? sems.slice(0, 5).join(', ') + '…' : sems.join(', ')}`;
            if (!ro() && msgPour !== actif) message(`ⓘ L'ordre dans la semaine s'applique aux ${sems.length} semaines. Les remarques se saisissent semaine par semaine. <kbd>Échap</kbd> annule la sélection.`, 'info');
        } else if (modeSemaine) {
            const sem = calendrier.find((x) => x[0] === s);
            $('cel-pos').textContent = `Semaine ${libS(s)} · ${sem[1]}${sem[2] ? ' · ' + sem[2] : ''}`;
        } else {
            const pleines = cles.filter((c) => v[c]);
            const defauts = [...new Set(cles.map((c) => typeDe(Number(c.split('|')[2])).salle))];
            const salles = [...new Set(pleines.map((c) => details[c]?.salle || ''))];
            const evals = [...new Set(pleines.map((c) => !!details[c]?.eval))];
            const salleCommune = salles.length === 1 ? salles[0] : null;
            $('cel-pos').textContent = cles.length > 1
                ? `${cles.length} cases sélectionnées · ${pluriel(pleines.reduce((a, c) => a + v[c], 0), 'séance', 'séances')}`
                : (() => { const [ss, ee] = cles[0].split('|'); const e = ensDe(Number(ee)); return `${libS(ss)} · ${e ? e.nom : '?'}`; })();
            $('cel-salle').innerHTML = (salleCommune === null ? '<option value="__plusieurs" selected disabled>plusieurs salles</option>' : '')
                + `<option value="" ${salleCommune === '' ? 'selected' : ''}>${defauts.length === 1 ? 'par défaut : ' + esc(defauts[0]) : 'par défaut de chaque colonne'}</option>`
                + SALLES.filter((x) => !(defauts.length === 1 && x === defauts[0])).map((x) => `<option ${x === salleCommune ? 'selected' : ''}>${esc(x)}</option>`).join('');
            $('cel-eval').checked = evals.length === 1 && evals[0];
            $('cel-eval').indeterminate = evals.length > 1;
            $('cel-salle').disabled = $('cel-eval').disabled = ro() || !pleines.length;
            if (!ro() && msgPour !== actif) {
                if (cles.length > 1) message(pleines.length ? `ⓘ La salle et l'évaluation s'appliquent aux ${pleines.length} cases qui contiennent une séance. <kbd>Suppr</kbd> vide la sélection, <kbd>Échap</kbd> l'annule.` : 'ⓘ Aucune séance dans la sélection : rien à régler.', 'info');
                else if (!pleines.length) message('ⓘ Case vide : saisissez une séance pour régler sa salle ou une évaluation.', 'info');
            }
        }
        dessinerGroupesDetail(cles);
        // ordre entre types dans la semaine (ex-« précédences ») et remarques : seulement pour la semaine
        const noms = new Set(types.map((t) => t.type)), paires = [['cmtd', 'CM', 'TD'], ['tdtp', 'TD', 'TP']].filter(([, a, b]) => noms.has(a) && noms.has(b));
        const fs = $('cel-ordre'); fs.querySelectorAll('label').forEach((x) => x.remove());
        paires.forEach(([cleO, a, b]) => {
            const lab = document.createElement('label'), cb = document.createElement('input'); cb.type = 'checkbox';
            const etats = [...new Set(sems.map((x) => !!ordre[x]?.[cleO]))];
            cb.checked = etats.length === 1 && etats[0]; cb.indeterminate = etats.length > 1; cb.disabled = !s || ro();
            cb.addEventListener('change', () => {
                const avant = sems.map((x) => [x, !!ordre[x]?.[cleO]]);
                sems.forEach((x) => { ordre[x] = ordre[x] || {}; ordre[x][cleO] = cb.checked; });
                enregistrerSimple();
                if (sems.length > 1) toast(`${a} avant ${b} ${cb.checked ? 'coché' : 'décoché'} pour ${sems.length} semaines.`, () => { avant.forEach(([x, val]) => { ordre[x][cleO] = val; }); });
            });
            cb.addEventListener('keydown', retourGrille);
            lab.append(cb, ` ${a} avant ${b}`); fs.append(lab);
        });
        for (const [id, champ] of [['rem-plan', 'plan'], ['rem-peda', 'peda']]) {
            $(id).value = s ? remarques[s]?.[champ] ?? '' : '';
            $(id).readOnly = ro();
        }
    }
    function retourGrille(e) { if (e.key === 'Escape') { e.preventDefault(); elementActif()?.focus(); } }
    // groupes des cases sélectionnées : un bouton par groupe ; cliquer ajoute le groupe à toutes les cases, ou le retire s'il y est partout
    // tableau des groupes : une ligne par séance par groupe, une colonne par groupe ; s'applique à toutes les cases sélectionnées
    function dessinerGroupesDetail(cles) {
        const z = $('cel-groupes'), types1 = [...new Set(cles.map((c) => c.split('|')[2]))];
        z.hidden = !cles.length;
        if (!cles.length) return;
        const titre = `<span class="pm-cel-groupes-tit" id="cel-groupes-tit">Groupes <span class="pm-ref">6.1.1</span></span>`;
        if (types1.length > 1) { z.innerHTML = titre + `<span class="pm-discret">sélectionnez des cases d'un même type de séance.</span>`; return; }
        const t = typeDe(Number(types1[0])), liste = listeGroupes(t);
        if (!liste.length) { z.innerHTML = titre + `<span class="pm-discret">choisissez d'abord le découpage du type dans l'entête.</span>`; return; }
        const sems = [...new Set(cles.map((c) => c.split('|')[0]))], pg = [...new Set(sems.map((x) => parGroupe(x, t)))];
        const pleines = cles.filter((c) => v[c]), choisies = pleines.filter((c) => details[c]?.grp).length;
        const raison = !pleines.length ? 'aucune séance dans la sélection'
            : pg.includes(null) ? `les séances de la semaine ne se répartissent pas en un nombre entier par groupe (${t.groupes} groupes)`
            : pg.length > 1 ? 'les semaines sélectionnées n\'ont pas le même nombre de séances par groupe' : '';
        const n = raison ? 1 : pg[0], eff = Object.fromEntries(pleines.map((c) => [c, groupesCase(c)]));
        const etat = (cr) => { const m = pleines.filter((c) => eff[c].includes(cr)).length; return m === pleines.length && m ? 'oui' : m ? 'mixte' : 'non'; };
        const incoh = pleines.filter(incoherente);
        z.innerHTML = titre + `<table class="pm-tab-groupes${raison ? ' pm-desactive' : ''}"><thead><tr><th scope="col"><span class="pm-sr">Séance par groupe</span></th>${liste.map((g) => `<th scope="col" title="${esc(g.titre)}">${esc(g.lib)}</th>`).join('')}</tr></thead><tbody>`
            + Array.from({length: n}, (_, r) => `<tr><th scope="row">${n > 1 ? (r ? r + 1 + 'e séance' : '1re séance') : 'Séance'}</th>${liste.map((g) => { const cr = `${r + 1}:${g.id}`, e = raison ? 'non' : etat(cr);
                return `<td><input type="checkbox" data-cr="${esc(cr)}" ${e === 'oui' ? 'checked' : ''} ${e === 'mixte' ? 'data-mixte="1"' : ''} ${raison || ro() ? 'disabled' : ''} aria-label="${esc(g.lib)}, ${n > 1 ? `${r + 1}e séance` : 'séance'}${e === 'mixte' ? ', dans une partie des cases' : ''}"></td>`; }).join('')}</tr>`).join('')
            + `</tbody></table>`
            + `<span class="pm-cel-groupes-etat">${raison ? `<span class="pm-discret">Désactivé${N}: ${raison}.</span>`
                : incoh.length ? `<span class="pm-msg attention">⚠ ${incoh.length === 1 ? `${pluriel(details[incoh[0]].grp.length, 'groupe coché', 'groupes cochés')} pour ${pluriel(v[incoh[0]], 'séance', 'séances')}` : `${incoh.length} cases dont les groupes cochés ne correspondent pas au nombre de séances`}${N}: le nombre n'est pas changé.</span>`
                : `<span class="pm-discret">${choisies === pleines.length ? 'choisis à la main' : choisies ? `choisis à la main dans ${choisies} case${choisies > 1 ? 's' : ''} sur ${pleines.length}` : 'automatiques (ordre des colonnes)'}</span>`}
                ${choisies && !ro() ? `<button type="button" class="pm-btn pm-petit" id="grp-auto" title="Les groupes repassent dans l'ordre des colonnes (règle de la v1) ; le nombre de séances ne change pas">↺ Réinitialiser</button>` : ''}</span>`;
        z.querySelectorAll('input[data-mixte]').forEach((x) => { x.indeterminate = true; });
        z.querySelectorAll('input[data-cr]').forEach((cb) => {
            cb.addEventListener('change', () => {
                const cr = cb.dataset.cr, partout = etat(cr) === 'oui', snap = pleines.length > 1 ? photo() : null;
                pleines.forEach((c) => {
                    const l = new Set(eff[c]);
                    if (partout) l.delete(cr); else l.add(cr);
                    details[c] = {...details[c], grp: creneaux(c.split('|')[0], t).filter((x) => l.has(x))};
                    envoyer(c);
                });
                colonnes().filter((c) => c.t === t).forEach((c) => sems.forEach((x) => decorer(k(x, c.e.id, t.id)))); calculer();
                if (snap) toast(`${libCreneau(t, cr, n)} ${partout ? 'retiré de' : 'ajouté à'} ${pleines.length} cases.`, snap);
                majCellule();
                $('cel-groupes').querySelector(`input[data-cr="${CSS.escape(cr)}"]`)?.focus();
            });
            cb.addEventListener('keydown', retourGrille);
        });
        $('grp-auto')?.addEventListener('click', () => {
            const snap = photo(), m = cles.filter((c) => details[c]?.grp).length;
            cles.forEach((c) => { if (details[c]) delete details[c].grp; });
            colonnes().filter((c) => c.t === t).forEach((c) => travaillees().forEach(([x]) => decorer(k(x, c.e.id, t.id))));
            calculer(); majCellule();
            toast(`Groupes de ${pluriel(m, 'case', 'cases')} repassés dans l'ordre des colonnes.`, snap);
            elementActif()?.focus();
        });
    }
    function appliquer(champ, valeur, libelle) {
        const pleines = clesSelection().filter((c) => v[c]);
        const snap = pleines.length > 1 ? photo() : null;
        pleines.forEach((c) => { details[c] = {...details[c], [champ]: valeur}; decorer(c); });
        enregistrerSimple();
        if (snap) toast(`${libelle} : ${pleines.length} séances modifiées.`, snap);
        majCellule();
    }
    $('cel-salle').addEventListener('change', () => { const x = $('cel-salle').value; appliquer('salle', x, `Salle ${x || 'par défaut'}`); });
    $('cel-eval').addEventListener('change', () => { const x = $('cel-eval').checked; appliquer('eval', x, x ? 'Évaluation ajoutée' : 'Évaluation retirée'); });
    for (const [id, champ] of [['rem-plan', 'plan'], ['rem-peda', 'peda']]) {
        $(id).addEventListener('change', () => {
            const s = actif.slice(2);
            remarques[s] = remarques[s] || {}; remarques[s][champ] = $(id).value; dessinerRem(s); enregistrerSimple();
        });
        $(id).addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { $(id).value = remarques[actif.slice(2)]?.[champ] ?? ''; retourGrille(e); }
        });
    }
    ['cel-salle', 'cel-eval'].forEach((id) => $(id).addEventListener('keydown', retourGrille));

    // ---------- copier, coller (cases) ----------
    let pressePapier = null; // {cases: [[dr, dc, valeur, détails]], h, l}
    function copier() {
        const cles = clesSelection(); if (!cles.length) return;
        const pos = cles.map((c) => { const i = inputDe(c); return [Number(i.dataset.r), Number(i.dataset.c), c]; });
        const r0 = Math.min(...pos.map((x) => x[0])), c0 = Math.min(...pos.map((x) => x[1]));
        pressePapier = {cases: pos.map(([r, c, cle]) => [r - r0, c - c0, v[cle] || 0, structuredClone(details[cle] || {})])};
        const n = pos.length;
        navigator.clipboard?.writeText(pos.map(([, , cle]) => affiche(v[cle])).join('\t')).catch(() => { /* presse-papiers indisponible */ });
        message(`ⓘ ${pluriel(n, 'case copiée', 'cases copiées')}${N}: placez-vous sur une case puis <kbd>Ctrl</kbd>+<kbd>V</kbd> (ou clic droit, Coller).`, 'info', true);
    }
    function coller() {
        if (!pressePapier || ro()) return;
        const p = posActif(); if (!p) return;
        const snap = photo(); let n = 0, hors = 0;
        pressePapier.cases.forEach(([dr, dc, val, det]) => {
            const el = elem(p.r + dr, p.c + dc);
            if (!el?.dataset.cle) { hors++; return; }
            const cle = el.dataset.cle;
            if (val) { v[cle] = val; details[cle] = structuredClone(det); } else { delete v[cle]; delete details[cle]; }
            el.value = affiche(v[cle]); envoyer(cle); decorer(cle); n++;
        });
        calculer(); majCellule();
        toast(`${pluriel(n, 'case collée', 'cases collées')}${hors ? ` (${hors} hors de la grille, ignorée${hors > 1 ? 's' : ''})` : ''}.`, snap);
    }
    grille.addEventListener('keydown', (e) => {
        if (!e.target.matches('.pm-saisie') || e.target.dataset.mode || !(e.ctrlKey || e.metaKey)) return;
        if (e.key === 'c') { e.preventDefault(); copier(); }
        if (e.key === 'v') { e.preventDefault(); coller(); }
    });

    // ---------- menu du clic droit (et touche Menu, Maj+F10) ----------
    // il agit sur la sélection en cours ; un clic droit hors de la sélection sélectionne d'abord la case cliquée
    const menu = $('menu-ctx'), sous = $('menu-sous');
    let retourMenu = null;
    function fermerMenus(focus) { menu.hidden = sous.hidden = true; if (focus) retourMenu?.focus(); }
    function placer(el, x, y) {
        el.hidden = false; el.style.left = '0px'; el.style.top = '0px';
        const r = el.getBoundingClientRect();
        el.style.left = Math.max(4, Math.min(x, innerWidth - r.width - 4)) + 'px';
        el.style.top = Math.max(4, Math.min(y, innerHeight - r.height - 4)) + 'px';
    }
    // une entrée : {lib, raccourci, action, coche ('true'|'false'|'mixed'), sous: () => entrées, inactif: 'raison', sep}
    function remplir(el, entrees, estSous) {
        el.innerHTML = '';
        entrees.forEach((x) => {
            if (x.sep) { const hr = document.createElement('div'); hr.setAttribute('role', 'separator'); hr.className = 'pm-menu-sep'; el.append(hr); return; }
            if (x.titre) { const t = document.createElement('div'); t.className = 'pm-menu-titre'; t.textContent = x.titre; t.setAttribute('role', 'presentation'); el.append(t); return; }
            const b = document.createElement('button'); b.type = 'button';
            b.setAttribute('role', x.coche !== undefined ? (x.radio ? 'menuitemradio' : 'menuitemcheckbox') : 'menuitem');
            if (x.coche !== undefined) b.setAttribute('aria-checked', x.coche);
            if (x.sous) { b.setAttribute('aria-haspopup', 'menu'); b.setAttribute('aria-expanded', 'false'); }
            if (x.inactif) { b.setAttribute('aria-disabled', 'true'); b.title = x.inactif; }
            b.innerHTML = `<span class="pm-menu-coche" aria-hidden="true">${x.coche === 'true' ? '✓' : x.coche === 'mixed' ? '–' : ''}</span><span class="pm-menu-lib">${esc(x.lib)}</span>${x.raccourci ? `<kbd>${esc(x.raccourci)}</kbd>` : ''}${x.sous ? '<span aria-hidden="true">▸</span>' : ''}`;
            b.tabIndex = -1;
            const ouvrirSous = () => {
                if (!x.sous || x.inactif) return;
                el.querySelectorAll('[aria-expanded=true]').forEach((y) => y.setAttribute('aria-expanded', 'false'));
                b.setAttribute('aria-expanded', 'true');
                remplir(sous, x.sous(), true); sous.setAttribute('aria-label', x.lib);
                const r = b.getBoundingClientRect(); placer(sous, r.right - 2, r.top - 4);
                if (sous.getBoundingClientRect().left < r.right - 10) placer(sous, r.left - sous.offsetWidth + 2, r.top - 4);
                return true;
            };
            b.addEventListener('click', () => {
                if (x.inactif) return;
                if (x.sous) { if (ouvrirSous()) sous.querySelector('button')?.focus(); return; }
                fermerMenus(true); x.action();
            });
            b.addEventListener('mouseenter', () => { b.focus(); if (!estSous) { if (x.sous) ouvrirSous(); else sous.hidden = true; } });
            b.addEventListener('keydown', (e) => {
                const items = [...el.querySelectorAll('button')], i = items.indexOf(b);
                const vers = {ArrowDown: items[(i + 1) % items.length], ArrowUp: items[(i - 1 + items.length) % items.length], Home: items[0], End: items[items.length - 1]}[e.key];
                if (vers) { e.preventDefault(); vers.focus(); return; }
                if (e.key === 'ArrowRight' && x.sous && !estSous) { e.preventDefault(); if (ouvrirSous()) sous.querySelector('button')?.focus(); }
                if ((e.key === 'ArrowLeft' || e.key === 'Escape') && estSous) { e.preventDefault(); sous.hidden = true; menu.querySelector('[aria-expanded=true]')?.focus(); return; }
                if (e.key === 'Escape') { e.preventDefault(); fermerMenus(true); }
                if (e.key === 'Tab') { e.preventDefault(); fermerMenus(true); }
            });
            el.append(b);
        });
    }
    function entreesCases() {
        const cles = clesSelection(), pleines = cles.filter((c) => v[c]), tys = [...new Set(cles.map((c) => c.split('|')[2]))];
        const sems = [...new Set(cles.map((c) => c.split('|')[0]))];
        const t = tys.length === 1 ? typeDe(Number(tys[0])) : null, ro_ = ro() ? lectureSeuleTexte() : '';
        const salles = [...new Set(pleines.map((c) => details[c]?.salle || ''))], evals = [...new Set(pleines.map((c) => !!details[c]?.eval))];
        const qui = cles.length > 1 ? `${cles.length} cases` : position(cles[0]);
        return [
            {titre: qui},
            {lib: 'Groupes', inactif: ro_ || (!t ? "Sélectionnez des cases d'un même type de séance" : !listeGroupes(t).length ? "Choisissez d'abord le découpage du type dans l'entête" : ''),
                sous: () => { majCellule(); const cbs = [...$('cel-groupes').querySelectorAll('input[data-cr]')];
                    if (!cbs.length || cbs[0].disabled) return [{lib: 'Tableau des groupes désactivé (voir le détail)', inactif: 'Séances par groupe non entières, ou aucune séance', action: () => {}}];
                    const n = new Set(cbs.map((x) => x.dataset.cr.split(':')[0])).size;
                    return [...cbs.map((cb) => ({lib: libCreneau(t, cb.dataset.cr, n), coche: cb.indeterminate ? 'mixed' : String(cb.checked), action: () => { majCellule(); const x = $('cel-groupes').querySelector(`input[data-cr="${cb.dataset.cr}"]`); if (x) { x.checked = !x.checked; x.dispatchEvent(new Event('change')); } }})),
                    {sep: true}, {lib: 'Réinitialiser (ordre des colonnes)', inactif: cles.some((c) => details[c]?.grp) ? '' : 'Aucun groupe choisi à la main', action: () => { majCellule(); $('grp-auto')?.click(); }}]; }},
            {lib: 'Salle', inactif: ro_ || (!pleines.length ? 'Aucune séance dans la sélection' : ''),
                sous: () => ['', ...SALLES].map((x) => ({lib: x || 'Par défaut', radio: true, coche: salles.length === 1 && salles[0] === x ? 'true' : 'false', action: () => appliquer('salle', x, `Salle ${x || 'par défaut'}`)}))},
            {lib: 'Évaluation pendant la séance', coche: evals.length === 1 ? String(evals[0]) : evals.length ? 'mixed' : 'false', inactif: ro_ || (!pleines.length ? 'Aucune séance dans la sélection' : ''), action: () => appliquer('eval', !(evals.length === 1 && evals[0]), evals.length === 1 && evals[0] ? 'Évaluation retirée' : 'Évaluation ajoutée')},
            {sep: true},
            {lib: 'Déplacer vers la semaine', inactif: ro_ || (!pleines.length ? 'Aucune séance dans la sélection' : sems.length > 1 ? 'Sélectionnez des cases d\'une seule semaine' : ''),
                sous: () => travaillees().filter(([x]) => x !== sems[0]).map(([x, d]) => ({lib: `${libS(x)} (${d})`, action: () => deplacerCases(pleines, x)}))},
            {lib: 'Copier', raccourci: 'Ctrl+C', action: copier},
            {lib: 'Coller', raccourci: 'Ctrl+V', inactif: ro_ || (!pressePapier ? 'Rien à coller : copiez d\'abord des cases' : ''), action: coller},
            {lib: 'Vider', raccourci: 'Suppr', inactif: ro_ || (!pleines.length ? 'Aucune séance dans la sélection' : ''), action: viderSelection},
        ];
    }
    function deplacerCases(cles, vers) {
        const snap = photo(); let n = 0;
        cles.forEach((c) => {
            const [, e2, t2] = c.split('|'), cible = k(vers, e2, t2);
            v[cible] = (v[cible] || 0) + v[c]; n += v[c];
            if (details[c] && !details[cible]) details[cible] = details[c];
            delete v[c]; delete details[c]; envoyer(c); envoyer(cible);
        });
        deselect(); dessinerGrille(); calculer();
        toast(`${pluriel(n, 'séance déplacée', 'séances déplacées')} vers ${libS(vers)}.`, snap);
        const premiere = k(vers, ...cles[0].split('|').slice(1)); allerCle(premiere); majCellule();
    }
    function entreesSemaine(s) {
        const ro_ = ro() ? lectureSeuleTexte() : '', cles = Object.keys(v).filter((c) => v[c] && c.split('|')[0] === s);
        const noms = new Set(types.map((t) => t.type)), paires = [['cmtd', 'CM', 'TD'], ['tdtp', 'TD', 'TP']].filter(([, a, b]) => noms.has(a) && noms.has(b));
        const allerRem = (champ) => { grille.querySelector(`button.pm-rem[data-s="${s}"]`)?.focus(); if ($('cellule').classList.contains('pm-fermee')) basculerDetail(true); majCellule(); $(champ).focus(); };
        return [
            {titre: `Semaine ${libS(s)}`},
            {lib: 'Remarque de planification…', inactif: ro_, action: () => allerRem('rem-plan')},
            {lib: 'Remarque pédagogique…', inactif: ro_, action: () => allerRem('rem-peda')},
            ...(paires.length ? [{lib: 'Ordre dans la semaine', inactif: ro_, sous: () => paires.map(([cle, a, b]) => ({lib: `${a} avant ${b}`, coche: String(!!ordre[s]?.[cle]), action: () => { ordre[s] = ordre[s] || {}; ordre[s][cle] = !ordre[s][cle]; enregistrerSimple(); majCellule(); toast(`${a} avant ${b} ${ordre[s][cle] ? 'coché' : 'décoché'} en ${libS(s)}.`); }}))}] : []),
            {sep: true},
            {lib: 'Copier la semaine vers', inactif: ro_ || (!cles.length ? 'Aucune séance cette semaine' : ''), sous: () => travaillees().filter(([x]) => x !== s).map(([x, d]) => ({lib: `${libS(x)} (${d})`, action: () => {
                const snap = photo(), avant = Object.keys(v).filter((c) => c.split('|')[0] === x);
                avant.forEach((c) => { delete v[c]; delete details[c]; });
                cles.forEach((c) => { const cible = k(x, ...c.split('|').slice(1)); v[cible] = v[c]; if (details[c]) details[cible] = structuredClone(details[c]); envoyer(cible); });
                dessinerGrille(); calculer(); toast(`${libS(s)} copiée vers ${libS(x)}${avant.length ? ` (${pluriel(avant.length, 'case remplacée', 'cases remplacées')})` : ''}.`, snap);
                grille.querySelector(`button.pm-rem[data-s="${x}"]`)?.focus();
            }}))},
            {lib: 'Vider la semaine', inactif: ro_ || (!cles.length ? 'Aucune séance cette semaine' : ''), action: () => {
                const snap = photo(), n = cles.reduce((a, c) => a + v[c], 0);
                cles.forEach((c) => { delete v[c]; envoyer(c); });
                dessinerGrille(); calculer(); toast(`${libS(s)} vidée (${pluriel(n, 'séance supprimée', 'séances supprimées')}).`, snap);
                grille.querySelector(`button.pm-rem[data-s="${s}"]`)?.focus();
            }},
        ];
    }
    grille.addEventListener('contextmenu', (e) => {
        const td = e.target.closest('td.pm-case'), sem = e.target.closest('tr[data-r]')?.querySelector('th.pm-sem, button.pm-rem') && (e.target.closest('th.pm-sem') || e.target.closest('td.pm-remcol'));
        if (!td && !sem) return; // ailleurs : menu habituel du navigateur
        e.preventDefault(); fermerMenus();
        let entrees;
        if (td) {
            const cle = td.dataset.cle;
            if (!clesSelection().includes(cle)) { deselect(); allerCle(cle); }
            retourMenu = inputDe(actif?.slice(2)) || inputDe(cle);
            entrees = entreesCases();
        } else {
            const s = e.target.closest('tr').dataset.s;
            retourMenu = grille.querySelector(`button.pm-rem[data-s="${s}"]`); retourMenu?.focus({preventScroll: true});
            entrees = entreesSemaine(s);
        }
        remplir(menu, entrees);
        const clavier = !e.clientX && !e.clientY, r = (retourMenu?.closest('td') || td)?.getBoundingClientRect();
        placer(menu, clavier && r ? r.left + 8 : e.clientX, clavier && r ? r.bottom : e.clientY);
        menu.querySelector('button:not([aria-disabled])')?.focus({preventScroll: true});
        ouvertA = performance.now();
    });
    let ouvertA = 0;
    const fermerSiDefile = () => { if (performance.now() - ouvertA > 400) fermerMenus(); }; // le défilement dû à l'ouverture ne ferme pas le menu
    document.addEventListener('mousedown', (e) => { if (!menu.hidden && !e.target.closest('.pm-menu-ctx')) fermerMenus(); });
    addEventListener('scroll', fermerSiDefile, true);

    function voirSalles(oui) {
        pm.classList.toggle('pm-confort', oui);
        $('voir-salles').setAttribute('aria-pressed', oui ? 'true' : 'false');
        try { localStorage.setItem('planif-salles', oui ? '1' : ''); } catch (e) { /* stockage indisponible */ }
        mesurer();
    }
    $('voir-salles').addEventListener('click', () => voirSalles(!pm.classList.contains('pm-confort')));
    try { if (localStorage.getItem('planif-salles')) voirSalles(true); } catch (e) { /* stockage indisponible */ }

    // ---------- raccourcis clavier : panneau ouvert par le bouton ou la touche ?, affiché d'office à la première visite ----------
    let ouvreurAide = null;
    function basculerAide(ouvrir) {
        const p = $('aide-panneau'), oui = ouvrir ?? p.hidden;
        if (oui) ouvreurAide = document.activeElement;
        p.hidden = !oui;
        $('aide-btn').setAttribute('aria-expanded', oui ? 'true' : 'false');
        if (oui) $('aide-fermer').focus();
        else (ouvreurAide && document.contains(ouvreurAide) ? ouvreurAide : elementActif())?.focus();
    }
    $('aide-btn').addEventListener('click', () => basculerAide());
    $('aide-fermer').addEventListener('click', () => basculerAide(false));
    $('aide-panneau').addEventListener('keydown', (e) => { if (e.key === 'Escape' || e.key === '?') { e.preventDefault(); basculerAide(false); } });
    // le panneau n'est pas modal : Échap le ferme d'où que l'on soit, un clic dans la grille aussi
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('aide-panneau').hidden && !$('aide-panneau').contains(e.target)) { $('aide-panneau').hidden = true; $('aide-btn').setAttribute('aria-expanded', 'false'); } });
    grille.addEventListener('mousedown', () => { if (!$('aide-panneau').hidden) { $('aide-panneau').hidden = true; $('aide-btn').setAttribute('aria-expanded', 'false'); } }, true);
    try { if (!localStorage.getItem('planif-aide-vue')) { localStorage.setItem('planif-aide-vue', '1'); $('aide-panneau').hidden = false; $('aide-btn').setAttribute('aria-expanded', 'true'); } } catch (e) { /* stockage indisponible */ }

    // ---------- mise en page : hauteurs des zones collantes ----------
    function mesurer() {
        // la grille va jusqu'en bas de la fenêtre : rien en dessous, un seul ascenseur, celui de la grille (légende dans l'aide, simulation flottante)
        const haut = $('boite').getBoundingClientRect().top + window.scrollY;
        const bas = parseFloat(getComputedStyle(pm).paddingBottom) || 0;
        pm.style.setProperty('--pm-haut-boite', Math.max(240, Math.floor(window.innerHeight - haut - bas)) + 'px');
        const cel = $('cellule'), largeur = Math.min(grille.offsetWidth, $('boite').clientWidth);
        if (largeur > 0) cel.style.width = largeur + 'px';
        const th = grille.tHead;
        if (th) { grille.style.setProperty('--pm-h1', th.rows[0].getBoundingClientRect().height + 'px'); $('boite').style.setProperty('--pm-haut-thead', th.getBoundingClientRect().height + 'px'); }
    }
    window.addEventListener('resize', mesurer);
    // ce qui est au-dessus de la grille change de hauteur (entête ouverte, onglet, panneau Maquette, bandeaux, détail) : la grille s'ajuste
    if ('ResizeObserver' in window) {
        const obs = new ResizeObserver(() => requestAnimationFrame(mesurer));
        [...pm.querySelectorAll('.pm-barre, #entete, #maq-panneau, #cellule, .pm-bandeau')].forEach((x) => obs.observe(x));
    }

    // ---------- largeur de la colonne Remarques (glisser la poignée, ou flèches au clavier), mémorisée ----------
    const memo = (cle, valeur) => { try { if (valeur === undefined) return localStorage.getItem(cle); localStorage.setItem(cle, valeur); } catch (e) { return null; } };
    function largeurRem(px, garder) {
        const l = Math.max(120, Math.min(480, Math.round(px)));
        pm.style.setProperty('--pm-rem-largeur', l + 'px');
        requestAnimationFrame(() => { mesurer(); placerPointe(); });
        if (garder) memo('planif-largeur-remarques', String(l));
        return l;
    }
    largeurRem(Number(memo('planif-largeur-remarques')) || 160);
    const largeurActuelle = () => parseInt(getComputedStyle(pm).getPropertyValue('--pm-rem-largeur'), 10) || 160;
    grille.addEventListener('pointerdown', (e) => {
        const h = e.target.closest('.pm-poignee'); if (!h) return;
        e.preventDefault(); h.setPointerCapture(e.pointerId);
        const x0 = e.clientX, l0 = largeurActuelle();
        const bouger = (ev) => largeurRem(l0 + ev.clientX - x0);
        const fin = (ev) => { largeurRem(l0 + ev.clientX - x0, true); h.removeEventListener('pointermove', bouger); h.removeEventListener('pointerup', fin); };
        h.addEventListener('pointermove', bouger); h.addEventListener('pointerup', fin);
    });
    grille.addEventListener('keydown', (e) => {
        if (!e.target.matches('.pm-poignee') || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
        e.preventDefault();
        const l = largeurRem(largeurActuelle() + (e.key === 'ArrowRight' ? 20 : -20), true);
        annoncer(`Colonne Remarques : ${l} pixels.`);
    });

    // ---------- mode « grille seule » ----------
    let detailAvant = true;
    function grilleSeule(oui) {
        const b = $('grille-seule');
        if (oui === pm.classList.contains('pm-seule')) return;
        if (oui) { detailAvant = !$('cellule').classList.contains('pm-fermee'); memo('planif-detail-avant-seule', detailAvant ? '1' : '0'); $('entete').open = false; basculerDetail(false); }
        pm.classList.toggle('pm-seule', oui);
        document.body.classList.toggle('pm-corps-seule', oui);
        if (!oui && detailAvant) basculerDetail(true);
        b.setAttribute('aria-pressed', oui ? 'true' : 'false');
        b.textContent = oui ? 'Quitter la grille seule' : 'Grille seule';
        memo('planif-grille-seule', oui ? '1' : '');
        mesurer();
    }
    $('grille-seule').addEventListener('click', () => grilleSeule(!pm.classList.contains('pm-seule')));
    if (memo('planif-grille-seule')) {
        const avant = memo('planif-detail-avant-seule'); // état du détail avant d'entrer dans le mode, à retrouver en le quittant
        grilleSeule(true);
        detailAvant = avant !== '0'; memo('planif-detail-avant-seule', avant ?? '1');
    }
    const surveiller = new ResizeObserver(() => mesurer());
    ['collant', 'entete', 'cellule'].forEach((id) => surveiller.observe($(id)));

    function tout() {
        const focusDansGrille = grille.contains(document.activeElement);
        pm.classList.toggle('pm-ro', ro());
        $('entete').classList.toggle('pm-ro', roEntete());
        $('b-entete').hidden = !lectureEntete || ro();
        $('b-entete').textContent = lectureEntete ? `ⓘ Entête en lecture seule${N}: ${lectureEntete.replace(' ;', `${N};`)}.` : '';
        pm.classList.toggle('pm-coupe', coupe);
        $('b-annee').hidden = !autreAnnee;
        $('b-annee').innerHTML = autreAnnee ? `Ce module est de <strong>${esc(autreAnnee)}</strong>, pas de votre année de travail.` : '';
        $('b-lecture').hidden = !lecture;
        $('b-types').hidden = !!types.length;
        $('b-lecture').textContent = lecture ? `ⓘ Lecture seule${N}: ${lecture}. ${lectureAide}` : '';
        dessinerIdentite(); dessinerAvatars();
        majGroupes(); dessinerPromos(); dessinerTypes(); dessinerEnseignants(); resume();
        ['id-pole', 'id-usuel', 'id-edt', 'id-couleur', 'id-hors', 'promo-choix', 'type-choix', 'duree-choix', 'type-ajout', 'ens-choix', 'ens-tous'].forEach((id) => { $(id).disabled = roEntete(); });
        if (roEntete()) $('entete-corps').querySelectorAll('.pm-ctrl').forEach((x) => { x.disabled = true; });
        dessinerGrille(); calculer(); etat(); majCellule();
        // une modification de structure garde la case active et le focus
        if (focusDansGrille) elementActif()?.focus({preventScroll: true});
    }
    charger(DONNEES.etat);
    tout();
    if (location.hash === '#alertes') basculerAlertes(true);
    setInterval(rafraichir, RAFRAICHIR_MS);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) rafraichir(); });
    addEventListener('beforeunload', (e) => { if (attente.size || nonConfirmees.size) e.preventDefault(); });
})();
