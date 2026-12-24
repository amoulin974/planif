/* Créer les modules d'un semestre depuis la maquette (UC-21 ; 3.2.1, 3.2.2, 3.2.3), repris du wireframe /wireframes/creer-modules de l'analyse.
   Les cases cochées, les pôles et « modules jumeaux » restent dans la page jusqu'à « Créer » ; le serveur recalcule et vérifie tout, puis renvoie l'état. */
(() => {
    const {$, N, esc, nb, pl, nbr, plat, opt} = PL, racine = $('ecran'), TYPES = ['CM', 'TD', 'TP'], {urls, jeton, etat} = PL.donnees();
    let S = etat, hors = null, jumeau = null, erreur = '', occupe = false, dernier = []; // dernier : modules que « Annuler » peut retirer
    const prep = {}; // préparation de chaque semestre, gardée quand on en change : id de l'élément -> {pris, sep, pole}
    const cle = () => `${S.formation}|${S.semestre}`, promo = (id) => S.promotions.find((p) => p.id === id), formation = () => S.formations.find((f) => f.id === S.formation).nom;
    const nomEl = (e) => [e.code, e.nom].filter(Boolean).join(' '), seul = () => S.poles.length === 1 ? S.poles[0].id : null;
    // tout est coché la première fois ; ensuite les choix restent, et un élément écarté n'est pas recoché
    function lignes() {
        const p = prep[cle()] ??= {};
        return S.elements.map((e) => ({e, v: p[e.id] ??= {pris: S.tout && S.peut, sep: false, pole: S.tout ? '' : seul() ?? ''}}));
    }
    const nbM = ({e, v}) => e.horsUe ? e.lots : v.sep ? e.promotions.length : 1;
    const court = (ids) => { const c = ids.map((p) => promo(p).nom.replace(/^S\d /, '')); return c.length > 1 ? `${c.slice(0, -1).join(', ')} et ${c.at(-1)}` : c[0]; };
    // séances d'un module commun : on n'écrit que ce qui s'écarte de la règle « CM ensemble, TD et TP séparés »
    function seances({e, v}) {
        if (e.horsUe) return 'un par étape'; if (v.sep) return 'une grille par promotion';
        const c = e.types.filter((t) => t.ensemble).map((t) => t.nature), n = e.types.filter((t) => !t.ensemble).length;
        return !e.types.length ? '' : !c.length ? 'aucune séance ensemble' : !n ? 'toutes les séances ensemble' : c.length > 1 || c[0] !== 'CM' ? `${c.join(' et ')} ensemble` : '';
    }
    const poles = () => S.poles.map((p) => [p.id, p.nom]);

    function dessin() {
        PL.lecture(!S.peut, S.raison);
        const ouvert = $('d-ex')?.open || jumeau, l = lignes(), n = l.filter((x) => x.v.pris), tot = n.reduce((t, x) => t + nbM(x), 0), manque = n.filter((x) => !S.tout && !x.v.pole).length;
        const lien = `<a href="${esc(urls.formations)}?sel=for-${S.formation}">Ouvrir la formation</a>`, noms = (f) => S.promotions.filter(f).map((p) => esc(p.nom)).join(', ');
        const suivies = S.promotions.filter((p) => p.maquette), ferm = noms((p) => p.verrouillee), sansMaq = noms((p) => !p.maquette), sansGr = noms((p) => !p.groupes && !p.verrouillee);
        const vide = !S.promotions.length
            ? (S.maquettes.length ? `<p><strong>Ce semestre n'a pas encore de promotion en ${esc(S.annee)}.</strong></p><p>${lien} pour les créer depuis la maquette ${esc(S.maquettes.join(', '))}, puis revenez ici.</p>` : `<p><strong>Aucune maquette n'est choisie pour ce semestre.</strong></p><p>${lien} pour la choisir, puis revenez ici.</p>`)
            : !suivies.length ? `<p><strong>Les promotions de ce semestre ne suivent aucune maquette.</strong></p><p>${lien} pour la choisir, puis revenez ici.</p>` : '';
        $('contenu').innerHTML = `<div class="i3-barre"><label>Formation <select id="f-form" data-k="f-form">${opt(S.formations.map((f) => [f.id, f.nom]), S.formation)}</select></label><label>Semestre <select id="f-sem" data-k="f-sem">${opt(S.semestres.map((x) => [x, `Semestre ${x}`]), S.semestre)}</select></label>
            ${S.maquettes.length ? `<span>Maquette ${esc(S.maquettes.join(', '))}</span>` : ''}${S.promotions.length ? `<span class="pm-discret">${noms(() => true)}</span>` : ''}</div>
            ${vide ? `<div class="lm-boite lm-vide">${vide}</div>` : `
            ${S.peut && !S.tout ? `<p class="pm-bandeau info">ⓘ Vous créez des modules dans ${S.poles.length > 1 ? 'vos pôles' : 'votre pôle'}, ${S.poles.map((p) => `«${N}${esc(p.nom)}${N}»`).join(', ')}, et seulement là. Cochez les éléments qui en relèvent.</p>` : ''}
            ${sansMaq ? `<p class="i3-alerte">⚠ ${sansMaq}${N}: aucune maquette suivie, ses éléments ne sont pas dans la liste. ${lien}</p>` : ''}
            ${ferm ? `<p class="i3-info">ⓘ ${ferm}${N}: planification verrouillée, aucun module ne s'y ajoute.</p>` : ''}
            ${sansGr && l.length ? `<p class="i3-alerte">⚠ ${sansGr}${N}: aucun groupe défini. Les modules seront créés, mais leurs TD et TP resteront bloqués tant que les groupes manquent. ${lien}</p>` : ''}
            ${l.length ? `<h2>Éléments de la maquette sans module (${l.length})</h2>${S.promotions.length > 1 ? '<p class="pm-discret">Quand un module réunit des promotions, les CM se font ensemble, les TD et les TP séparément, sauf indication.</p>' : ''}${tableau(l)}
            <div class="i3-bas i3-colle"><button type="button" class="pm-btn pm-principal" data-a="creer" data-k="creer"${tot && S.peut && !manque && !occupe ? '' : ' disabled'}>${tot ? `Créer ${pl(tot, 'module', 'modules')}` : 'Aucun élément coché'}</button><span>${n.length} sur ${pl(l.length, 'élément coché', 'éléments cochés')}${manque ? ` <span class="i3-alerte">⚠ ${pl(manque, 'pôle à choisir', 'pôles à choisir')}</span>` : ''}</span>${n.length && S.peut && S.poles.length && seul() === null ? `<label>Pôle des éléments cochés <select id="f-pole" data-k="f-pole">${opt(poles(), '', 'choisir…')}</select></label>` : ''}</div><p class="pm-discret">Les modules sont créés sans enseignant, avec une grille vide. Vous pouvez relancer plus tard${N}: un élément qui a déjà son module n'est pas repris.</p>` : '<p>✓ Tous les éléments de la maquette ont leur module.</p>'}`}
            ${S.modules.length ? `<details id="d-ex"${!l.length || ouvert ? ' open' : ''}><summary>${pl(S.modules.length, 'module existe déjà', 'modules existent déjà')} pour ce semestre</summary>${existants()}</details>` : ''}
            ${S.promotions.length ? `<h2>Hors maquette</h2>${hors ? formHors() : `<p class="pm-discret">Par exemple «${N}Événements divers${N}». Il sera signalé dans la comparaison avec la maquette. ${S.peut ? '<button type="button" class="pm-btn pm-petit" data-a="hors" data-k="hors">+ Module hors maquette</button>' : ''}</p>`}` : ''}`;
        const t = document.querySelector('[data-a="tous"]'); if (t) { t.checked = n.length === l.length; t.indeterminate = n.length > 0 && n.length < l.length; }
    }
    function tableau(l) {
        const dis = S.peut ? '' : ' disabled', plus = S.promotions.length > 1; let g = '';
        return `<div class="lm-boite i3-lot"><table class="lm-table en-lecture"><thead><tr><th scope="col"><input type="checkbox" data-a="tous" data-k="tous" aria-label="Tout cocher"${dis}></th><th scope="col">Élément</th>${TYPES.map((t) => `<th scope="col" class="en-d">${t} (h)</th>`).join('')}<th scope="col">Types de séance</th>${plus ? '<th scope="col">Modules à créer</th>' : ''}<th scope="col">Pôle${S.tout ? ' (facultatif)' : ''}</th></tr></thead><tbody>
            ${l.map((x) => { const {e, v} = x, tete = e.groupe !== g ? `<tr class="i3-g"><td></td><th scope="rowgroup" colspan="${plus ? 7 : 6}">${g = e.groupe}</th></tr>` : '', r = e.promotions.length > 1 ? seances(x) : '';
                return `${tete}<tr><td><input type="checkbox" data-a="pris|${e.id}" data-k="pris|${e.id}"${v.pris ? ' checked' : ''}${dis} aria-label="Créer ${esc(nomEl(e))}${plus ? `, ${esc(court(e.promotions))}` : ''}"></td><th scope="row" class="cm-nom">${e.code ? `<strong>${esc(e.code)}</strong> ` : ''}${esc(e.nom)}${e.horsUe ? `<span class="i3-petit">créé «${N}hors présence des élèves${N}»</span>` : ''}</th>${TYPES.map((k) => `<td class="en-d">${nbr(e.heures[k])}</td>`).join('')}<td class="pm-discret i3-serre">${e.types.map((t) => `${t.nature} ${nbr(t.duree)} h`).join(' · ') || 'aucun'}</td>
                ${plus ? `<td class="cm-choix">${e.promotions.length > 1 && !e.horsUe ? `<select data-c="sep" data-k="sep|${e.id}"${dis} aria-label="Modules à créer, ${esc(nomEl(e))}">${opt([['0', `1 module pour ${court(e.promotions)}`], ['1', `${e.promotions.length} modules jumeaux`]], v.sep ? '1' : '0')}</select>` : `<span class="pm-discret">${e.lots > 1 ? `${e.lots} modules` : `1 module pour ${esc(court(e.promotions))}`}</span>`}${r ? ` <span class="pm-discret i3-serre">${esc(r)}</span>` : ''}</td>` : ''}
                <td><select data-c="pole" data-k="pole|${e.id}"${dis} aria-label="Pôle, ${esc(nomEl(e))}">${seul() !== null && !S.tout ? opt(poles(), v.pole) : opt(poles(), v.pole, S.tout ? 'plus tard' : 'choisir…')}</select></td></tr>`; }).join('')}</tbody></table></div>`;
    }
    const existants = () => `<div class="lm-boite"><table class="lm-table en-lecture"><thead><tr><th scope="col">Module</th><th scope="col">Promotions</th><th scope="col">Pôle</th><th scope="col"><span class="pm-sr">Actions</span></th></tr></thead><tbody>${S.modules.map((m) => `<tr><th scope="row"><a href="${esc(m.url)}">${esc(nomEl(m))}</a>${m.horsMaquette ? ' <span class="pm-badge">hors maquette</span>' : ''}${m.jumeau ? ` <span class="pm-badge" title="Jumeau de ${esc(m.jumeau)}">jumeau</span>` : ''}</th><td>${m.promotions.map(esc).join(', ')}</td><td>${esc(m.pole) || '<span class="pm-discret">à choisir</span>'}</td><td class="en-d">${m.jumeler ? `<button type="button" class="pm-btn pm-petit" data-a="jumeau|${m.id}" data-k="jumeau|${m.id}" aria-expanded="${jumeau === m.id}" aria-label="Créer un jumeau de ${esc(nomEl(m))}">Jumeau…</button>` : ''}</td></tr>${jumeau === m.id ? formJumeau(m) : ''}`).join('')}</tbody></table></div>`;
    const formJumeau = (m) => `<tr class="en-sous"><td colspan="4"><div class="en-detail">${m.jumeauPour.length ? `<label>Jumeau pour <select id="j-promo" data-k="j-promo">${opt(m.jumeauPour.map((p) => [p.id, p.nom]))}</select></label><span class="pm-discret">Même élément, mêmes types et mêmes enseignants, grille vide.</span><button type="button" class="pm-btn pm-petit pm-principal" data-a="jumeau-ok|${m.id}"${occupe ? ' disabled' : ''}>Créer le jumeau</button>` : '<span>Toutes les promotions ouvertes que cet élément concerne ont déjà ce module. Pour le séparer, retirez d\'abord une promotion dans l\'entête du module.</span>'}<button type="button" class="pm-btn pm-petit" data-a="jumeau|${m.id}">Fermer</button></div></td></tr>`;
    const formHors = () => `<form class="en-panneau" id="f-hors" autocomplete="off"><div class="en-ligne"><label>Libellé <input name="nom" maxlength="60" style="width: 280px" value="${esc(hors.nom)}"></label>${S.promotions.filter((p) => !p.verrouillee).map((p) => `<label class="en-coche"><input type="checkbox" name="p" value="${p.id}"${hors.p.includes(p.id) ? ' checked' : ''}> ${esc(p.nom)}</label>`).join('')}${!S.tout && seul() === null ? `<label>Pôle <select name="pole">${opt(poles(), hors.pole, 'choisir…')}</select></label>` : ''}<button type="submit" class="pm-btn pm-principal"${occupe ? ' disabled' : ''}>Créer le module</button><button type="button" class="pm-btn" data-a="hors">Annuler</button></div>${erreur ? `<p class="en-err" role="alert">⛔ ${esc(nb(erreur))}</p>` : ''}</form>`;

    const lieu = () => ({formation: S.formation, semestre: S.semestre});
    /** Une demande à la fois ; rend la réponse, l'état à jour étant déjà pris. */
    async function demander(url, corps) {
        if (occupe) return null; occupe = true; X.dessiner();
        const r = await PL.envoyer(url, {annee: S.annee, ...lieu(), ...corps}, jeton); occupe = false;
        if (r.ok) { S = r.etat; $('etat').innerHTML = ''; }
        return r;
    }
    const refuser = (r) => { dernier = []; X.noter(`⛔ ${esc(r.erreur || 'Le serveur a refusé : rechargez la page.')}`); $('etat').innerHTML = '<span class="pm-point ko"></span>Pas enregistré'; X.dessiner('#titre'); };
    // « Annuler » retire les modules qui viennent d'être créés ; la préparation du semestre est encore là
    function reussi(r, texte) { dernier = r.crees; X.noter(`${texte} <button type="button" class="pm-btn pm-petit" data-a="annuler">Annuler</button>`); $('etat').innerHTML = '<span class="pm-point ok"></span>Enregistré'; X.dessiner('#titre'); }
    const X = PL.ecran({racine, lire: () => null, remettre: () => {}, dessin, actions: {
        tous: () => { const l = lignes(), v = !l.every((x) => x.v.pris); l.forEach((x) => { x.v.pris = v; }); X.dessiner(); },
        pris: (id) => { const v = prep[cle()][id]; v.pris = !v.pris; X.dessiner(); },
        creer: async () => {
            const n = lignes().filter((x) => x.v.pris), f = formation(), sem = S.semestre;
            const r = await demander(urls.creer, {elements: n.map(({e, v}) => ({id: e.id, separer: v.sep, pole: Number(v.pole) || null, promotions: e.promotions}))}); if (!r) return; if (!r.ok) return refuser(r);
            const t = r.crees.length, deja = r.ignores ? ` ${pl(r.ignores, 'élément avait déjà son module', 'éléments avaient déjà leur module')} : rien n'est repris.` : '';
            if (!t) { X.noter(`ⓘ Aucun module créé.${deja}`); X.dessiner('#titre'); return; }
            const pole = !r.sansPole ? '' : ` et le pôle de ${r.sansPole > 1 ? `${r.sansPole} modules` : t > 1 ? 'l\'un d\'eux' : 'ce module'}`;
            reussi(r, `✓ ${pl(t, 'module créé', 'modules créés')} pour ${esc(f)}, semestre ${sem}. Il reste à choisir ${t > 1 ? 'leurs' : 'ses'} enseignants${pole}.${deja} <a href="${esc(urls.liste)}">Voir la liste des modules</a>`);
        },
        annuler: async () => { const r = await demander(urls.annuler, {modules: dernier}); if (!r) return; if (!r.ok) return refuser(r); dernier = []; X.noter(`ⓘ Annulé : ${pl(r.retires, 'module retiré', 'modules retirés')}.`); X.dessiner('#titre'); },
        hors: () => { hors = hors ? null : {nom: '', p: S.promotions.length === 1 ? [S.promotions[0].id] : [], pole: ''}; erreur = ''; X.dessiner(hors ? '#f-hors input' : '[data-a="hors"]'); },
        jumeau: (id) => { jumeau = jumeau === Number(id) ? null : Number(id); X.dessiner(jumeau ? '#j-promo, .en-detail button' : `[data-k="jumeau|${id}"]`); },
        'jumeau-ok': async (id) => {
            const m = S.modules.find((x) => x.id === Number(id)), p = Number($('j-promo').value), nom = promo(p).nom;
            const r = await demander(urls.jumeau, {module: m.id, promotion: p}); if (!r) return; if (!r.ok) return refuser(r);
            jumeau = null; reussi(r, `✓ Jumeau de ${esc(nomEl(m))} créé pour ${esc(nom)}.`);
        },
    }});
    async function aller(f, s) {
        let e = null;
        try { const r = await fetch(`${urls.etat}?formation=${f}${s ? `&semestre=${s}` : ''}`); e = await r.json(); if (!r.ok) throw new Error(e.erreur); } catch (x) { X.noter(`⛔ ${esc(e?.erreur || 'Le serveur ne répond pas : vérifiez votre connexion.')}`); X.dessiner(); return; }
        S = e; hors = null; jumeau = null; dernier = []; X.taire(); $('etat').innerHTML = '';
        history.replaceState(null, '', `${urls.page}?formation=${S.formation}&semestre=${S.semestre}`); X.dessiner();
    }
    racine.addEventListener('change', (ev) => {
        const t = ev.target;
        if (t.id === 'f-form') aller(t.value, null); if (t.id === 'f-sem') aller(S.formation, t.value);
        if (t.id === 'f-pole' && t.value) { const l = lignes().filter((x) => x.v.pris), nom = S.poles.find((p) => p.id === Number(t.value)).nom; l.forEach((x) => { x.v.pole = t.value; }); dernier = []; X.noter(`Pôle « ${esc(nom)} » pour ${pl(l.length, 'élément coché', 'éléments cochés')}.`); $('etat').innerHTML = ''; X.apres(X.dessiner); }
        if (t.dataset.c) { const v = prep[cle()][t.dataset.k.split('|')[1]]; if (t.dataset.c === 'sep') v.sep = t.value === '1'; else v.pole = t.value; X.apres(X.dessiner); }
    });
    const lireHors = (o) => { const d = new FormData(o); hors = {nom: d.get('nom'), p: d.getAll('p').map(Number), pole: d.get('pole') ?? ''}; };
    ['input', 'change'].forEach((x) => racine.addEventListener(x, (ev) => { const o = ev.target.closest('#f-hors'); if (o) lireHors(o); }));
    racine.addEventListener('submit', async (ev) => {
        ev.preventDefault(); lireHors(ev.target); const nom = hors.nom.trim(), pole = hors.pole || (S.tout ? null : seul());
        erreur = !nom ? 'Il faut un libellé.' : !hors.p.length ? 'Cochez au moins une promotion.' : !S.tout && !pole ? 'Choisissez un pôle.' : S.modules.some((m) => plat(m.nom) === plat(nom)) ? 'Un module de ce semestre porte déjà ce nom.' : '';
        if (erreur) { X.dessiner('#f-hors [name=nom]'); return; }
        const r = await demander(urls.hors, {nom, promotions: hors.p, pole: Number(pole) || null}); if (!r) return;
        if (!r.ok) { erreur = r.erreur || 'Le serveur a refusé : rechargez la page.'; X.dessiner('#f-hors [name=nom]'); return; }
        hors = null; reussi(r, `✓ ${esc(nom)} : module créé, hors maquette.`);
    });
    X.dessiner();
})();
