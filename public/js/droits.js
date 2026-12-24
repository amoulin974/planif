/* Fiche des droits d'une personne (UC-1), reprise du wireframe /wireframes/personne du dépôt analysePlanif.
   L'arbre est fourni par le serveur ; les droits se cochent par feuille (module, ou nœud sans enfant) ;
   on enregistre les lignes les plus hautes entièrement cochées, et le serveur vérifie chaque changement (NF1). */
(() => {
    const $ = (id) => document.getElementById(id);
    const N = '\u00a0';
    const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const nb = (t) => t.replace(/ ([:;?!»])/g, N + '$1').replace(/« /g, '«' + N);
    const D = JSON.parse($('donnees').textContent);
    let ETAT = D.etat;

    // ---------- arborescence : composante › département › formation › pôle › module ----------
    const vider = (n) => { if (n.c && !n.c.length) delete n.c; (n.c || []).forEach(vider); return n; };
    const ORGA = vider(D.arbre.length === 1 ? D.arbre[0] : {cle: 'tout', l: 'Toutes les composantes', k: 'ensemble', c: D.arbre});
    (function numeroter(n, id) { n.id = id; (n.c || []).forEach((x, i) => { x.parent = n; numeroter(x, id + '.' + i); }); })(ORGA, 'n');
    const tous = []; (function t(n) { tous.push(n); (n.c || []).forEach(t); })(ORGA);
    const parCle = new Map(tous.map((n) => [n.cle, n]));
    const feuilles = (n) => n.c ? n.c.flatMap(feuilles) : [n.id];
    const etatDe = (ens, n) => { const f = feuilles(n), k = f.filter((x) => ens.has(x)).length; return k === 0 ? 0 : (k === f.length ? 2 : 1); };
    const poser = (ens, n, v) => feuilles(n).forEach((x) => v ? ens.add(x) : ens.delete(x));
    const contient = (a, b) => b.id === a.id || b.id.startsWith(a.id + '.');
    const avecGenre = (n) => n.k === 'composante' || n.l.toLowerCase().startsWith(n.k) ? n.l : `${n.k} ${n.l}`;
    // nom complet, pour le lecteur d'écran : « pôle Développement, BUT Informatique »
    const nomComplet = (n) => {
        const f = avecGenre(n);
        let p = n.parent; while (p && !['formation', 'département', 'composante'].includes(p.k)) p = p.parent;
        return p && n.k !== 'composante' ? `${f}, ${p.l}` : f;
    };
    const nomNoeud = avecGenre;

    let enr = null, cour = null, ouverts = new Set([ORGA.id, ...(ORGA.c || []).map((n) => n.id)]), filtre = '', confirmerSansAcces = false, erreur = '';
    function charger() {
        const ens = (cles) => { const s = new Set(); cles.forEach((c) => parCle.has(c) && poser(s, parCle.get(c), true)); return s; };
        enr = {lecture: ens(ETAT.lecture), modif: ens(ETAT.modif), admin: ETAT.admin};
        cour = {lecture: new Set(enr.lecture), modif: new Set(enr.modif), admin: enr.admin};
        confirmerSansAcces = false;
    }
    const scopes = () => ETAT.acteur.perimetre.map((c) => parCle.get(c)).filter(Boolean);
    const lectureSeule = () => ETAT.lecture_seule;
    const modifiable = (n) => !lectureSeule() && scopes().some((s) => contient(s, n));
    const aUnModifiable = (n) => modifiable(n) || (n.c || []).some(aUnModifiable);
    const change = () => ['lecture', 'modif'].some((c) => cour[c].size !== enr[c].size || [...cour[c]].some((x) => !enr[c].has(x))) || cour.admin !== enr.admin;

    // lignes les plus hautes entièrement cochées : ce que l'outil enregistre
    // Une ligne hors de vos droits n'est retenue que si elle est déjà enregistrée telle quelle : on ne remonte pas
    // au-dessus de son périmètre (cocher le seul département d'une composante ne donne pas la composante).
    const enregistres = (col) => new Set(col === 'modif' ? ETAT.modif : ETAT.lecture);
    const retenus = (ens, col, depuis = ORGA) => {
        const r = [], deja = col ? enregistres(col) : null;
        (function m(n) {
            const e = etatDe(ens, n);
            if (e === 2 && (!deja || modifiable(n) || deja.has(n.cle) || !n.c)) r.push(n);
            else if (e >= 1 && n.c) n.c.forEach(m);
        })(depuis);
        return r;
    };
    // description lisible : « département Informatique, sauf module R3.07 SQL » pour une ligne entièrement cochée à l'enregistrement
    function decrire(ens, col, ref) {
        const r = [], entiers = new Set(retenus(ref || ens, col).map((n) => n.id));
        (function d(n) {
            const e = etatDe(ens, n);
            if (e === 0) return;
            if (e === 2) {
                // ligne entièrement cochée : elle-même si elle est retenue, sinon ses sous-lignes retenues
                const rs = retenus(ens, col, n);
                if (rs[0] === n) r.push(nomNoeud(n)); else n.c.forEach(d);
                return;
            }
            const couverts = retenus(ens, null, n), manque = retenus(new Set(feuilles(n).filter((x) => !ens.has(x))), null, n);
            if (entiers.has(n.id) && manque.length < couverts.length) r.push(`${nomNoeud(n)}, sauf ${manque.map(nomNoeud).join(', ')}`);
            else n.c.forEach(d);
        })(ORGA);
        return r;
    }
    const morceles = () => ['lecture', 'modif'].flatMap((cle) => retenus(enr[cle], cle).filter((n) => etatDe(cour[cle], n) === 1).map((n) => [cle, n]));

    // ---------- arbre : listes imbriquées natives, une ligne par nœud, deux colonnes ----------
    const correspond = (n) => !filtre || n.l.toLowerCase().includes(filtre) || (n.c || []).some(correspond);
    function caseDe(n, cle, libelle) {
        const e = etatDe(cour[cle], n), s = document.createElement('span');
        s.className = 'pe-case'; s.dataset.id = n.id + cle;
        const etatTxt = e === 2 ? 'accordée' : e === 1 ? 'en partie' : 'aucune';
        if (modifiable(n)) {
            const cb = document.createElement('input'); cb.type = 'checkbox';
            cb.checked = e === 2; cb.indeterminate = e === 1;
            cb.setAttribute('aria-label', `${libelle}, ${nomComplet(n)}`);
            cb.addEventListener('change', () => {
                poser(cour[cle], n, cb.checked);
                if (cle === 'modif' && cb.checked) poser(cour.lecture, n, true);
                if (cle === 'lecture' && !cb.checked) poser(cour.modif, n, false);
                confirmerSansAcces = false; erreur = '';
                dessiner(`.pe-case[data-id="${n.id + cle}"] input`);
            });
            s.append(cb);
        } else {
            // droit non modifiable : rendu lisible (✓ accordé, ½ en partie, — aucun), pas une case désactivée
            const f = document.createElement('span'); f.className = 'pe-fixe' + (e ? ' pe-fixe-oui' : '');
            f.innerHTML = `<span aria-hidden="true">${e === 2 ? '✓' : e === 1 ? '½' : '—'}</span><span class="pm-sr">${esc(libelle)} ${etatTxt}, ${esc(nomComplet(n))}, non modifiable</span>`;
            s.append(f);
        }
        const m = document.createElement('span'); m.className = 'pe-partiel'; m.setAttribute('aria-hidden', 'true');
        m.textContent = e === 1 ? 'en partie' : '';
        s.append(m);
        return s;
    }
    function dessinerArbre() {
        const ul = $('racine'); ul.replaceChildren();
        const ms = morceles(), n0 = {n: 0};
        (function noeud(n, prof, parent, force) {
            if (!force && !correspond(n)) return;
            n0.n += filtre && n.l.toLowerCase().includes(filtre) ? 1 : 0;
            const ok = modifiable(n), ouvert = (filtre && !force) ? true : ouverts.has(n.id);
            const li = document.createElement('li');
            const l = document.createElement('div'); l.className = 'pe-ligne' + (ok ? '' : ' pe-hors');
            const nom = document.createElement('span'); nom.className = 'pe-nom'; nom.style.paddingLeft = `calc(var(--pl-espace-4) * ${prof})`;
            if (n.c) {
                const b = document.createElement('button'); b.type = 'button'; b.className = 'pe-plier'; b.dataset.plier = n.id;
                b.setAttribute('aria-expanded', ouvert); b.setAttribute('aria-label', nomComplet(n));
                b.textContent = ouvert ? '▾' : '▸';
                b.addEventListener('click', () => { ouverts.has(n.id) ? ouverts.delete(n.id) : ouverts.add(n.id); dessiner(`[data-plier="${n.id}"]`); });
                nom.append(b);
            } else { const v = document.createElement('span'); v.className = 'pe-plier'; nom.append(v); }
            const lib = document.createElement('span'); lib.textContent = n.l; nom.append(lib);
            const k = document.createElement('span'); k.className = 'pe-niveau'; k.textContent = n.k; nom.append(k);
            // une seule mention 🔒 : en tête de la branche hors des droits
            if (!ok && scopes().length && !lectureSeule()) {
                const h = document.createElement('span'); h.className = 'pe-raison';
                if (aUnModifiable(n)) h.textContent = '🔒 en partie hors de vos droits';
                else if (!n.parent || aUnModifiable(n.parent)) h.textContent = '🔒 hors de vos droits';
                if (h.textContent) nom.append(h);
            }
            ms.filter(([, x]) => x === n).forEach(([cle]) => {
                const a = document.createElement('span'); a.className = 'pe-morcele';
                a.innerHTML = `⚠ plus coché en entier en ${cle === 'modif' ? 'modification' : 'lecture'} <button type="button" class="pm-lien" data-recocher="${n.id}|${cle}">Recocher en entier</button>`;
                nom.append(a);
            });
            l.append(nom, caseDe(n, 'lecture', 'Lecture'), caseDe(n, 'modif', 'Modification'));
            li.append(l);
            if (n.c && ouvert) {
                const sous = document.createElement('ul'); sous.className = 'pe-niv';
                const forcer = force || (filtre && n.l.toLowerCase().includes(filtre));
                n.c.forEach((x) => noeud(x, prof + 1, sous, forcer));
                li.append(sous);
            }
            parent.append(li);
        })(ORGA, 0, ul, false);
        $('cherche-n').textContent = filtre ? (n0.n ? `${n0.n} ${n0.n > 1 ? 'résultats' : 'résultat'}` : nb(`Aucun périmètre ne correspond à « ${filtre} »`)) : '';
        ul.querySelectorAll('[data-recocher]').forEach((b) => b.addEventListener('click', () => {
            const [id, cle] = b.dataset.recocher.split('|'), n = tous.find((x) => x.id === id);
            poser(cour[cle], n, true); if (cle === 'modif') poser(cour.lecture, n, true);
            dessiner(`.pe-case[data-id="${id + cle}"] input`);
        }));
    }
    // avant / après : ajouts et retraits
    function dessinerRetenu() {
        const lignes = [];
        for (const [cle, titre] of [['lecture', 'Lecture'], ['modif', 'Modification']]) {
            const avant = new Set(decrire(enr[cle], cle)), apres = new Set(decrire(cour[cle], cle, enr[cle]));
            [...apres].filter((x) => !avant.has(x)).forEach((x) => lignes.push(`<li class="pe-plus"><span aria-hidden="true">+</span><span class="pm-sr">Ajout${N}:</span> ${titre} sur ${esc(x)}</li>`));
            [...avant].filter((x) => !apres.has(x)).forEach((x) => lignes.push(`<li class="pe-moins"><span aria-hidden="true">−</span><span class="pm-sr">Retrait${N}:</span> ${titre} sur ${esc(x)}</li>`));
        }
        if (cour.admin !== enr.admin) lignes.push(`<li class="${cour.admin ? 'pe-plus' : 'pe-moins'}"><span aria-hidden="true">${cour.admin ? '+' : '−'}</span> Administration de la planif</li>`);
        const etatFinal = (cle) => decrire(cour[cle], cle, enr[cle]).join(' ; ') || 'rien';
        let html = lignes.length ? `<p><strong>Changements à enregistrer</strong></p><ul class="pe-diff">${lignes.join('')}</ul>` : '';
        if (!lignes.length) html += `<p class="pm-discret">Enregistré${N}: lecture sur ${esc(etatFinal('lecture'))}${N}; modification sur ${esc(etatFinal('modif'))}.</p>`;
        // 0.3.2 : simple consultation, ou aucun droit
        const lec = retenus(cour.lecture, 'lecture').length, mod = retenus(cour.modif, 'modif').length;
        if (!lec && !cour.admin) html += `<p class="pm-discret">Aucun droit donné${N}: la personne ne verra que ses modules et son service, s'il y en a.</p>`;
        else if (lec && !mod && !cour.admin) html += `<p class="pm-discret">Simple consultation (0.3.2)${N}: la personne voit sans rien modifier, hors de ses modules.</p>`;
        $('retenu').innerHTML = html;
        const ms = morceles(), al = [];
        if (erreur) al.push(`<p class="pe-erreur" role="alert">⛔ ${esc(nb(erreur))}</p>`);
        if (ms.length) al.push(`<p class="pe-avert">⚠ ${ms.length > 1 ? `${ms.length} lignes ne sont plus cochées` : `<strong>${esc(nomNoeud(ms[0][1]))}</strong> n'est plus coché`} en entier (repérées ⚠ dans l'arbre)${N}: les droits seront enregistrés élément par élément, et un objet créé plus tard sous ${ms.length > 1 ? 'elles' : 'cette ligne'} ne sera pas couvert.</p>`);
        if (confirmerSansAcces) al.push(`<p class="pe-avert">⚠ <strong>Cette personne n'aura plus accès à la planif</strong>${N}: ni droit ni module pour ${esc(ETAT.annee)}. <button type="button" class="pm-btn pm-petit pm-principal" id="sans-acces-ok">Enregistrer quand même</button> <button type="button" class="pm-btn pm-petit" id="sans-acces-non">Revenir aux droits</button></p>`);
        $('alertes').innerHTML = al.join('');
        $('sans-acces-ok')?.addEventListener('click', () => { confirmerSansAcces = false; enregistrer(true); });
        $('sans-acces-non')?.addEventListener('click', () => { confirmerSansAcces = false; dessiner(); });
    }
    function dessiner(focusSel) {
        const ro = lectureSeule(), a = ETAT.acteur, p = ETAT.personne;
        $('b-ro').hidden = !ro; $('b-ro').textContent = ro ? nb(`ⓘ Lecture seule : ${ro}.`) : '';
        $('acteur').textContent = nb(a.perimetre.length ? `Vous (${a.nom}) modifiez avec vos droits : la modification en planification sur ${a.perimetre_txt}. Le reste est affiché sans pouvoir être changé.` : `Vous (${a.nom}) n'avez de droit de modification sur aucun périmètre.`);
        $('avatar').textContent = p.ini; $('statut').textContent = p.statut;
        dessinerArbre(); dessinerRetenu();
        const peutAdmin = !ro && a.admin;
        $('admin').checked = cour.admin; $('admin').disabled = !peutAdmin;
        $('admin-aide').textContent = nb(`Sans périmètre : réglages techniques et référentiels qui entrent dans les calculs (statuts, coefficients, types d'enseignement, types de salle).${peutAdmin ? ' S\'enregistre avec les droits.' : ' Réservé à qui a la modification en planification sur la composante.'}`);
        $('modules').innerHTML = ETAT.modules.length ? ETAT.modules.map((m) => `<li><a href="${esc(m.url)}">${esc(m.nom)}</a></li>`).join('') : '<li class="pm-discret">Aucun module cette année</li>';
        $('roles').innerHTML = ETAT.roles.length ? ETAT.roles.map((x) => `<li>${esc(x)}</li>`).join('') : '<li class="pm-discret">Aucun rôle de contact</li>';
        $('histo').innerHTML = ETAT.histo.length ? ETAT.histo.map(([d, q, quoi]) => `<li><span class="pe-date">${esc(d)}</span> ${esc(quoi)}${q ? ` <span class="pm-discret">par ${esc(q)}</span>` : ''}</li>`).join('') : '<li class="pm-discret">Aucun droit donné pour l\'instant</li>';
        const ch = change();
        $('enregistrer').disabled = !ch || !!ro; $('annuler').disabled = !ch;
        $('etat').innerHTML = ch ? '<span class="pm-point encours"></span>Modifications non enregistrées' : '<span class="pm-point ok"></span>Enregistré';
        if (focusSel) document.querySelector(focusSel)?.focus();
    }

    // ---------- commandes ----------
    async function enregistrer(quandMeme) {
        // plus ni droit ni module : la personne n'aura plus accès (UC-10)
        if (!quandMeme && !retenus(cour.lecture, 'lecture').length && !cour.admin && !ETAT.modules.length && (retenus(enr.lecture, 'lecture').length || enr.admin)) { confirmerSansAcces = true; dessiner(); return; }
        $('enregistrer').disabled = true;
        $('etat').innerHTML = '<span class="pm-point encours"></span>Enregistrement…';
        let r;
        try {
            const rep = await fetch(D.url, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': D.jeton},
                body: JSON.stringify({lecture: retenus(cour.lecture, 'lecture').map((n) => n.cle), modif: retenus(cour.modif, 'modif').map((n) => n.cle), admin: cour.admin, annee: ETAT.annee})});
            r = await rep.json().catch(() => ({erreur: `Réponse inattendue du serveur (${rep.status}).`}));
        } catch (e) {
            r = {erreur: 'Serveur injoignable : vos changements sont gardés ici, réessayez.'};
        }
        if (r.erreur) { erreur = r.erreur; dessiner(); $('etat').innerHTML = '<span class="pm-point ko"></span>⛔ Non enregistré'; return; }
        ETAT = r.etat; erreur = '';
        charger(); dessiner();
        $('etat').innerHTML = '<span class="pm-point ok"></span>Droits enregistrés';
    }
    $('enregistrer').addEventListener('click', () => enregistrer());
    $('admin').addEventListener('change', (e) => { cour.admin = e.target.checked; dessiner(); });
    $('annuler').addEventListener('click', () => { erreur = ''; charger(); dessiner(); });
    $('cherche').addEventListener('input', (e) => { filtre = e.target.value.trim().toLowerCase(); dessiner(); });
    $('tout-ouvrir').addEventListener('click', () => { tous.forEach((n) => n.c && ouverts.add(n.id)); dessiner(); });
    $('tout-fermer').addEventListener('click', () => { ouverts = new Set([ORGA.id]); dessiner(); });
    addEventListener('beforeunload', (e) => { if (change()) e.preventDefault(); });
    // onglet Financier : atteignable, mais pas encore disponible
    $('ong-fin').addEventListener('click', () => { $('fin-plus-tard').classList.add('pe-signale'); setTimeout(() => $('fin-plus-tard').classList.remove('pe-signale'), 1200); });
    $('ong-planif').parentElement.addEventListener('keydown', (e) => {
        if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key)) return;
        e.preventDefault(); const autre = document.activeElement === $('ong-planif') ? $('ong-fin') : $('ong-planif');
        $('ong-planif').tabIndex = autre === $('ong-planif') ? 0 : -1; $('ong-fin').tabIndex = autre === $('ong-fin') ? 0 : -1; autre.focus();
    });

    charger(); dessiner();
})();
