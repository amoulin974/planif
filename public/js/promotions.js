/* Promotions (UC-15), repris du wireframe /wireframes/formations de l'analyse : maquette de chaque semestre, tableau des promotions,
   création depuis les étapes de la maquette. Sert à deux écrans : le détail d'une formation (formations.js) et « Promotions »
   (?vue=promotions du wireframe, en bas de ce fichier). L'état vient du serveur, qui le renvoie après chaque enregistrement. */
window.PromosListe = ({racine, general, etat, poser, dessiner, dire, salir}) => {
    const {$, N, esc, nb, pl, plat, opt, envoyer, apres} = window.PL, finClic = () => new Promise(apres), D = window.PL.donnees().promos;
    const form = (cle) => etat().formations.find((f) => f.cle === cle), toutes = () => etat().formations.flatMap((f) => f.promotions.map((p) => ({...p, f: f.cle})));
    const pro = (id) => toutes().find((p) => p.id === Number(id)), maq = (f, id) => f.maquettes.find((m) => m.id === String(id));
    const an = (f, id) => maq(f, id)?.an || 'à choisir', url = (id) => D.liens.promotion.replace(/0$/, id);
    const publicDe = (x) => [x.parcours && `parcours ${x.parcours}`, x.modalite === 'commune' ? 'initial et alternance' : x.modalite].filter(Boolean).join(', ') || 'non précisé';
    const publicCourt = (x) => [x.parcours, {initial: 'FI', alternance: 'FA', commune: 'FI + FA'}[x.modalite]].filter(Boolean).join(', ');
    const manques = (p) => [!p.maquette && 'étape', !p.codeHyperplanning && 'code Hyperplanning', !p.effectif && 'effectif', p.sansId && `${pl(p.sansId, 'groupe', 'groupes')} sans identifiant`].filter(Boolean);
    const aFaire = (l) => l.filter((p) => manques(p).length).length;
    // création : panneau ouvert ('depuis' ou 'une'), semestre voulu, lignes proposées ; changement de maquette à confirmer
    let choix = new Set(), menu = null, refus = null, panneau = null, brouillon = null, chg = null, courant = null;
    const oublier = () => { choix.clear(); menu = null; panneau = null; brouillon = null; chg = null; };

    /** Envoie, garde l'état rendu et rend la réponse ; un refus s'affiche dans le message, sauf si l'appelant s'en charge. */
    async function demander(quoi, corps, muet) {
        const r = await envoyer(D.urls[quoi], {annee: etat().annee, ...corps}, D.jeton);
        if (r.ok) poser(r.etat); else if (r.confirmer) $('etat').textContent = ''; else if (!muet) dire(r.erreur);
        return r;
    }
    async function agir(quoi, corps, focus) {
        const r = await demander(quoi, corps);
        if (r.ok) dire(r.message, r.annuler);
        dessiner(focus);
        return r;
    }
    async function annuler(jeton) { choix.clear(); const r = await agir('annuler', {jeton}, general ? '#titre' : '#d-titre'); if (r.ok) $('annonce').textContent = 'Annulé'; }

    // ---------- promotion d'avant les étapes : lui donner son semestre et son étape ----------
    function completer(f, p) {
        // le semestre de la promotion est connu : seules ses étapes ; une seule possible : choisie d'office
        const l = f.publics.filter((x) => !x.existe && (!p.s || x.s === p.s)), d = l.find((x) => x.completer === p.id) || (l.length === 1 ? l[0] : null);
        return `<div class="en-detail">${l.length ? `<label>Semestre et étape <select data-etape="${p.id}">${opt(l.map((x) => [`${x.s}|${x.etape}`, `S${x.s}, ${x.etapeNom}${x.recouvre ? ` (recouvre ${x.recouvre})` : ''}`]), d ? `${d.s}|${d.etape}` : '', 'à choisir')}</select></label><button type="button" class="pm-btn pm-petit" data-pa="completer">Compléter</button>${refus ? `<span class="en-err" role="alert">⛔ ${nb(esc(refus))}</span>` : ''}<span class="pm-discret">Parcours et modalité viennent de l'étape${N}; ses groupes, ses semaines et ses modules restent.</span>` : `<span class="fo-alerte">⚠ ${p.s && f.choix[p.s] ? `Aucune étape libre au semestre ${p.s}${N}: ajoutez-la dans la maquette.` : `Aucune étape libre${N}: choisissez d'abord la maquette du semestre${p.s ? ` ${p.s}` : ''}.`}</span>`}</div>`;
    }

    // ---------- tableau ----------
    const texteManque = (p) => { const m = manques(p).join(', '); return m ? `<span class="fo-alerte">⚠ ${esc(general ? m : m.replace('code Hyperplanning', 'code').replace(' sans identifiant', ' sans id.'))}</span>` : '<span class="pm-discret">✓ complète</span>'; };
    const texteEtat = (p) => (p.etat === 'ouverte' ? '<span class="pm-discret">ouverte</span>' : `<span class="pm-pastille neutre">${p.etat === 'fermée' ? 'ⓘ' : '🔒'} ${esc(p.etat)}</span>`) + (p.depuis ? ` <span class="pm-discret">le ${esc(p.depuis)}</span>` : '');
    function tableau(l, groupes) {
        const mod = l.some((p) => p.modif), nbCol = general ? 10 : 9;
        const ligne = (p) => {
            const f = form(p.f), d = p.modif, c = (k, lib, cl) => d ? `<input class="${cl}${k === 'codeHyperplanning' && !p[k] ? ' en-manque' : ''}" data-p="${k}|${p.id}" data-avant="${esc(p[k])}" value="${esc(p[k])}" aria-label="${lib}, ${esc(p.nom)}" maxlength="${k === 'effectif' ? 5 : 30}"${k === 'effectif' ? ' inputmode="numeric"' : ''} autocomplete="off">` : esc(p[k]);
            const autres = p.possibles.filter((m) => m !== f.choix[p.s]).map((m) => [m, `${an(f, m)}, par exception`]);
            return `<tr class="${choix.has(p.id) ? 'fo-choisie' : ''}" data-promo="${p.id}">${mod ? `<td>${d ? `<input type="checkbox" class="fo-coche" data-choix="${p.id}"${choix.has(p.id) ? ' checked' : ''} aria-label="Choisir ${esc(p.nom)}">` : ''}</td>` : ''}<th scope="row"><a href="${esc(url(p.id))}" title="${esc(p.court)}">${esc(p.nom)}</a></th>${general ? `<td>${p.s ? `S${p.s}` : ''}</td>` : ''}<td title="${esc(publicDe(p))}">${esc(general ? publicDe(p) : publicCourt(p))}${general ? '' : `<span class="pm-sr"> (${esc(publicDe(p))})</span>`}</td><td title="${esc(maq(f, p.maquette)?.nom)}">${p.maquette ? esc(an(f, p.maquette)) : !(p.s && f.choix[p.s]) ? '<span class="fo-alerte">⚠ aucune</span>' : d ? `<button type="button" class="lm-lien fo-alerte" data-menu="${p.id}" title="La maquette du semestre est choisie ; il reste à dire quelle étape suit cette promotion">⚠ étape à choisir</button>` : '<span class="fo-alerte">⚠ étape à choisir</span>'}${p.exception ? ' <span class="pm-badge" title="Différente de celle du semestre">exception</span>' : ''}</td><td class="en-d">${c('effectif', 'Effectif', 'fo-eff')}</td><td>${c('codeHyperplanning', 'Code pour Hyperplanning', 'fo-hp')}</td><td class="en-d">${p.modules.length || '<span class="pm-discret">0</span>'}</td>
                <td>${texteEtat(p)}</td><td class="fo-manque" data-manque="${p.id}" title="${esc(manques(p).join(', '))}">${texteManque(p)}</td>
                ${mod ? `<td>${d ? `<button type="button" class="pm-btn pm-petit pm-leger" data-menu="${p.id}" aria-expanded="${menu === p.id}" aria-label="Autres actions, ${esc(p.nom)}">…</button>` : ''}</td>` : ''}</tr>
                ${menu === p.id ? `<tr class="en-sous"><td colspan="${nbCol + 1}">${p.maquette ? `<div class="en-detail"><label>Maquette suivie <select data-exc="${p.id}">${opt([['', `celle du semestre (${an(f, f.choix[p.s])})`], ...autres], p.exception ? p.maquette : '')}</select></label>${autres.length ? '' : '<span class="pm-discret">Aucune autre maquette n\'a d\'étape pour ce public.</span>'}</div>` : completer(f, p)}<div class="en-detail"><button type="button" class="pm-btn pm-petit pm-danger" data-x="${p.id}"${p.modules.length ? ` disabled aria-describedby="r-${p.id}"` : ''}>Supprimer la promotion</button><span id="r-${p.id}">${nb(p.modules.length ? `Impossible : ${pl(p.modules.length, 'module rattaché', 'modules rattachés')} (${esc(p.modules.join(', '))}). Elle reste dans son année ; il suffira de ne pas la reconduire.` : 'Elle est vide : aucun module.')}</span><button type="button" class="pm-btn pm-petit" data-pa="fermer-menu">Fermer</button></div></td></tr>` : ''}`;
        };
        const tC = l.filter((p) => p.modif), n = tC.filter((p) => choix.has(p.id)).length;
        return `<div class="fo-barre${n ? ' actif' : ''}">${n ? `<strong>${pl(n, 'promotion choisie', 'promotions choisies')}</strong><button type="button" class="pm-btn pm-petit" data-etat="ouverte">Ouvrir à la modification</button><button type="button" class="pm-btn pm-petit" data-etat="fermée">Fermer à la modification</button><button type="button" class="lm-lien" data-pa="aucun">Tout décocher</button>` : `<span class="pm-discret">${pl(l.length, 'promotion', 'promotions')}${mod ? `. Cochez-en, ou cochez ${general ? 'une formation entière' : 'un semestre entier'}, pour les ouvrir ou les fermer ensemble.` : ''}</span>`}</div>
            <div class="lm-boite"><table class="lm-table en-lecture"><caption class="pm-sr">Promotions, ${esc(etat().annee)}</caption><thead><tr>${mod ? `<th scope="col"><input type="checkbox" class="fo-coche" data-lot="${tC.map((p) => p.id).join(',')}" aria-label="Tout choisir"></th>` : ''}<th scope="col">Promotion</th>${general ? '<th scope="col">Semestre</th>' : ''}<th scope="col">Public</th><th scope="col">Maquette</th><th scope="col" class="en-d">Effectif</th><th scope="col">Code Hyperpl.</th><th scope="col" class="en-d">Modules</th><th scope="col">Modification</th><th scope="col">À compléter</th>${mod ? '<th scope="col"><span class="pm-sr">Autres actions</span></th>' : ''}</tr></thead>
            ${groupes.map((g) => { const ids = g.l.filter((p) => p.modif).map((p) => p.id); return `<tbody><tr class="fo-dept">${mod ? `<td>${ids.length ? `<input type="checkbox" class="fo-coche" data-lot="${ids.join(',')}" aria-label="Choisir tout, ${esc(g.nom)}">` : ''}</td>` : ''}<th scope="rowgroup" colspan="${nbCol}">${esc(g.nom)} <span class="pm-discret">${g.l.length ? `${g.l.length > 1 ? `${pl(g.l.length, 'promotion', 'promotions')}, ` : ''}${pl(g.l.reduce((t, p) => t + Number(p.effectif), 0), 'étudiant', 'étudiants')}` : 'aucune promotion'}</span>${g.maq !== undefined ? ` <span class="${g.maq ? 'pm-discret' : 'fo-alerte'}">${g.maq ? `· maquette ${esc(g.maq)}` : '⚠ maquette à choisir'}</span>` : ''}${!g.l.length && g.creer ? ` <button type="button" class="pm-btn pm-petit" data-creer="${g.creer}">Créer…</button>` : ''}</th></tr>${g.l.map(ligne).join('')}</tbody>`; }).join('')}</table></div>`;
    }

    // ---------- maquette appliquée à chaque semestre, pour l'année ----------
    function choixMaq(f, l) {
        const d = f.modifPromos, rep = d && l.length > 1 && l.some((x) => !f.choix[x] && f.choixAvant[x]), c = chg && chg.f === f.cle && l.includes(chg.s) ? chg : null;
        const conf = c ? (() => { const i = c.info, t = [i.promotions && `${pl(i.promotions, 'promotion passera', 'promotions passeront')} ${i.de ? `de ${i.de} ` : ''}à ${i.a}.`, i.modules && `${pl(i.modules, 'module sera rattaché', 'modules seront rattachés')} aux éléments correspondants de la nouvelle maquette.`, i.sans.length && `Sans correspondance, ils gardent leur élément actuel : ${i.sans.join(', ')}.`, i.restent.length && `Sans étape pour leur public, elles gardent leur maquette, par exception : ${i.restent.join(', ')}.`].filter(Boolean).join(' '); return `<div class="en-detail fo-doute" role="alertdialog" aria-label="Changer la maquette du semestre ${c.s}"><span>${nb(esc(`Semestre ${c.s} : ${t}`))}</span><button type="button" class="pm-btn pm-petit pm-principal" data-pa="chg-oui">Changer</button><button type="button" class="pm-btn pm-petit" data-pa="chg-non">Annuler</button></div>`; })() : '';
        return `<fieldset class="fo-sm"><legend>${l.length > 1 ? `Maquette appliquée à chaque semestre en ${esc(etat().annee)}` : `Maquette appliquée en ${esc(etat().annee)}`}</legend>${l.map((x) => { const v = c?.s === x ? c.m : f.choix[x]; return `<label>${l.length > 1 ? `Semestre ${x}` : '<span class="pm-sr">Maquette</span>'} <select data-sm="${x}" class="${v ? '' : 'en-manque'}"${d ? '' : ' disabled'}>${opt(f.maquettes.filter((m) => m.semestres.includes(x)).map((m) => [m.id, l.length > 1 ? m.an : m.nom]), v, 'à choisir')}</select></label>`; }).join('')}${rep ? '<button type="button" class="pm-btn pm-petit" data-pa="comme">Reprendre les choix de l\'année précédente</button>' : ''}</fieldset>${conf}`;
    }
    async function choisir(s, valeur, confirme) {
        const f = form(courant), r = await demander('maquette', {formation: f.cle, semestre: String(s), avant: f.choix[s] || '', valeur, confirme: confirme ? '1' : ''});
        chg = r.confirmer ? {f: f.cle, s, m: valeur, info: r.confirmer} : null;
        if (r.ok) { dire(r.message, r.annuler); if (panneau) { brouillon = null; salir(false); } }
        dessiner(chg ? '[data-pa="chg-non"]' : `[data-sm="${s}"]`);
        if (r.statut === 409 && r.actuel !== undefined) dire(`${r.erreur} Valeur enregistrée : ${r.actuelNom}. Rechargez la page.`), dessiner();
    }

    // ---------- créer depuis la maquette ----------
    const publics = (f, sm) => f.publics.filter((x) => !sm || x.s === sm).map((x) => ({...x, k: `${x.s}|${x.etape}`, hp: '', ...(x.completer && pro(x.completer) ? {nom: pro(x.completer).nom, effectif: pro(x.completer).effectif, hp: pro(x.completer).codeHyperplanning} : {}), pris: !x.existe && !x.recouvre}));
    function panDepuis(f, sm) {
        brouillon = brouillon || publics(f, sm); const l = brouillon.filter((x) => !x.existe), ex = brouillon.filter((x) => x.existe), sans = (sm ? [sm] : f.semestres).filter((x) => !f.choix[x]); let s0 = 0;
        const ligne = (x) => { const i = brouillon.indexOf(x), n = esc(x.nom), fige = x.completer ? ' disabled' : ''; return `${x.s !== s0 ? `<tr class="fo-dept"><th scope="rowgroup" colspan="6">Semestre ${s0 = x.s} <span class="pm-discret">· maquette ${esc(an(f, x.maquette))}</span></th></tr>` : ''}<tr data-l="${i}"><td><input type="checkbox" class="fo-coche" data-b="pris|${i}"${x.pris ? ' checked' : ''} aria-label="${x.completer ? 'Compléter' : 'Créer'} ${n}"></td><td><input class="fo-lib" data-b="nom|${i}" value="${n}" maxlength="80" aria-label="Nom, ${n}"${fige}>${x.completer ? `<span class="fo-alerte fo-bas">⚠ existe déjà, sans étape${N}: elle sera complétée, pas recréée</span>` : ''}${x.recouvre ? `<span class="fo-alerte fo-bas">⚠ recouvre ${esc(x.recouvre)}, qui existe déjà</span>` : ''}</td><td title="${esc(publicDe(x))}">${esc(publicCourt(x))}<span class="pm-sr"> (${esc(publicDe(x))})</span></td><td class="en-d"><input class="fo-eff" data-b="effectif|${i}" inputmode="numeric" value="${esc(x.effectif)}" aria-label="Effectif, ${n}"${fige}></td><td><input class="fo-hp" data-b="hp|${i}" value="${esc(x.hp)}" maxlength="30" aria-label="Code pour Hyperplanning, ${n}"${fige}></td><td>${x.completer ? '<span class="pm-discret">garde les siens</span>' : esc(Object.values(x.groupes).join(' · '))}</td></tr>`; };
        return `<div class="en-panneau" id="f-depuis" role="group" aria-label="Créer les promotions"><div class="en-tete"><h3>Créer les promotions ${esc(etat().annee)}${sm ? ` du semestre ${sm}` : ''}</h3></div>
            <p class="pm-discret">Une promotion par étape de la maquette appliquée à chaque semestre. Les groupes sont créés avec les nombres de la maquette${N}; leurs identifiants Hyperplanning se saisissent dans chaque promotion.</p>
            ${sans.length ? `<p class="fo-alerte">⚠ Rien n'est proposé pour ${sans.length > 1 ? `les semestres ${sans.join(', ')}` : `le semestre ${sans[0]}`}${N}: choisissez d'abord ${sans.length > 1 ? 'leur' : 'sa'} maquette, juste au-dessus.</p>` : ''}
            ${l.length ? `<div class="lm-boite"><table class="lm-table en-lecture"><thead><tr><th scope="col"><span class="pm-sr">Créer</span></th><th scope="col">Nom de la promotion</th><th scope="col">Public</th><th scope="col" class="en-d">Effectif</th><th scope="col">Code Hyperpl.</th><th scope="col">Groupes créés</th></tr></thead><tbody>${l.map(ligne).join('')}</tbody></table></div>` : ex.length ? '<p>✓ Toutes les promotions existent déjà.</p>' : ''}
            ${ex.length ? `<details class="fo-existe"><summary>${pl(ex.length, 'promotion existe déjà', 'promotions existent déjà')}</summary><ul class="fo-liste">${ex.map((x) => { const p = pro(x.existe); return p ? `<li>${esc(p.nom)} <span class="pm-discret">maquette ${esc(an(f, p.maquette))}</span></li>` : ''; }).join('')}</ul></details>` : ''}
            <div class="fo-erreur" id="p-err" role="alert" hidden></div>
            <div class="en-ligne fo-bas">${l.length ? '<button type="button" class="pm-btn pm-principal" data-pa="lot"></button>' : ''}<button type="button" class="pm-btn" data-pa="fermer">${l.length ? 'Annuler' : 'Fermer'}</button></div></div>`;
    }
    const pris = () => brouillon.filter((x) => x.pris && !x.existe);
    function resume() { const b = racine.querySelector('[data-pa="lot"]'); if (!b) return; const k = pris().filter((x) => x.completer).length, n = pris().length - k; b.disabled = !n && !k; b.textContent = [n && `Créer ${pl(n, 'promotion', 'promotions')}`, k && (n ? `en compléter ${k}` : `Compléter ${pl(k, 'promotion', 'promotions')}`)].filter(Boolean).join(' et ') || 'Aucune promotion cochée'; }
    function panUne(f, sm) {
        const l = brouillon = brouillon || publics(f, sm);
        if (!l.length) return `<div class="en-panneau"><p class="fo-alerte">⚠ Choisissez d'abord la maquette ${sm ? 'du semestre' : 'd\'au moins un semestre'}, juste au-dessus.</p><button type="button" class="pm-btn" data-pa="fermer">Fermer</button></div>`;
        const x = l.find((y) => !y.existe && !y.completer) || l[0];
        return `<form class="en-panneau" id="f-une" autocomplete="off" novalidate><div class="en-tete"><h3>Créer une promotion ${esc(etat().annee)}</h3></div><div class="fo-champs"><label>Semestre et public<select name="k">${opt(l.map((y) => [y.k, `S${y.s}, ${publicDe(y)}${y.existe ? ' (existe)' : y.completer ? ' (existe, à compléter)' : ''}`]), x.k)}</select></label><label>Nom<input name="nom" value="${esc(x.nom)}" maxlength="80"></label><label>Effectif<input name="effectif" inputmode="numeric" value="${esc(x.effectif)}"></label><label>Code pour Hyperplanning<input name="hp" maxlength="30"><span class="en-aide">peut être complété plus tard</span></label></div><p class="pm-discret" id="u-g">${suiteUne(f, x)}</p><div class="fo-erreur" id="p-err" role="alert" hidden></div><div class="en-ligne fo-bas"><button type="submit" class="pm-btn pm-principal">Créer la promotion</button><button type="button" class="pm-btn" data-pa="fermer">Annuler</button></div></form>`;
    }
    const suiteUne = (f, x) => `Maquette ${esc(an(f, x.maquette))}. Groupes créés${N}: ${esc(Object.values(x.groupes).join(' · '))}`;
    const ligneEnvoyee = (x, plus) => ({etape: x.etape, s: String(x.s), nom: x.nom, effectif: String(x.effectif), hp: x.hp, ...plus});
    async function creerLot() {
        const l = pris(), b = racine.querySelector('[data-pa="lot"]'); if (!l.length || b.disabled) return;
        erreurLigne(); b.disabled = true;
        const r = await demander('creer', {formation: courant, lignes: l.map((x) => ligneEnvoyee(x, {sur: x.recouvre ? '1' : '', completer: x.completer ? String(x.completer) : ''}))}, true);
        if (r.ok) { panneau = null; brouillon = null; salir(false); dire(r.message, r.annuler); return dessiner('#d-titre'); }
        resume(); if (r.ligne !== undefined && ['nom', 'effectif', 'hp'].includes(r.champ)) erreurLigne(brouillon.indexOf(l[r.ligne]), r.champ, r.erreur); else erreurPan(r);
    }
    function erreurPan(r) { const z = $('p-err'); z.hidden = !r; z.innerHTML = r ? `<span>⛔ ${nb(esc(r.erreur))}</span>${r.ouvrir ? `<a href="${esc(url(r.ouvrir))}">L'ouvrir</a>` : ''}` : ''; }
    function erreurLigne(i, champ, t) {
        racine.querySelectorAll('.fo-err').forEach((x) => x.remove()); racine.querySelectorAll('#f-depuis [aria-invalid]').forEach((x) => { x.removeAttribute('aria-invalid'); x.removeAttribute('aria-describedby'); }); if (!t) return;
        const c = racine.querySelector(`[data-b="${champ}|${i}"]`); c.setAttribute('aria-invalid', 'true'); c.setAttribute('aria-describedby', 'err-l'); c.closest('tr').insertAdjacentHTML('afterend', `<tr class="fo-err"><td></td><td colspan="5"><span class="en-err" id="err-l" role="alert">⛔ ${nb(esc(t))}</span></td></tr>`); c.focus();
    }
    async function creerUne(o) {
        const v = Object.fromEntries(new FormData(o)), x = brouillon.find((y) => y.k === v.k), b = o.querySelector('[type=submit]'); if (b.disabled) return;
        b.disabled = true; const r = await demander('creer', {formation: courant, lignes: [ligneEnvoyee({...x, ...v}, {sur: o.dataset.sur === v.k ? '1' : ''})]}, true); b.disabled = false;
        if (r.ok) { panneau = null; brouillon = null; salir(false); dire(r.message, r.annuler); return dessiner('#d-titre'); }
        if (r.recouvre) o.dataset.sur = v.k;
        o.querySelectorAll('[aria-invalid]').forEach((c) => c.removeAttribute('aria-invalid')); erreurPan(r);
        const c = o.elements[r.champ]; if (c) { c.setAttribute('aria-invalid', 'true'); c.focus(); }
    }
    const ouvrir = (p) => { oublier(); panneau = p; dire(''); dessiner(p === 'une' ? '#f-une [name=k], [data-pa="fermer"]' : '#f-depuis [data-b], [data-pa="fermer"]'); };
    const fermer = () => { const p = panneau; panneau = null; brouillon = null; salir(false); dessiner(`[data-pa="${p}"]`); };

    // ---------- un champ du tableau ----------
    const caseDe = (k) => racine.querySelector(`[data-p="${k}"]`);
    function erreurCase(t, r) {
        racine.querySelectorAll('.fo-err').forEach((x) => x.remove()); racine.querySelectorAll('[data-p][aria-invalid]').forEach((x) => { x.removeAttribute('aria-invalid'); x.removeAttribute('aria-describedby'); }); if (!r) return;
        const conflit = r.statut === 409 && r.actuel !== undefined, tr = t.closest('tr'); t.setAttribute('aria-invalid', 'true'); t.setAttribute('aria-describedby', 'err-p');
        tr.insertAdjacentHTML('afterend', `<tr class="fo-err"><td colspan="${tr.cells.length}"><div class="en-detail"><span class="en-err" id="err-p" role="alert">⛔ ${nb(esc(`${r.erreur} ${conflit ? `Valeur enregistrée : « ${r.actuel || 'vide'} ».` : 'Pas enregistré ; Échap remet la valeur précédente.'}`))}</span>${conflit ? '<button type="button" class="pm-btn pm-petit" data-pa="mienne">Garder la mienne</button><button type="button" class="pm-btn pm-petit" data-pa="sienne">Prendre l\'autre</button>' : ''}</div></td></tr>`);
        tr.nextElementSibling.dataset.pour = t.dataset.p; tr.nextElementSibling.dataset.actuel = r.actuel ?? '';
    }
    async function enregistrer(t) {
        const [champ, id] = t.dataset.p.split('|'), v = t.value.trim(), avant = t.dataset.avant;
        if (v === avant) { t.value = avant; return t.hasAttribute('aria-invalid') && erreurCase(t); }
        if (t.dataset.envoi === v) return;
        t.dataset.envoi = v; const r = await demander('champ', {id, champ, avant, valeur: v}, true); await finClic(); delete t.dataset.envoi;
        const ici = t.isConnected ? t : caseDe(t.dataset.p);
        if (!r.ok) { if (ici) { ici.value = v; erreurCase(ici, r); } else { dire(r.erreur); dessiner(); } return; }
        const p = pro(id); if (!ici || !p) return;
        erreurCase(ici); if (document.activeElement !== ici || ici.value.trim() === v) ici.value = p[champ]; ici.dataset.avant = p[champ];
        ici.classList.toggle('en-manque', champ === 'codeHyperplanning' && !p[champ]);
        const m = racine.querySelector(`[data-manque="${id}"]`); m.innerHTML = texteManque(p); m.title = manques(p).join(', '); dessiner(null, true);
    }

    // ---------- événements ----------
    const ACTIONS = {
        depuis: () => ouvrir('depuis'), une: () => ouvrir('une'), lot: creerLot, fermer,
        'fermer-menu': () => { const m = menu; menu = null; dessiner(`[data-menu="${m}"]`); }, aucun: () => { choix.clear(); dessiner('[data-lot]'); },
        'chg-oui': () => choisir(chg.s, chg.m, true), 'chg-non': () => { const s = chg.s; chg = null; dessiner(`[data-sm="${s}"]`); },
        comme: async () => { brouillon = null; await agir('maquette', {reprendre: '1', formation: courant}, '[data-sm]'); },
        completer: async (b) => {
            const c = b.closest('tr').querySelector('[data-etape]'), id = Number(c.dataset.etape), [s, etape] = c.value.split('|');
            const redire = (t) => { menu = id; refus = t; dessiner(`[data-etape="${id}"]`); refus = null; };
            if (!etape) { redire('Choisissez une étape dans la liste.'); return; }
            menu = null; const r = await agir('completer', {id: String(id), s, etape}, general ? '#titre' : '#d-titre');
            if (!r.ok) redire(r.erreur);
        },
        mienne: (b) => { const l = b.closest('tr'), t = caseDe(l.dataset.pour); t.dataset.avant = l.dataset.actuel; t.focus(); enregistrer(t); },
        sienne: (b) => { const l = b.closest('tr'), t = caseDe(l.dataset.pour); t.value = t.dataset.avant = l.dataset.actuel; erreurCase(t); t.focus(); },
    };
    racine.addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-pa], [data-choix], [data-lot], [data-creer], [data-menu], [data-etat], [data-x]'); if (!b || b.disabled) return; const d = b.dataset;
        if (d.pa) ACTIONS[d.pa](b);
        else if (d.choix) { const id = Number(d.choix); if (!choix.delete(id)) choix.add(id); dessiner(`[data-choix="${id}"]`); }
        else if (d.lot !== undefined) { const l = d.lot.split(',').filter(Boolean).map(Number), n = l.every((i) => choix.has(i)); l.forEach((i) => n ? choix.delete(i) : choix.add(i)); dessiner(`[data-lot="${d.lot}"]`); }
        else if (d.menu) { const m = Number(d.menu); menu = menu === m ? null : m; dessiner(`[data-menu="${m}"]`); }
        else if (d.etat) { const ids = [...choix].join(','); choix.clear(); agir('etat', {ids, etat: d.etat}, '[data-lot]'); }
        else if (d.x) { menu = null; choix.delete(Number(d.x)); agir('supprimer', {id: d.x}, general ? '#titre' : '#d-titre'); }
    });
    racine.addEventListener('change', (ev) => {
        const t = ev.target, d = t.dataset;
        if (d.p) enregistrer(t);
        else if (d.sm) choisir(Number(d.sm), t.value);
        else if (d.exc) { const p = pro(d.exc); agir('maquette', {id: d.exc, avant: p.exception ? p.maquette : '', valeur: t.value}, `[data-menu="${d.exc}"]`); }
        else if (d.b) { const [k, i] = d.b.split('|'); brouillon[i][k] = k === 'pris' ? t.checked : t.value.trim(); if (t.hasAttribute('aria-invalid')) apres(() => { if (t.isConnected) erreurLigne(); }); resume(); }
        else if (t.form?.id === 'f-une' && t.name === 'k') { const o = t.form.elements, x = brouillon.find((y) => y.k === t.value); o.nom.value = x.nom; o.effectif.value = x.effectif; $('u-g').innerHTML = suiteUne(form(courant), x); erreurPan(); }
    });
    racine.addEventListener('submit', (ev) => { if (ev.target.id === 'f-une') { ev.preventDefault(); creerUne(ev.target); } });
    racine.addEventListener('keydown', (ev) => {
        const t = ev.target, a = t.dataset?.b ? 'b' : t.dataset?.p ? 'p' : '';
        if (ev.key === 'Escape') { if (a === 'p') { t.value = t.dataset.avant; erreurCase(t); t.select(); } else if (t.closest('#f-depuis, #f-une') && !salir()) fermer(); return; }
        // Entrée, flèches haut et bas : même colonne, ligne suivante ou précédente ; Entrée ne crée jamais le lot
        if (!a || !['Enter', 'ArrowDown', 'ArrowUp'].includes(ev.key)) return;
        ev.preventDefault(); const k = t.dataset[a].split('|')[0], l = [...racine.querySelectorAll(`[data-${a}^="${k}|"]:not(:disabled)`)], n = l[l.indexOf(t) + (ev.key === 'ArrowUp' ? -1 : 1)];
        if (n) { n.focus(); n.select?.(); } else { t.blur(); t.focus(); }
    });

    return {
        oublier, annuler, tableau, manques, aFaire, publicDe, decocher: () => choix.clear(),
        /** Après chaque dessin : cases à trois états, bouton du lot. */
        apres: () => {
            racine.querySelectorAll('[data-lot]').forEach((c) => { const l = c.dataset.lot.split(',').filter(Boolean).map(Number), n = l.filter((i) => choix.has(i)).length; c.checked = n > 0 && n === l.length; c.indeterminate = n > 0 && n < l.length; });
            if (panneau === 'depuis') resume();
        },
        /** Boutons, choix des maquettes et tableau, pour une formation ou un seul de ses semestres. */
        detail: (f, sm) => {
            courant = f.cle; const ps = f.promotions.filter((p) => !sm || p.s === sm).map((p) => ({...p, f: f.cle})), ms = f.maquettes.length, l = sm ? [sm] : f.semestres;
            const hors = ps.filter((p) => !p.s);
            return {
                boutons: f.modifPromos && ms && !panneau ? '<button type="button" class="pm-btn" data-pa="une">+ Une promotion</button><button type="button" class="pm-btn pm-principal" data-pa="depuis">Créer depuis la maquette…</button>' : '',
                choix: ms ? choixMaq(f, l) : '',
                corps: panneau === 'depuis' ? panDepuis(f, sm) : panneau === 'une' ? panUne(f, sm) : !ms && !ps.length ? `<p class="pm-discret">Aucune promotion en ${esc(etat().annee)}. Il faut une maquette pour créer des promotions.</p>`
                    : tableau(ps, [...l.map((x) => ({nom: `Semestre ${x}`, l: ps.filter((p) => p.s === x), maq: ms ? (f.choix[x] ? an(f, f.choix[x]) : null) : undefined, creer: f.modifPromos && f.choix[x] ? x : null})), ...(hors.length ? [{nom: 'Sans semestre', l: hors}] : [])]),
            };
        },
        ouvrirDepuis: () => ouvrir('depuis'), ouvert: () => !!panneau,
    };
};

/* ---------- « Promotions » : toutes celles de l'année ---------- */
(() => {
    const {$, N, esc, nb, plat, donnees} = window.PL, z = $('g-liste'); if (!z) return;
    const racine = $('fo'), D = donnees(); let S = D.etat, msg = '', jeton = null, filtre = {texte: '', form: '', sem: '', inc: false};
    const mots = (q, ...t) => { const x = plat(t.join(' ')); return plat(q).split(/\s+/).every((m) => x.includes(m)); };
    const P = window.PromosListe({racine, general: true, etat: () => S, poser: (e) => { S = e; }, dire: (t, j) => { msg = t || ''; jeton = j || null; }, dessiner, salir: () => false});
    function dessiner(focus, leger) {
        if (!leger) {
            const boite = z.querySelector('.lm-boite'), haut = boite?.scrollTop, y = scrollY;
            const tot = S.formations.flatMap((f) => f.promotions.map((p) => ({...p, f: f.cle}))), l = tot.filter((p) => (!filtre.form || p.f === filtre.form) && (!filtre.sem || p.s === Number(filtre.sem)) && (!filtre.inc || P.manques(p).length) && mots(filtre.texte, p.nom, p.court, p.codeHyperplanning, `semestre ${p.s}`, P.publicDe(p)));
            const g = S.formations.map((f) => ({nom: f.nom, l: l.filter((p) => p.f === f.cle)})).filter((x) => x.l.length), cr = S.formations.filter((f) => f.modifPromos && f.maquettes.length);
            z.innerHTML = l.length ? P.tableau(l, g) : `<div class="lm-boite lm-vide"><p><strong>${tot.length ? 'Aucune promotion ne correspond aux filtres.' : `Aucune promotion en ${esc(S.annee)}.`}</strong></p>${tot.length ? '<button type="button" class="pm-btn" id="effacer">Effacer les filtres</button>' : ''}</div>`;
            $('g-creer').innerHTML = cr.length ? `Créer des promotions${N}: ${cr.map((f) => `<a href="${esc(D.promos.liens.formations)}?sel=${f.cle}">${esc(f.nom)}</a>`).join(', ')}` : '';
            P.apres(); const b = z.querySelector('.lm-boite'); if (haut) b.scrollTop = haut; scrollTo(0, y);
        }
        const ro = !S.formations.some((f) => f.modifPromos); $('b-ro').hidden = !ro; $('b-ro').textContent = `ⓘ Lecture seule${N}: vous n'avez la modification sur aucune formation, ou l'année est close.`;
        $('message').hidden = !msg; $('message').innerHTML = msg ? `${nb(esc(msg))}${jeton ? ' <button type="button" class="pm-btn pm-petit" id="defaire">Annuler</button>' : ''}` : '';
        if (focus) document.querySelector(focus)?.focus({preventScroll: true});
    }
    const filtrer = () => { P.decocher(); dessiner(); };
    const champ = (t) => { filtre[t.dataset.f] = t.type === 'checkbox' ? t.checked : t.value; filtrer(); };
    racine.addEventListener('input', (ev) => { if (ev.target.dataset.f && ev.target.type === 'search') champ(ev.target); });
    racine.addEventListener('change', (ev) => { if (ev.target.dataset.f && ev.target.type !== 'search') champ(ev.target); });
    racine.addEventListener('click', (ev) => {
        if (ev.target.id === 'defaire') P.annuler(jeton);
        if (ev.target.id === 'effacer') { filtre = {texte: '', form: '', sem: '', inc: false}; racine.querySelectorAll('[data-f]').forEach((c) => { if (c.type === 'checkbox') c.checked = false; else c.value = ''; }); filtrer(); racine.querySelector('[data-f]').focus(); }
    });
    racine.querySelector('.lm-filtres').addEventListener('submit', (ev) => ev.preventDefault());
    dessiner();
})();
