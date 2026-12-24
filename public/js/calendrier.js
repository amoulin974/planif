/* Administration › Calendrier (UC-16), repris du wireframe /wireframes/calendrier de l'analyse : jours fériés calculés et corrigeables,
   commentaires de semaine, volume maximal en cascade. L'état vient du serveur, qui le renvoie après chaque enregistrement (T1). */
(() => {
    const {$, N, esc, nb, pl, nbr, opt, envoyer} = PL, {plus, jour, fr, long, numSem, fin, sems} = DATES, racine = $('ecran'), D = PL.donnees();
    let S = D.etat, lieu = null, aj = null, erreur = '', seulement = false, conflit = null;
    const L = (id) => S.lieux.find((x) => x.cle === id), depart = () => (S.lieux.find((x) => x.t === 'composante') || S.lieux[0])?.cle;
    const chaine = (id) => { const l = []; for (let x = L(id); x; x = L(x.p)) l.push(x); return l; };
    const comS = (id, s) => S.com[id]?.[s] || '', vol = (id) => S.vol[id];
    const voisines = (s) => S.autres.filter((b) => s >= b.lundi && s <= fin(b)).map((b) => b.lib);
    // jours fériés du lundi au vendredi de la semaine
    const feriesDe = (feri, s) => feri.filter((f) => f.d >= s && f.d <= plus(s, 4));

    function vue() {
        const a = S.annee, x = L(lieu); if (!x) return '<p>Aucune composante.</p>';
        const d = x.modif, ch = chaine(lieu), h = ch.find((y) => vol(y.cle) !== undefined), propre = vol(lieu) !== undefined, dis = d ? '' : ' disabled', feri = S.feries.filter((f) => f.oui), comp = x.t === 'composante', ici = comp && S.comp, parSem = comp || x.t === 'promotion', racineL = ch.at(-1);
        const dessous = S.lieux.filter((y) => y.cle !== lieu && vol(y.cle) !== undefined && chaine(y.cle).some((z) => z.cle === lieu)), parent = ch.filter((y) => y.cle !== lieu && y.t === 'composante');
        let mois = ''; const l = sems(a).filter((s) => !seulement || feriesDe(feri, s).length || ch.some((y) => comS(y.cle, s)));
        const heritage = propre ? comp ? 'valeur de départ de toutes les formations' : `propre ${x.t === 'département' ? 'au' : 'à la'} ${x.t}` : h ? `hérité${N}: ${esc(h.nom)}` : 'valeur par défaut de l\'outil';
        return `<div class="i3-barre"><label>Pour <select id="f-lieu" data-k="f-lieu">${opt(S.lieux.map((y) => [y.cle, `${N.repeat(2 * (chaine(y.cle).length - 1))}${y.t === 'composante' ? `Toute la composante (${y.nom})` : y.nom}`]), lieu)}</select></label>
            <label>Volume maximal par semaine <input data-c="vol" data-k="vol" class="${propre ? 'i3-propre' : ''}" inputmode="decimal" style="width: 60px" value="${propre ? nbr(vol(lieu)) : ''}" placeholder="${nbr(h ? vol(h.cle) : S.volDefaut)}"${dis}> h</label><span class="pm-discret">${heritage}</span>${dessous.length ? `<span class="pm-discret">Valeur propre${N}: ${dessous.map((y) => `${esc(y.nom)}, ${nbr(vol(y.cle))} h`).join(`${N}; `)}</span>` : ''}${propre && !comp && d ? '<button type="button" class="pm-btn pm-petit" data-a="heriter" data-k="heriter">Reprendre la valeur héritée</button>' : ''}
            ${x.t === 'promotion' && D.promotion ? `<a class="i3-fin" href="${esc(D.promotion.replace(/0$/, lieu.slice(4)))}">Semaines et plafonds de cette promotion</a>` : ''}</div>
            <div class="i3-cal"><section class="i3-bloc" aria-labelledby="t-fer"><h2 id="t-fer">Jours fériés</h2><p class="pm-discret">Calculés pour ${a.lib}. ${ici ? 'Décochez un jour travaillé. ' : comp ? '' : `Les mêmes pour toute la composante. ${S.comp ? '<button type="button" class="lm-lien" data-a="pour-comp">Les modifier pour la composante</button> ' : ''}`}Ils ne changent pas le volume maximal.</p>
            <ul class="i3-fer">${S.feries.map((f) => `<li><label><input type="checkbox" data-a="ferie|${f.d}" data-k="ferie|${f.d}"${f.oui ? ' checked' : ''}${ici && f.calc ? '' : ' disabled'}> <time datetime="${f.d}">${fr(f.d, {weekday: 'short', day: 'numeric', month: 'short'})}</time> <span class="${f.oui ? '' : 'non'}">${esc(f.nom)}</span></label>${f.calc ? jour(f.d) > 4 ? '<span class="pm-discret">week-end</span>' : '' : ici ? `<button type="button" class="pm-btn pm-petit pm-leger" data-a="oter|${f.d}" aria-label="Retirer ${esc(f.nom)}">×</button>` : '<span class="pm-discret">ajouté</span>'}</li>`).join('')}</ul>
            ${ici ? aj ? `<form class="en-panneau" id="f-ferie" novalidate><div class="en-champs"><label>Date<input type="date" name="d" min="${a.lundi}" max="${fin(a)}" value="${aj.d}"></label><label>Libellé<input name="nom" maxlength="60" value="${esc(aj.nom)}"></label></div>${erreur ? `<p class="en-err" role="alert">⛔ ${nb(esc(erreur))}</p>` : ''}<div class="en-ligne"><button type="submit" class="pm-btn pm-principal">Ajouter</button><button type="button" class="pm-btn" data-a="ajout">Annuler</button></div></form>` : '<div class="i3-bas" style="margin-bottom: 0"><button type="button" class="pm-btn pm-petit" data-a="ajout" data-k="ajout">+ Ajouter un jour férié</button><span class="pm-discret">Un pont est une fermeture, pas un férié.</span></div>' : ''}</section>
            <section aria-labelledby="t-sem"><div class="i3-bas" style="margin-top: 0"><h2 id="t-sem" style="margin: 0">Semaines</h2><span class="pm-discret">${pl(a.nbS, 'semaine', 'semaines')}, dont ${sems(a).filter((s) => feriesDe(feri, s).length).length} avec un férié</span><label class="en-coche i3-fin"><input type="checkbox" data-a="seul" data-k="seul"${seulement ? ' checked' : ''}> Seulement avec un férié ou un commentaire</label></div>
            <div class="lm-boite">${parSem ? '' : '<p class="pm-discret" style="padding: 0 var(--pl-espace-3)">Les commentaires se saisissent pour toute la composante ou pour une promotion.</p>'}<table class="lm-table en-lecture i3-serie"><thead><tr><th scope="col">Semaine</th><th scope="col">Du lundi au vendredi</th><th scope="col">Jours</th>${parent.length ? '<th scope="col">Commentaire de la composante</th>' : ''}${parSem ? `<th scope="col">${comp ? 'Commentaire pour toute la composante' : 'Commentaire de la promotion'}</th>` : ''}</tr></thead><tbody>
            ${l.map((s) => { const m = fr(plus(s, 3), {month: 'long', year: 'numeric'}), t = m !== mois ? `<tr class="i3-g"><th scope="rowgroup" colspan="5">${mois = m}</th></tr>` : '', f = feriesDe(feri, s);
                return `${t}<tr><th scope="row">S${numSem(s)}${voisines(s).map((y) => `<span class="i3-petit">aussi dans ${y}</span>`).join('')}</th><td>${fr(s)} au ${fr(plus(s, 4))}</td><td><span class="i3-jours" aria-hidden="true">${['L', 'M', 'M', 'J', 'V'].map((j, i) => { const o = f.some((y) => y.d === plus(s, i)); return `<span class="${o ? 'ferie' : ''}">${o ? 'F' : j}</span>`; }).join('')}</span>${f.length ? ` <span class="i3-info">ⓘ ${f.map((y) => esc(y.nom)).join(', ')}</span>` : ''}</td>${parent.length ? `<td>${esc(comS(racineL.cle, s))}</td>` : ''}${parSem ? `<td><input class="i3-l" data-c="com" data-k="com|${s}" value="${esc(comS(lieu, s))}" maxlength="255" aria-label="Commentaire, semaine ${numSem(s)}, ${fr(s)}"${dis}></td>` : ''}</tr>`; }).join('') || '<tr><td colspan="5">Aucune semaine à afficher.</td></tr>'}</tbody></table></div></section></div>`;
    }
    function dessin() {
        if (!L(lieu)) lieu = depart(); const x = L(lieu);
        $('actions').innerHTML = `<a class="pm-btn" href="${esc(D.urls.annee)}">Années…</a>`;
        PL.lecture(!!x && !x.modif, S.annee.close ? `l'année ${S.annee.lib} est close.` : x?.t === 'composante' ? 'le calendrier de la composante se gère avec la modification sur la composante.' : 'vous n\'avez pas la modification sur ce calendrier.');
        $('contenu').innerHTML = vue();
    }

    // chaque demande porte l'année affichée : si l'année de travail a changé dans un autre onglet, le serveur refuse
    async function demander(quoi, corps) { const r = await envoyer(D.urls[`calendrier_${quoi}`], {annee: S.annee.lib, ...corps}, D.jeton); if (r.etat) S = r.etat; return r; }
    // demande sans champ de saisie : le message en haut, avec « Annuler »
    async function agir(quoi, corps, dire, inverse, focus) {
        const r = await demander(quoi, corps), e = $('etat').innerHTML; X.noter(r.ok ? dire : `⛔ ${esc(r.erreur)}`, r.ok ? inverse : null); if (!r.ok) $('etat').innerHTML = e; X.dessiner(focus); return r;
    }
    const X = PL.ecran({racine, lire: () => null, remettre: ({quoi, corps}) => { agir(quoi, corps, 'Annulé.', null, '#titre'); }, dessin, actions: {
        'pour-comp': () => { aller(chaine(lieu).at(-1).cle); X.dessiner('#f-lieu'); },
        ferie: (d, c) => { const f = S.feries.find((x) => x.d === d), oui = c.checked; agir('ferie', {date: d, avant: oui ? '0' : '1', valeur: oui ? '1' : '0'}, oui ? '' : `${esc(f.nom)} : compté comme un jour travaillé en ${S.annee.lib}, pour toute la composante.`, null, `[data-k="ferie|${d}"]`); },
        oter: (d) => { const f = S.feries.find((x) => x.d === d); agir('ferie_retirer', {date: d}, `✓ ${esc(f.nom)} : retiré.`, {quoi: 'ferie_ajouter', corps: {date: d, nom: f.nom}}, '#titre'); },
        ajout: () => { aj = aj ? null : {d: '', nom: ''}; erreur = ''; X.dessiner(aj ? '#f-ferie input' : '[data-a="ajout"]'); }, seul: () => { seulement = !seulement; X.dessiner(); },
        heriter: () => volume(racine.querySelector('[data-c="vol"]'), ''),
        mienne: () => { const c = conflit; conflit = null; c.garder(); }, sienne: () => { conflit = null; X.taire(); X.dessiner(); },
    }});
    // conflit (T1) : la valeur tapée reste visible, on choisit
    function refuse(t, r, garder) {
        if (r.statut === 409 && r.actuel !== undefined) { conflit = {garder}; PL.erreur(t, `${esc(r.erreur)} Valeur enregistrée : ${r.actuel === '' ? 'vide' : `« ${esc(nbr(r.actuel))} »`}. <button type="button" class="pm-btn pm-petit" data-a="mienne">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-a="sienne">Prendre l'autre</button>`); } else PL.erreur(t, esc(r.erreur));
    }
    async function volume(t, saisi, actuel = t.defaultValue.replace(',', '.')) {
        const v = PL.nombre(saisi), ici = lieu, x = L(ici);
        if (v === undefined || v === 0) return PL.erreur(t, `« ${esc(saisi)} » n'est pas un nombre d'heures.`);
        if (v === '' && x.t === 'composante') return PL.erreur(t, 'La composante a besoin d\'une valeur : tout le reste en hérite.');
        if (String(v) === actuel) { t.value = nbr(actuel); return PL.erreur(); }
        const r = await demander('volume', {lieu: ici, avant: actuel, valeur: String(v)});
        if (!r.ok) { if (lieu === ici && t.isConnected) refuse(t, r, () => volume(t, saisi, r.actuel)); return; }
        X.noter(v === '' ? `${esc(x.nom)} : volume maximal hérité.` : 'Les plafonds déjà réglés à la main sur une semaine ne changent pas.', actuel === '' && x.t === 'composante' ? null : {quoi: 'volume', corps: {lieu: ici, avant: String(v), valeur: actuel}});
        X.apres(() => X.dessiner(document.activeElement === document.body ? '[data-k="vol"]' : undefined));
    }
    // l'écran n'est pas redessiné : on continue à taper dans la semaine suivante ; « avant » est la valeur affichée, pas la dernière reçue
    async function commenter(t, avant = t.defaultValue) {
        const s = t.dataset.k.split('|')[1], ici = lieu, v = t.value.trim();
        if (v === avant) { t.value = avant; t.removeAttribute('aria-invalid'); return PL.erreur(); }
        const r = await demander('commentaire', {lieu: ici, lundi: s, avant, valeur: v});
        if (r.ok) { t.value = t.defaultValue = v; if (t.hasAttribute('aria-invalid')) PL.erreur(); $('message').hidden = true; X.taire(); return; }
        if (t.isConnected && lieu === ici) return refuse(t, r, () => commenter(t, r.actuel));
        X.noter(`⛔ S${numSem(s)} : ${esc(r.erreur)} Votre commentaire « ${esc(v)} » n'est pas enregistré.`); X.dessiner();
    }
    function aller(l) { lieu = l; conflit = null; X.taire(); const u = new URL(location); u.searchParams.set('lieu', l); history.replaceState(null, '', u); }
    racine.addEventListener('change', (ev) => {
        const t = ev.target, c = t.dataset.c; if (t.id === 'f-lieu') { aller(t.value); return X.apres(X.dessiner); }
        if (c === 'com') commenter(t); else if (c === 'vol') volume(t, t.value);
    });
    racine.addEventListener('keydown', (ev) => { if (ev.target.dataset?.c === 'vol' && ev.key === 'Escape') { ev.target.value = ev.target.defaultValue; conflit = null; PL.erreur(); ev.target.select(); } });
    racine.addEventListener('input', (ev) => { const o = ev.target.closest('#f-ferie'); if (o) aj = {d: o.elements.d.value, nom: o.elements.nom.value}; });
    racine.addEventListener('submit', async (ev) => {
        ev.preventDefault(); const {d, nom} = aj, r = await demander('ferie_ajouter', {date: d, nom});
        if (!r.ok) { erreur = r.erreur; X.dessiner('#f-ferie [name=d]'); return; }
        aj = null; erreur = ''; X.noter(`✓ ${esc(nom.trim())}, ${long(d)} : ajouté.`, {quoi: 'ferie_retirer', corps: {date: d}}); X.dessiner('[data-a="ajout"]');
    });
    PL.colonnes(racine);
    lieu = new URLSearchParams(location.search).get('lieu'); X.dessiner();
})();
