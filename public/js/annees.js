/* Administration › Années (UC-30, UC-11), repris du wireframe /wireframes/calendrier?vue=annees de l'analyse : ouvrir, prolonger, année par défaut, année de travail.
   Le serveur vérifie tout et rend l'état à jour ; « Annuler » envoie la demande inverse. */
(() => {
    const {$, N, esc, nb, pl, opt, envoyer} = PL, {plus, jour, fr, long, fin, suite, sems, ecart} = DATES, racine = $('ecran'), D = PL.donnees();
    let S = D.etat, nouv = null, prol = null, occupe = false;
    const A = (l) => S.annees.find((x) => x.lib === l), der = () => S.annees.at(-1), suivante = (a) => S.annees[S.annees.indexOf(a) + 1];
    // deux années peuvent se chevaucher : prolonger l'une ne déplace pas l'autre ; chaque séance compte dans l'année de sa promotion
    const communes = (a, b) => a && b ? sems(b).filter((s) => s >= a.lundi && s <= fin(a)) : [];
    const COMMUN = 'Pendant ces semaines, l\'occupation des salles et la charge des enseignants additionnent les deux années.';

    function vue() {
        const peut = S.peut;
        $('actions').innerHTML = peut && !nouv ? '<button type="button" class="pm-btn pm-principal" data-a="nouvelle" data-k="nouvelle">+ Ouvrir une année</button>' : '';
        const etat = (a) => a.close ? '<span class="pm-pastille neutre">ⓘ close, lecture seule</span>' : a.lib === S.defaut ? '<span class="pm-pastille succes"><span aria-hidden="true">✓</span> par défaut pour tous</span>' : a.lib < S.defaut ? '<span class="pm-pastille info">ⓘ à terminer</span>' : '<span class="pm-pastille info">ⓘ en préparation</span>';
        const travail = (a) => a.lib === S.travail ? `<a class="pm-btn pm-petit" href="${esc(D.urls.calendrier)}">Calendrier</a>` : a.acces ? `<button type="button" class="pm-btn pm-petit" data-a="choisir|${a.lib}" data-k="choisir|${a.lib}">Travailler sur ${a.lib} (moi seulement)</button>` : `<span class="pm-discret">ni droit ni module en ${a.lib}</span>`;
        return `${nouv ? formAnnee() : ''}<div class="lm-boite"><table class="lm-table en-lecture"><thead><tr><th scope="col">Année</th><th scope="col">Premier lundi</th><th scope="col">Dernier dimanche</th><th scope="col" class="en-d">Semaines</th><th scope="col">État</th><th scope="col"><span class="pm-sr">Actions</span></th></tr></thead><tbody>
            ${[...S.annees].reverse().map((a) => { const s = suivante(a), c = communes(a, s).length; return `<tr><th scope="row"><strong>${a.lib}</strong>${a.lib === S.travail ? ' <span class="pm-badge">vous y travaillez</span>' : ''}</th><td>${peut && !a.close && !a.planifie ? `<input type="date" data-k="lundi|${a.lib}" value="${a.lundi}" aria-label="Premier lundi, ${a.lib}">` : `${long(a.lundi)}${!a.close && peut ? `<span class="i3-petit">fixé${N}: des séances sont planifiées</span>` : ''}`}</td><td>${long(fin(a))}${c ? `<span class="i3-petit">${pl(c, 'semaine commune', 'semaines communes')} avec ${s.lib}</span>` : ''}</td><td class="en-d">${a.nbS}</td><td>${etat(a)}</td>
                <td class="en-d"><span class="en-actions">${peut && !a.close ? `<button type="button" class="pm-btn pm-petit" data-a="prolonger|${a.lib}" data-k="prolonger|${a.lib}" aria-expanded="${prol?.lib === a.lib}">Prolonger<span class="pm-sr"> ${a.lib}</span>…</button>` : ''}${peut && !a.close && a.lib !== S.defaut ? `<button type="button" class="pm-btn pm-petit" data-a="defaut|${a.lib}" data-k="defaut|${a.lib}">Définir par défaut pour tous<span class="pm-sr">, ${a.lib}</span></button>` : ''}${travail(a)}</span></td></tr>${prol?.lib === a.lib ? `<tr class="en-sous"><td colspan="6">${formProl(a)}</td></tr>` : ''}`; }).join('') || '<tr><td colspan="6">Aucune année.</td></tr>'}</tbody></table></div>
            <p class="pm-discret">L'année par défaut est celle que chacun voit à la connexion.</p>`;
    }
    function formProl(a) {
        const s = suivante(a), n = prol.n, x = {...a, nbS: a.nbS + n}, c = communes(x, s), ret = a.ajoutees > 0 && (!s || plus(suite(a), -7) >= s.lundi);
        return `<div class="en-detail"><label>Ajouter <select data-k="prol" id="f-prol">${opt([1, 2, 3, 4], n)}</select> ${n > 1 ? 'semaines' : 'semaine'}</label> <span>${a.lib} finira le ${long(fin(x))}.</span></div>
            <p class="i3-prol">${c.length ? `<span class="i3-info">ⓘ ${pl(c.length, 'semaine sera commune', 'semaines seront communes')} avec ${s.lib}</span>, dont la rentrée ne bouge pas. ${COMMUN} ` : ''}Les promotions n'ont pas cours les semaines ajoutées tant qu'on ne les coche pas dans leur calendrier.</p>
            <div class="en-detail"><button type="button" class="pm-btn pm-petit pm-principal" data-a="prol-ok">Prolonger</button>${ret ? '<button type="button" class="pm-btn pm-petit" data-a="prol-moins">Retirer la dernière semaine ajoutée</button>' : ''}<button type="button" class="pm-btn pm-petit" data-a="prolonger|${a.lib}">Fermer</button></div>`;
    }
    function formAnnee() {
        const p = der(), ok = nouv.lundi && jour(nouv.lundi) === 0, ec = ok && p ? ecart(nouv.lundi, p) : 0, x = ok && {lundi: ec > 0 && nouv.trou === 'avant' ? suite(p) : nouv.lundi, nbS: 52}, loin = ec > 4, tot = ok && p && nouv.lundi <= p.lundi;
        return `<form class="en-panneau" id="f-annee" novalidate><div class="en-tete"><h2>Ouvrir l'année ${nouv.lib}</h2></div><div class="en-ligne"><label>Premier lundi <input type="date" data-k="n-lundi" value="${nouv.lundi}"></label>${ok ? '' : `<span class="en-err" role="alert">⛔ ${nouv.lundi ? `${esc(fr(nouv.lundi, {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'}))} n'est pas un lundi. <button type="button" class="pm-btn pm-petit" data-a="lundi-proche">Prendre le ${esc(fr(plus(nouv.lundi, -jour(nouv.lundi)), {day: 'numeric', month: 'long'}))}</button>` : 'Choisissez une date.'}</span>`}</div>
            ${ok && ec < 0 && !tot ? `<p><span class="i3-info">ⓘ ${pl(-ec, 'semaine sera commune', 'semaines seront communes')} avec ${p.lib}</span>, qui va jusqu'au ${long(fin(p))}. ${COMMUN}</p>` : ''}${tot ? `<p class="en-err">⛔ ${nouv.lib} doit commencer après ${p.lib}, le ${long(p.lundi)}.</p>` : ''}${ok && loin ? `<p class="en-err">⛔ ${p.lib} finit le ${long(fin(p))}${N}: il manquerait ${ec} semaines entre les deux années.</p>` : ''}
            ${ok && ec > 0 && !loin ? `<fieldset class="i3-choix"><legend class="i3-alerte">⚠ ${pl(ec, 'semaine n\'est', 'semaines ne sont')} dans aucune année${N}: du ${long(suite(p))} au ${long(plus(nouv.lundi, -1))}. Que faire${N}?</legend><label><input type="radio" name="trou" value="avant" data-k="t-avant"${nouv.trou === 'avant' ? ' checked' : ''}> Commencer ${nouv.lib} plus tôt, le ${long(suite(p))}</label>${p.close ? '' : `<label><input type="radio" name="trou" value="prol" data-k="t-prol"${nouv.trou === 'prol' ? ' checked' : ''}> Prolonger ${p.lib} jusqu'au ${long(plus(nouv.lundi, -1))}</label>`}</fieldset>` : ''}
            ${x && !tot && !loin ? `<p><strong>52 semaines</strong>, du ${long(x.lundi)} au ${long(fin(x))}, jours fériés calculés.</p>` : ''}
            ${p ? `<p>Repris de ${p.lib}, à ajuster ensuite${N}: statuts et obligations, nombre de salles par type, volume maximal de la composante. Les formations et les modules viennent plus tard, par la reconduction ou la création.</p>` : `<p>Première année dans l'outil${N}: aucun paramètre à reprendre, tout est à saisir.</p>`}
            ${nouv.erreur ? `<p class="en-err" role="alert">⛔ ${nb(esc(nouv.erreur))}</p>` : ''}
            <div class="en-ligne"><button type="submit" class="pm-btn pm-principal" data-k="n-ok"${ok && !tot && !loin && (ec <= 0 || nouv.trou) ? '' : ' disabled'}>Ouvrir ${esc(nouv.lib)}</button><button type="button" class="pm-btn" data-a="annuler-an">Annuler</button></div></form>`;
    }
    function dessin() {
        PL.lecture(!S.peut, 'les années se gèrent avec la modification en planification sur la composante. Vous pouvez choisir celle sur laquelle vous travaillez.');
        $('contenu').innerHTML = vue();
    }

    // une demande à la fois ; un conflit rend l'état à jour. dire : le message ; inverse : la demande qu'envoie « Annuler » ; rate : que faire d'un refus (sinon, le message en haut)
    async function demander(quoi, corps, {dire, inverse, rate, focus = '#titre'}) {
        if (occupe) return;
        occupe = true; const menu = `${S.travail}|${S.defaut}`, r = await envoyer(D.urls[`annee_${quoi}`], corps, D.jeton); occupe = false;
        if (r.etat) S = r.etat;
        if (!r.ok) { if (r.etat) prol = null; if (rate && !r.etat) rate(r); else refuser(r, focus); return; }
        const t = dire(r), inv = typeof inverse === 'function' ? inverse(r) : inverse;
        // le menu et le bandeau portent l'année de travail et l'année par défaut : la page se recharge, le message suit
        if (`${S.travail}|${S.defaut}` !== menu) { try { sessionStorage.setItem('planif-annees', JSON.stringify({t, inv})); } catch (e) { /* stockage indisponible : le message se perd, pas l'enregistrement */ } location.reload(); return; }
        X.noter(t, inv); X.dessiner(focus);
    }
    function refuser(r, focus) { const e = $('etat').innerHTML; X.noter(`⛔ ${esc(r.erreur)}`); $('etat').innerHTML = e; X.dessiner(focus); }
    const X = PL.ecran({racine, lire: () => null, remettre: ({quoi, corps}) => { demander(quoi, corps, {dire: () => 'Annulé.'}); }, dessin, actions: {
        choisir: (l) => demander('choisir', {annee: l}, {dire: () => `Vous travaillez sur ${l}. Pour les autres, rien ne change.`}),
        defaut: (l) => { const avant = S.defaut || ''; demander('defaut', {annee: l, avant}, {dire: (r) => `✓ ${l} est l'année par défaut : chacun la verra à sa prochaine connexion. ${esc(r.avertissement)}`, inverse: avant && !A(avant)?.close ? {quoi: 'defaut', corps: {annee: avant, avant: l}} : null}); },
        nouvelle: () => { const p = der(), y = S.prochaine.slice(0, 4); let l = p ? suite(p) : `${y}-09-01`; l = plus(l, -jour(l)); nouv = {lib: S.prochaine, lundi: l, trou: ''}; prol = null; X.taire(); X.dessiner('[data-k="n-lundi"]'); },
        'annuler-an': () => { nouv = null; X.dessiner('[data-a="nouvelle"]'); }, 'lundi-proche': () => { nouv.lundi = plus(nouv.lundi, -jour(nouv.lundi)); X.dessiner('[data-k="n-lundi"]'); },
        prolonger: (l) => { prol = prol?.lib === l ? null : {lib: l, n: 1}; nouv = null; X.taire(); X.dessiner(`[data-k="prolonger|${l}"]`); if (prol) $('f-prol').focus(); },
        'prol-ok': () => { const {lib, n} = prol, nbS = A(lib).nbS; demander('prolonger', {annee: lib, avant: String(nbS), semaines: String(n)}, {inverse: {quoi: 'retirer', corps: {annee: lib, avant: String(nbS + n), semaines: String(n)}}, dire: () => { prol = null; const a = A(lib), c = communes(a, suivante(a)).length; return `✓ ${lib} : ${pl(n, 'semaine ajoutée', 'semaines ajoutées')}, jusqu'au ${long(fin(a))}.${c ? ` ${pl(c, 'semaine commune', 'semaines communes')} avec ${suivante(a).lib}, dont la rentrée ne bouge pas.` : ''}`; }}); },
        'prol-moins': () => { const {lib} = prol, nbS = A(lib).nbS; demander('retirer', {annee: lib, avant: String(nbS), semaines: '1'}, {inverse: {quoi: 'prolonger', corps: {annee: lib, avant: String(nbS - 1), semaines: '1'}}, dire: () => { prol = null; return `✓ ${lib} finit le ${long(fin(A(lib)))}.`; }}); },
    }});
    racine.addEventListener('change', (ev) => {
        const t = ev.target;
        if (t.id === 'f-prol') { prol.n = Number(t.value); X.apres(X.dessiner); } else if (t.name === 'trou') { nouv.trou = t.value; X.apres(X.dessiner); }
    });
    // une date se valide en quittant le champ ou par Entrée, pas à chaque chiffre tapé
    function dater(t) {
        const [k, l] = t.dataset.k.split('|'), v = t.value;
        if (k === 'n-lundi') { if (nouv && v !== nouv.lundi) { nouv.lundi = v; nouv.trou = ''; nouv.erreur = ''; X.apres(X.dessiner); } return; }
        const avant = A(l).lundi; if (v === avant) return PL.erreur();
        if (!v || jour(v) !== 0) return PL.erreur(t, 'Ce n\'est pas un lundi.');
        demander('lundi', {annee: l, avant, valeur: v}, {
            focus: `[data-k="lundi|${l}"]`, rate: (r) => PL.erreur(racine.querySelector(`[data-k="lundi|${l}"]`), esc(r.erreur)), inverse: {quoi: 'lundi', corps: {annee: l, avant: v, valeur: avant}},
            dire: () => { const a = A(l), p = S.annees[S.annees.indexOf(a) - 1], e = p ? ecart(v, p) : 0; return `✓ ${l} commence le ${long(v)} : semaines et jours fériés recalculés, vos corrections sont gardées.${e < 0 ? ` ${pl(-e, 'semaine commune', 'semaines communes')} avec ${p.lib}.` : ''}`; },
        });
    }
    racine.addEventListener('focusout', (ev) => { if (ev.target.matches('input[type=date][data-k]') && ev.target.isConnected && ev.target.value !== ev.target.defaultValue) dater(ev.target); });
    racine.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' && ev.target.matches('input[type=date][data-k]')) { ev.preventDefault(); ev.stopImmediatePropagation(); dater(ev.target); } }, true);
    racine.addEventListener('submit', (ev) => {
        ev.preventDefault(); const {lib, lundi, trou} = nouv, p = der(), e = p ? ecart(lundi, p) : 0;
        demander('ouvrir', {annee: lib, lundi, trou: e > 0 ? trou : ''}, {
            inverse: (r) => p ? {quoi: 'annuler', corps: {annee: lib, rendre: String(r.ajoutees)}} : null, rate: (r) => { nouv.erreur = r.erreur; X.dessiner('[data-k="n-ok"]'); },
            dire: (r) => { nouv = null; const q = p && A(p.lib); return `✓ ${lib} est ouverte, en préparation.${r.ajoutees ? ` ${q.lib} finit le ${long(fin(q))}.` : ''} Vérifiez ensuite son calendrier et ses référentiels.`; },
        });
    });
    PL.colonnes(racine);
    try { const m = JSON.parse(sessionStorage.getItem('planif-annees')); sessionStorage.removeItem('planif-annees'); if (m) { X.noter(m.t, m.inv); $('etat').innerHTML = ''; } } catch (e) { /* stockage indisponible */ }
    X.dessiner();
})();
