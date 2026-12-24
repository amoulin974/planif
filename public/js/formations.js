/* Administration › Formations (UC-13, UC-14 ; 1.1.1 à 1.1.3, 1.1.6 ; semestres et promotions, UC-15, dans promotions.js), repris du wireframe /wireframes/formations de l'analyse.
   L'état vient du serveur, qui le renvoie après chaque enregistrement ; chaque champ s'enregistre seul, avec la valeur qu'on
   avait sous les yeux : si elle a changé entre-temps, le serveur refuse et l'écran propose de choisir (T1). */
(() => {
    const $ = (id) => document.getElementById(id), N = '\u00a0', racine = $('fo');
    const esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const nb = (t) => t.replace(/ ([:;?!»])/g, N + '$1').replace(/« /g, '«' + N);
    const pl = (n, un, des) => `${n} ${n > 1 ? des : un}`;
    const plat = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const mots = (q, ...t) => { const x = plat(t.join(' ')); return plat(q).split(/\s+/).every((m) => x.includes(m)); };
    const opt = (l, v) => l.map(([k, t]) => `<option value="${esc(k)}"${k === v ? ' selected' : ''}>${esc(t)}</option>`).join('');
    const D = JSON.parse($('donnees').textContent);
    let S = D.etat;

    // ---------- organisation ----------
    const cmp = (k) => S.composantes.find((x) => x.cle === k), dep = (k) => S.departements.find((x) => x.cle === k), form = (k) => S.formations.find((x) => x.cle === k);
    // un semestre d'une formation est aussi un nœud : sem-3-5 pour le semestre 5 de for-3
    const semDe = (f, s) => ({cle: `sem-${f.cle.slice(4)}-${s}`, nom: `Semestre ${s}`, f, s});
    const sem = (k) => { const [g, id, s] = String(k ?? '').split('-'), f = g === 'sem' && form(`for-${id}`); return f && f.semestres.includes(Number(s)) ? semDe(f, Number(s)) : null; };
    const noeud = (k) => cmp(k) || dep(k) || form(k) || sem(k);
    const formsDe = (k) => S.formations.filter((f) => f.lieu === k), depsDe = (k) => S.departements.filter((d) => d.cmp === k);
    const parent = (k) => { const x = dep(k)?.cmp || form(k)?.lieu || sem(k)?.f.cle; return noeud(x) ? x : null; };
    const parents = (k) => { const l = []; for (let x = parent(k); x; x = parent(x)) l.push(x); return l; };

    // ---------- état de l'écran ----------
    let sel = null, ouverts = new Set(), panneau = null, sale = false, attente = null, msg = '', defaire = null, menu = false, archives = false, cherche = '', conflit = null;
    const P = window.PromosListe({racine, general: false, etat: () => S, poser: (e) => { S = e; }, dessiner: (f, leger) => { if (leger) arbre(); else dessiner(f); }, dire: (t, j) => { msg = t || ''; defaire = j ? {jeton: j} : null; message(); }, salir: (v) => { if (v !== undefined) sale = v; return sale; }});
    // au départ : le premier département qui a des formations, sinon le premier nœud visible
    const depart = () => (S.departements.find((d) => !d.archive && formsDe(d.cle).length) || S.composantes[0] || S.departements[0] || S.formations[0])?.cle || null;
    const statut = (genre, t) => { $('etat').innerHTML = t ? `<span class="pm-point ${genre}"></span>${esc(t)}` : ''; $('etat').classList.toggle('ko', genre === 'ko'); };
    const heure = () => new Date().toLocaleTimeString('fr-FR', {hour: '2-digit', minute: '2-digit'});

    async function envoyer(quoi, corps) {
        statut('encours', 'Enregistrement…');
        try {
            const r = await fetch(D.urls[quoi], {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': D.jeton}, body: JSON.stringify({annee: S.annee, ...corps})});
            const d = await r.json();
            if (r.ok) { S = d.etat; statut('ok', `Enregistré à ${heure()}`); return {ok: true, ...d}; }
            statut('ko', 'Pas enregistré');
            return {ok: false, statut: r.status, ...d};
        } catch (e) {
            statut('ko', 'Pas enregistré');
            return {ok: false, statut: 0, erreur: 'Le serveur ne répond pas : rien n\'est enregistré. Vérifiez votre connexion, puis recommencez.'};
        }
    }

    function choisir(k, {pousse = true, focus} = {}) {
        if (sale) { attente = k; $('quitter').hidden = false; $('quitter').querySelector('button').focus(); return; }
        sel = k; parents(k).forEach((x) => ouverts.add(x)); P.oublier(); panneau = null; menu = false; msg = ''; defaire = null; conflit = null;
        if (pousse) { const u = new URL(location); u.searchParams.set('sel', k); history.pushState(null, '', u); }
        dessiner(focus || `#arbre [data-n="${k}"]`); $('annonce').textContent = `${sem(k) ? `${sem(k).f.nom}, semestre ${sem(k).s}` : noeud(k)?.nom} affiché à côté`;
    }

    // ---------- arbre ----------
    function arbre() {
        const q = cherche.trim();
        const li = (x, enfants, infos = '') => { const o = ouverts.has(x.cle) || (q && !form(x.cle)); return `<li><div class="fo-n${sel === x.cle ? ' actif' : ''}">${enfants ? `<button type="button" class="fo-plie" data-plie="${x.cle}" aria-expanded="${!!o}" aria-label="${o ? 'Replier' : 'Déplier'} ${esc(x.nom)}"><span aria-hidden="true">${o ? '▾' : '▸'}</span></button>` : '<span class="fo-plie"></span>'}<button type="button" class="fo-nom" data-n="${x.cle}"${sel === x.cle ? ' aria-current="true"' : ''}><span>${esc(x.nom)}${x.archive ? ' <span class="pm-discret">(archivé)</span>' : ''}</span>${infos}</button></div>${enfants && o ? `<ul>${enfants}</ul>` : ''}</li>`; };
        const nombre = (l) => `<span class="fo-nb" title="Promotions en ${esc(S.annee)}">${l.length || 'aucune'}<span class="pm-sr"> promotion${l.length > 1 ? 's' : ''}</span></span>`;
        const alerte = (l) => { const n = P.aFaire(l); return n ? `<span class="fo-alerte" title="${pl(n, 'promotion', 'promotions')} à compléter"><span aria-hidden="true">⚠ ${n}</span><span class="pm-sr">, ${pl(n, 'promotion', 'promotions')} à compléter</span></span>` : ''; };
        const F = (f) => q && !mots(q, f.nom, f.codeDiplome, f.codeHyperplanning) ? '' : li(f, f.semestres.map((s) => { const l = f.promotions.filter((p) => p.s === s), sans = f.maquettes.length && !f.choix[s]; return li(semDe(f, s), '', `${nombre(l)}${sans ? '<span class="fo-alerte" title="Maquette à choisir"><span aria-hidden="true">⚠</span><span class="pm-sr">, maquette à choisir</span></span>' : alerte(l)}`); }).join(''), nombre(f.promotions) + alerte(f.promotions));
        const Dp = (d) => { const e = formsDe(d.cle).map(F).join(''); return (d.archive && !archives && sel !== d.cle) || (q && !e && !mots(q, d.nom)) ? '' : li(d, e); };
        const C = (c) => { const e = depsDe(c.cle).map(Dp).join('') + formsDe(c.cle).map(F).join(''); return (c.archive && !archives && sel !== c.cle) || (q && !e && !mots(q, c.nom)) ? '' : li(c, e); };
        // sans droit au-dessus, le département ou la formation est à la racine
        const t = S.composantes.map(C).join('') + S.departements.filter((d) => !cmp(d.cmp)).map(Dp).join('') + S.formations.filter((f) => !noeud(f.lieu)).map(F).join('');
        $('arbre').innerHTML = `<ul class="fo-arbre">${t}</ul>${t ? '' : `<p class="pm-discret">${q ? 'Rien ne correspond.' : 'Aucune composante.'}</p>`}`;
    }
    function pied() {
        const na = [...S.composantes, ...S.departements].filter((x) => x.archive).length;
        $('pied').innerHTML = `${na ? `<label class="en-coche"><input type="checkbox" id="archives"${archives ? ' checked' : ''}> Montrer les archivés (${na})</label>` : ''}${panneau === 'composante' ? saisieNom('composante', 'Nom de la composante') : S.admin ? '<button type="button" class="pm-btn pm-petit" data-a="composante">+ Ajouter une composante</button>' : ''}`;
    }

    // ---------- détail ----------
    const tete = (t, droite = '') => `<div class="fo-tete"><h2 id="d-titre" tabindex="-1">${t}</h2><span class="fo-fin">${droite}</span></div>`;
    const lien = (k, t) => `<a href="?sel=${k}" data-n="${k}">${esc(t)}</a>`;
    const saisieNom = (genre, lib) => `<form class="en-panneau" data-genre="${genre}" autocomplete="off" novalidate><div class="fo-champs"><label>${lib}<input name="nom" maxlength="80"></label></div><div class="fo-erreur" role="alert" hidden></div><div class="en-ligne fo-bas"><button type="submit" class="pm-btn pm-principal">Ajouter</button><button type="button" class="pm-btn" data-a="fermer">Annuler</button></div></form>`;
    // un champ : la valeur enregistrée est gardée dans data-avant
    const champ = (x, k, lib, ok, aide = '', max = 80) => `<label>${lib}<input data-champ="${k}" data-avant="${esc(x[k])}" value="${esc(x[k])}" maxlength="${max}"${ok ? '' : ' disabled'}${ok && k !== 'nom' && !x[k] ? ' class="en-manque"' : ''}>${aide ? `<span class="en-aide">${aide}</span>` : ''}</label>`;
    const plus = () => `<button type="button" class="pm-btn pm-leger" data-a="menu" aria-expanded="${menu}" aria-label="Autres actions">…</button>`;
    const lieux = (garde, nom) => { const l = S.lieux.map((x) => [x.cle, x.nom]); return !garde || l.some(([k]) => k === garde) ? l : [[garde, nom], ...l]; };
    const manque = (t) => `<span class="fo-alerte">⚠ ${t}</span>`;
    const tableForms = (l) => l.length ? `<div class="lm-boite"><table class="lm-table"><thead><tr><th scope="col">Formation</th><th scope="col">Type</th><th scope="col">Code diplôme</th><th scope="col">Code Hyperplanning</th><th scope="col" class="en-d">Promotions ${esc(S.annee)}</th><th scope="col">À compléter</th></tr></thead><tbody>${l.map((f) => `<tr><th scope="row">${lien(f.cle, f.nom)}</th><td>${esc(f.type)}</td><td>${esc(f.codeDiplome) || manque('à saisir')}</td><td>${esc(f.codeHyperplanning) || manque('à saisir')}</td><td class="en-d">${f.promotions.length || 'aucune'}</td><td>${P.aFaire(f.promotions) ? manque(pl(P.aFaire(f.promotions), 'promotion', 'promotions')) : f.promotions.length ? '<span class="pm-discret">✓ complètes</span>' : ''}</td></tr>`).join('')}</tbody></table></div>` : '<p class="pm-discret">Aucune formation.</p>';
    function archivage(x) {
        if (!menu) return '';
        const l = [...depsDe(x.cle).filter((d) => !d.archive), ...formsDe(x.cle)].map((y) => esc(y.nom)).concat(x.personnes.map(esc));
        return `<div class="en-detail"><button type="button" class="pm-btn pm-petit pm-danger" data-a="archiver"${l.length ? ' disabled aria-describedby="r-arch"' : ''}>Archiver</button><span id="r-arch">${nb(l.length ? `Impossible tant qu'il reste : ${l.join(', ')}. Rattachez-les d'abord ailleurs.` : 'Rien n\'y est rattaché. On archive, on ne supprime pas ; un administrateur peut désarchiver.')}</span></div>`;
    }
    const panFormation = (k) => `<form class="en-panneau" data-genre="formation" autocomplete="off" novalidate><div class="en-tete"><h3>Créer une formation</h3></div><div class="fo-champs"><label>Libellé<input name="nom" maxlength="80"></label><label>Type<select name="type">${opt(S.types.map((x) => [x, x]), 'BUT')}</select></label><label>Rattachement<select name="lieu">${opt(lieux(), k)}</select></label><label>Code diplôme (Apogée)<input name="codeDiplome" maxlength="20"></label><label>Code Hyperplanning<input name="codeHyperplanning" maxlength="30"><span class="en-aide">peut être complété plus tard</span></label></div><div class="fo-erreur" role="alert" hidden></div><div class="en-ligne fo-bas"><button type="submit" class="pm-btn pm-principal">Créer la formation</button><button type="button" class="pm-btn" data-a="fermer">Annuler</button></div></form>`;
    const lienMaquette = (m) => D.promos.liens.maquette ? `<a href="${esc(D.promos.liens.maquette.replace(/0$/, m.id))}">${esc(m.nom)}</a>` : esc(m.nom);
    function detailSemestre({f, s}) {
        const p = P.detail(f, s), creer = f.modifPromos && f.promotions.some((x) => x.s === s) && D.promos.liens.modules;
        return `${tete(`${esc(f.nom)}, semestre ${s}`, p.boutons)}<p class="pm-discret">Toutes les promotions de ce semestre en ${esc(S.annee)}. ${lien(f.cle, 'Voir toute la formation')}${creer ? ` · <a href="${esc(creer)}?formation=${f.cle.slice(4)}&amp;semestre=${s}">Créer ses modules depuis la maquette</a>` : ''}</p>${p.choix}${p.corps}`;
    }
    function detail() {
        const x = noeud(sel);
        if (!x) return tete('Aucune formation') + (S.admin ? '<p>Commencez par ajouter une composante, puis ses départements et ses formations.</p>' : '');
        if (sem(sel)) return detailSemestre(x);
        if (form(sel)) {
            const f = x, p = P.detail(f, null);
            return `${tete(esc(f.nom))}<section class="fo-bloc"><div class="fo-champs">
                ${champ(f, 'nom', 'Libellé', f.modif)}<label>Type<select data-champ="type" data-avant="${esc(f.type)}"${f.modif ? '' : ' disabled'}>${opt(S.types.map((t) => [t, t]), f.type)}</select></label>
                <label>Rattachement<select data-champ="lieu" data-avant="${esc(f.lieu)}"${f.rattacher ? '' : ' disabled'}>${opt(lieux(f.lieu, f.lieuNom), f.lieu)}</select>${f.modif && !f.rattacher ? '<span class="en-aide">par un responsable du département</span>' : ''}</label>
                ${champ(f, 'codeDiplome', 'Code diplôme (Apogée)', f.modif, '', 20)}${champ(f, 'codeHyperplanning', 'Code Hyperplanning', f.modif, '', 30)}</div><div class="fo-erreur" id="d-err" role="alert" hidden></div>
                <p class="fo-maqs"><strong>Maquettes</strong> ${f.maquettes.length ? f.maquettes.map(lienMaquette).join(' · ') : `aucune.${D.promos.liens.maquettes ? ` <a href="${esc(D.promos.liens.maquettes)}">Remplir une maquette</a>` : ''}`}</p>${p.choix}</section>
                <div class="fo-tete"><h3>Promotions ${esc(S.annee)}</h3><span class="fo-fin">${p.boutons}</span></div>${p.corps}`;
        }
        const c = cmp(sel);
        if (x.archive) return `${tete(esc(x.nom), S.admin ? '<button type="button" class="pm-btn" data-a="desarchiver">Désarchiver</button>' : '')}<p>Archivé${N}: ses années passées restent consultables.</p>`;
        const b = [c && x.creer && '<button type="button" class="pm-btn" data-a="departement">+ Ajouter un département</button>', x.creer && `<button type="button" class="pm-btn${panneau || c ? '' : ' pm-principal'}" data-a="formation">+ Créer une formation</button>`, x.modif && plus()].filter(Boolean).join('');
        const ds = depsDe(sel).filter((d) => !d.archive), fs = formsDe(sel);
        return `${tete(esc(x.nom), b)}${archivage(x)}${panneau === 'departement' ? saisieNom('departement', 'Nom du département') : panneau === 'formation' ? panFormation(sel) : ''}
            <section class="fo-bloc"><div class="fo-champs fo-seul">${champ(x, 'nom', c ? 'Nom de la composante' : 'Nom du département', x.modif, x.modif ? `Le nouveau nom s'affiche partout${N}; l'historique garde l'ancien.` : '')}</div><div class="fo-erreur" id="d-err" role="alert" hidden></div></section>
            ${c ? `<h3>Départements</h3>${ds.length ? `<ul class="fo-liste">${ds.map((d) => `<li>${lien(d.cle, d.nom)} <span class="pm-discret">${formsDe(d.cle).length ? pl(formsDe(d.cle).length, 'formation', 'formations') : 'aucune formation'}</span></li>`).join('')}</ul>` : `<p class="pm-discret">Aucun département${N}: les formations se rattachent à la composante.</p>`}${fs.length ? `<h3>Formations rattachées directement</h3>${tableForms(fs)}` : ''}` : `<h3>Formations</h3>${tableForms(fs)}`}`;
    }

    // ---------- dessin ----------
    function dessiner(focus) {
        if (!noeud(sel)) { sel = depart(); if (sel) [...parents(sel), sel].forEach((x) => ouverts.add(x)); }
        const ro = !S.admin && !S.lieux.length && !S.formations.some((f) => f.modif);
        $('b-ro').hidden = !ro; $('b-ro').textContent = `ⓘ Lecture seule${N}: ${S.close ? `l'année ${S.annee} est close` : 'vous n\'avez la modification sur aucune formation'}.`;
        $('quitter').hidden = true;
        const boite = $('contenu').querySelector('.lm-boite')?.scrollTop, y = scrollY;
        arbre(); pied(); $('contenu').innerHTML = detail(); P.apres(); message();
        if (boite) $('contenu').querySelector('.lm-boite')?.scrollTo(0, boite);
        scrollTo(0, y);
        if (focus) document.querySelector(focus)?.focus({preventScroll: focus.startsWith('#arbre')});
    }
    function message() {
        $('message').hidden = !msg;
        $('message').innerHTML = msg ? `${nb(esc(msg))}${defaire ? ' <button type="button" class="pm-btn pm-petit" data-a="defaire">Annuler</button>' : ''}` : '';
    }
    // message d'erreur : sous le formulaire ou sous les champs du détail ; la valeur tapée reste visible
    function erreur(zone, r, suite = '') { zone.hidden = !r; zone.innerHTML = r ? `<span>⛔ ${nb(esc(r.erreur))}</span>${r.ouvrir ? lien(r.ouvrir, `Ouvrir ${r.ouvrirNom}`) : ''}${suite}` : ''; }

    // ---------- enregistrer un champ ----------
    async function enregistrer(t) {
        const cle = sel, k = t.dataset.champ, v = t.value.trim(), avant = t.dataset.avant;
        if (v === avant) { t.value = avant; t.removeAttribute('aria-invalid'); erreur($('d-err'), null); return; }
        if (t.dataset.envoi === v) return; // Entrée puis « change » : un seul envoi
        t.dataset.envoi = v;
        const r = await envoyer('champ', {cle, champ: k, avant, valeur: v});
        delete t.dataset.envoi;
        if (sel !== cle || !t.isConnected) { if (!r.ok) { msg = `${noeud(cle)?.nom} : ${r.erreur}`; defaire = null; message(); } else arbre(); return; }
        if (!r.ok) {
            t.setAttribute('aria-invalid', 'true'); t.setAttribute('aria-describedby', 'd-err');
            conflit = r.statut === 409 && r.actuel !== undefined ? {k, actuel: r.actuel} : null;
            erreur($('d-err'), r, conflit ? `<span>${nb(`Valeur enregistrée : « ${esc(r.actuelNom) || 'vide'} ».`)}</span><button type="button" class="pm-btn pm-petit" data-a="mienne">Garder la mienne</button><button type="button" class="pm-btn pm-petit" data-a="sienne">Prendre l'autre</button>` : ' Pas enregistré.');
            return;
        }
        conflit = null; msg = r.message; defaire = null;
        if (k === 'lieu') { const f = form(cle); defaire = f?.rattacher && noeud(avant) ? {cle, champ: 'lieu', avant: f.lieu, valeur: avant} : null; if (f) parents(cle).forEach((x) => ouverts.add(x)); dessiner('[data-champ="lieu"]'); return; }
        // seuls l'arbre et le titre changent : le champ où l'on tape déjà la suite n'est pas redessiné
        t.dataset.avant = t.value = v; t.removeAttribute('aria-invalid'); t.removeAttribute('aria-describedby'); t.classList.toggle('en-manque', t.tagName === 'INPUT' && k !== 'nom' && !v);
        erreur($('d-err'), null); if (k === 'nom') $('d-titre').textContent = v; arbre(); message();
    }

    const ouvrir = (p) => { panneau = p; menu = false; msg = ''; defaire = null; dessiner(`form[data-genre="${p}"] input`); };
    const ACTIONS = {
        composante: () => ouvrir('composante'), departement: () => ouvrir('departement'), formation: () => ouvrir('formation'),
        fermer: () => { const p = panneau; panneau = null; sale = false; dessiner(`[data-a="${p}"]`); },
        menu: () => { menu = !menu; dessiner('[data-a="menu"]'); },
        rester: () => { attente = null; $('quitter').hidden = true; document.querySelector('.en-panneau input, .en-panneau select')?.focus(); },
        partir: () => { sale = false; choisir(attente); },
        archiver: () => archiver('1'), desarchiver: () => archiver('0'),
        mienne: () => { const t = document.querySelector(`[data-champ="${conflit.k}"]`); t.dataset.avant = conflit.actuel; enregistrer(t); t.focus(); },
        sienne: () => recharger(),
        defaire: async () => { const d = defaire; defaire = null; if (d.jeton) return P.annuler(d.jeton); const r = await envoyer(d.archive ? 'archiver' : 'champ', d); msg = r.ok ? 'Annulé.' : r.erreur; if (r.ok) sel = d.cle; dessiner('#d-titre'); },
    };
    // « Prendre l'autre » : l'état affiché date d'avant la modification de l'autre personne, on recharge la page sur le même nœud
    function recharger() { const u = new URL(location); u.searchParams.set('sel', sel); location.replace(u); }
    async function archiver(archive) {
        const cle = sel, r = await envoyer('archiver', {cle, archive});
        menu = false; msg = r.ok ? r.message : r.erreur;
        defaire = r.ok && archive === '1' && S.admin ? {cle, archive: '0'} : null;
        dessiner('#d-titre');
    }

    racine.addEventListener('click', (ev) => {
        const b = ev.target.closest('button, a[data-n]'); if (!b || b.disabled) return; const d = b.dataset;
        if (d.n) { if (ev.ctrlKey || ev.metaKey || ev.shiftKey) return; ev.preventDefault(); choisir(d.n, b.closest('#arbre') ? {} : {focus: '#d-titre'}); }
        else if (d.creer) { choisir(semDe(sem(sel)?.f || form(sel), d.creer).cle); P.ouvrirDepuis(); }
        else if (d.a) ACTIONS[d.a]();
        else if (d.plie) { if (!ouverts.delete(d.plie)) ouverts.add(d.plie); arbre(); document.querySelector(`[data-plie="${d.plie}"]`).focus(); }
    });
    racine.addEventListener('change', (ev) => { const t = ev.target; if (t.id === 'archives') { archives = t.checked; arbre(); } else if (t.dataset.champ) enregistrer(t); });
    racine.addEventListener('input', (ev) => { if (ev.target.closest('.en-panneau')) sale = true; if (ev.target.id === 'cherche') { cherche = ev.target.value; arbre(); } });
    racine.addEventListener('keydown', (ev) => {
        const t = ev.target;
        if (t.dataset?.champ && t.tagName === 'INPUT') {
            if (ev.key === 'Enter') enregistrer(t);
            if (ev.key === 'Escape') { t.value = t.dataset.avant; t.removeAttribute('aria-invalid'); erreur($('d-err'), null); conflit = null; statut('', ''); t.select(); }
        } else if (ev.key === 'Escape' && t.closest('.en-panneau[data-genre]') && !sale) ACTIONS.fermer();
    });
    racine.addEventListener('submit', async (ev) => {
        const o = ev.target; if (!o.dataset.genre) return; // les promotions : promotions.js
        ev.preventDefault(); const bouton = o.querySelector('[type=submit]'), v = Object.fromEntries(new FormData(o));
        if (bouton.disabled) return;
        bouton.disabled = true;
        const r = await envoyer('creer', {genre: o.dataset.genre, ...(o.dataset.genre === 'departement' ? {lieu: sel} : {}), ...v});
        bouton.disabled = false;
        o.querySelectorAll('[aria-invalid]').forEach((x) => x.removeAttribute('aria-invalid'));
        if (!r.ok) { erreur(o.querySelector('.fo-erreur'), r); const c = o.elements[r.champ]; if (c) { c.setAttribute('aria-invalid', 'true'); c.focus(); } return; }
        sale = false; choisir(r.cree, {focus: '#d-titre'}); msg = `${v.nom.trim()} : ${o.dataset.genre === 'departement' ? 'ajouté' : o.dataset.genre === 'composante' ? 'ajoutée' : 'créée'}.`; message();
    });
    addEventListener('beforeunload', (ev) => { if (sale) ev.preventDefault(); });

    // ---------- largeur des colonnes : souris, clavier (flèches), double-clic pour revenir ----------
    const c = $('cols'), sep = $('sep'), CLE = 'planif-formations-largeur', MIN = 200, DEF = 290, max = () => Math.round(c.clientWidth * 0.6);
    const poser = (w, garder = true) => { w = Math.max(MIN, Math.min(max() || DEF, Math.round(w))); c.style.setProperty('--fo-arbre', `${w}px`); sep.setAttribute('aria-valuenow', w); sep.setAttribute('aria-valuemax', max()); if (garder) try { localStorage.setItem(CLE, w); } catch (e) { /* stockage indisponible */ } };
    const lue = () => { try { return Number(localStorage.getItem(CLE)) || DEF; } catch (e) { return DEF; } }, w0 = () => $('gauche').getBoundingClientRect().width;
    sep.addEventListener('pointerdown', (ev) => { ev.preventDefault(); sep.setPointerCapture(ev.pointerId); sep.classList.add('actif'); const x = ev.clientX, w = w0(), bouge = (e) => poser(w + e.clientX - x), fin = () => { sep.classList.remove('actif'); sep.removeEventListener('pointermove', bouge); }; sep.addEventListener('pointermove', bouge); sep.addEventListener('pointerup', fin, {once: true}); sep.addEventListener('pointercancel', fin, {once: true}); });
    sep.addEventListener('keydown', (ev) => { const p = {ArrowLeft: w0() - 20, ArrowRight: w0() + 20, Home: MIN, End: max()}[ev.key]; if (p === undefined) return; ev.preventDefault(); poser(p); });
    sep.addEventListener('dblclick', () => poser(DEF)); addEventListener('resize', () => poser(lue(), false)); poser(lue(), false);
    addEventListener('popstate', () => { sale = false; const k = new URLSearchParams(location.search).get('sel'); choisir(noeud(k) ? k : depart(), {pousse: false}); });

    const k0 = new URLSearchParams(location.search).get('sel');
    if (noeud(k0)) { sel = k0; [...parents(k0), k0].forEach((x) => ouverts.add(x)); }
    dessiner();
})();
