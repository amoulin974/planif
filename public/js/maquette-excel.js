/* Maquette et Excel (UC-3 ; 2.1.1, 2.1.2, 2.1.11) : fichier de travail d'une étape, fichier de l'université importé ou généré.
   Repris du wireframe « Remplir une maquette » de l'analyse. Le fichier choisi reste dans le navigateur : il est envoyé pour l'analyse,
   puis de nouveau avec les réponses ; rien n'est enregistré avant « Appliquer » ou « Importer ». */
(() => {
    const {$, N, esc, nb, pl} = PL, D = PL.donnees(), etape = D.mode === 'etape';
    const e = (t) => esc(nb(t)), maj = (t) => t.charAt(0).toUpperCase() + t.slice(1), val = (v) => v === null || v === undefined || v === '' ? 'vide' : v;
    // fichier : ce qui a été choisi ; A : son analyse ; rep : réponses aux questions ; choix : décisions sur les changements
    let fichier = null, A = null, rep = {}, choix = {}, vue = 'depot', imports = D.imports, occupe = false, exporte = D.exporte;

    // ---------- échanges ----------
    const dire = (g, t) => { $('etat').innerHTML = g ? `<span class="pm-point ${g}"></span>${t}` : ''; };
    function erreur(t) { $('erreur').hidden = !t; $('erreur').textContent = t ? `⛔ ${nb(t)}` : ''; }
    function message(t, plus = '') { $('message').hidden = !t; $('message').innerHTML = t ? `${e(t)}${plus}` : ''; }
    async function poster(url, champs, attente) {
        if (occupe) return null;
        occupe = true; erreur(''); dire('encours', attente); document.body.setAttribute('aria-busy', 'true');
        try {
            const f = new FormData(); Object.entries(champs).forEach(([k, v]) => v instanceof Blob ? f.append(k, v, fichier.nom) : f.append(k, typeof v === 'string' ? v : JSON.stringify(v)));
            const r = await fetch(url, {method: 'POST', headers: {'X-Jeton': D.jeton}, body: f});
            if (r.ok && !(r.headers.get('Content-Type') || '').includes('json')) return {ok: true, blob: await r.blob(), nom: /filename="?([^";]+)/.exec(r.headers.get('Content-Disposition') || '')?.[1] || 'maquette.xlsx'};
            const d = await r.json().catch(() => ({erreur: r.status === 413 ? 'Le fichier est trop gros pour le serveur.' : 'Le serveur n\'a pas pu répondre : rien n\'est enregistré.'}));
            return {...d, ok: r.ok, statut: r.status};
        } catch (x) {
            return {ok: false, statut: 0, erreur: 'Le serveur ne répond pas : rien n\'est enregistré. Vérifiez votre connexion, puis recommencez.'};
        } finally { occupe = false; document.body.removeAttribute('aria-busy'); dire('', ''); }
    }
    async function telecharger(url, attente) {
        const r = await poster(url, {}, attente); if (!r) return false;
        if (!r.ok) { erreur(r.erreur); return false; }
        const a = document.createElement('a'); a.href = URL.createObjectURL(r.blob); a.download = r.nom; document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 60000);
        return r.nom;
    }
    async function choisir(f) {
        if (!f) return;
        // gardé en mémoire : le fichier peut changer sur l'ordinateur pendant la relecture
        try { fichier = {nom: f.name, contenu: new Blob([await f.arrayBuffer()])}; } catch (x) { erreur('Ce fichier ne peut pas être lu : fermez-le dans Excel, puis recommencez.'); return; }
        rep = {}; choix = {}; message(''); await analyser();
    }
    async function analyser() {
        const r = await poster(D.urls.analyser, {fichier: fichier.contenu, reponses: rep}, 'Lecture du fichier…'); if (!r) return;
        if (!r.ok) { erreur(r.erreur); if (!A) { fichier = null; dessiner(); $('choisir')?.focus(); } return; }
        const avant = A?.questions.length || 0; montrer(r);
        if (avant && reste() && vue === 'questions') message(`Vos réponses font apparaître ${pl(reste(), 'nouveau point', 'nouveaux points')}.`);
    }
    function montrer(r) {
        A = r; const cles = new Set(A.changements.map((x) => x.cle)); choix = Object.fromEntries(Object.entries(choix).filter(([k]) => cles.has(k)));
        vue = !etape && reste() ? 'questions' : 'changements';
        dessiner(); scrollTo(0, 0); $('titre').focus();
    }
    async function appliquer() {
        const r = await poster(D.urls.appliquer, {fichier: fichier.contenu, reponses: rep, choix, empreinte: A.empreinte}, 'Enregistrement…'); if (!r) return;
        if (!r.ok) { if (r.analyse) montrer(r.analyse); erreur(r.erreur); return; }
        imports = r.imports; A = fichier = null; vue = 'depot'; rep = {}; choix = {}; exporte = etape ? null : exporte; dessiner();
        message(r.message, ` <button type="button" class="pm-btn pm-petit" data-a="annuler|${r.import}">Annuler</button>${D.retour ? ` <a href="${esc(D.retour)}">Voir la maquette</a>` : ''}`);
        dire('ok', 'Import terminé'); scrollTo(0, 0); $('titre').focus();
    }
    async function annuler(id, confirme) {
        const r = await poster(D.annuler.replace('/0/', `/${id}/`), {confirme: confirme ? '1' : '0'}, 'Annulation…'); if (!r) return;
        if (r.confirmer) { message(r.erreur, ` <button type="button" class="pm-btn pm-petit pm-danger" data-a="annulerQuandMeme|${id}">Annuler l'import quand même</button> <button type="button" class="pm-btn pm-petit" data-a="taire">Garder l'import</button>`); $('message').querySelector('[data-a=taire]').focus(); return; }
        if (!r.ok) { erreur(r.erreur); return; }
        imports = r.imports; dessiner(); message(r.message); dire('ok', 'Import annulé'); $('titre').focus();
    }

    // ---------- pages ----------
    const reste = () => A.questions.filter((q) => !rep[q.id]).length, aDecider = (x) => ['conflit', 'retrait', 'erreur'].includes(x.sorte);
    const retour = (t) => D.retour ? `<div class="mq-bas"><a class="pm-btn" href="${esc(D.retour)}">← ${t}</a></div>` : '';
    const depot = (t, principal = true) => `<div class="mq-depot" id="depot"><button type="button" class="pm-btn${principal ? ' pm-principal' : ''}" id="choisir" data-a="choisir" data-k="choisir">${t}</button><input type="file" id="fichier" accept=".xlsx,.xlsm" tabindex="-1" aria-label="${t}"> <span class="pm-discret">ou déposez-le ici.</span></div>`;
    const journal = () => imports.length ? `<section class="mq-carte"><h2>Derniers imports</h2><ul class="mq-journal">${imports.map((i) => `<li><span>${esc(i.date)}, ${esc(i.auteur)}${N}: <strong>${esc(i.fichier)}</strong> <span class="pm-discret">(${esc(i.source)})</span></span>${i.annule ? '<span class="pm-badge">annulé</span>' : D.modifiable ? `<button type="button" class="pm-btn pm-petit" data-a="annuler|${i.id}" data-k="annuler|${i.id}" aria-label="Annuler l'import de ${esc(i.fichier)}, ${esc(i.date)}">Annuler cet import</button>` : ''}</li>`).join('')}</ul></section>` : '';

    function vueDepot() {
        if (!etape) return `<section class="mq-carte"><div class="mq-tete"><h2>Importer le fichier de l'université</h2></div><p>Le classeur Excel (.xlsm ou .xlsx) avec ses onglets VET1, VET2… Rien n'est enregistré avant votre accord. Les noms de personnes qu'il contient ne sont pas repris.</p>
            ${D.modifiable ? depot('Choisir un fichier…') : `<p class="pm-discret">Lecture seule${N}: vous ne pouvez pas importer.</p>`}${retour('Revenir à la maquette')}</section>${journal()}`;
        return `<section class="mq-carte"><h2>1. Exporter</h2><p>Un classeur pour ${esc(D.nom)}, avec un onglet par pas${N}: UE, Modules, Coefficients, Heures, Hors UE. Les deux semestres y sont, avec ce qui est déjà saisi. Ce n'est pas le fichier de l'université.</p>
            <button type="button" class="pm-btn${exporte ? '' : ' pm-principal'}" data-a="exporter" data-k="exporter"${D.close ? ' disabled' : ''}>Exporter ${esc(D.fichier)}</button> <span role="status">${exporte ? `✓ Dernier export${N}: ${esc(exporte)}.` : ''}</span></section>
            <section class="mq-carte"><h2>2. Réimporter</h2><p>Le fichier modifié est comparé à la planif. Vous voyez chaque changement avant de l'accepter, et ce que vos collègues ont saisi entre-temps n'est pas écrasé.</p>
            ${D.modifiable ? `${depot('Choisir le fichier modifié…', Boolean(exporte))}<p class="pm-discret">Un fichier d'une autre étape ou d'un ancien modèle est refusé.</p>` : `<p class="pm-discret">Lecture seule${N}: vous pouvez exporter, pas réimporter.</p>`}${retour('Revenir à la maquette')}</section>${journal()}`;
    }

    const lues = () => `${pl(A.etapes.length, 'étape', 'étapes')}, ${pl(A.etapes.reduce((t, x) => t + x.ue, 0), 'UE', 'UE')}, ${pl(A.etapes.reduce((t, x) => t + x.modules, 0), 'module', 'modules')}, ${pl(A.etapes.reduce((t, x) => t + x.hors, 0), 'suivi hors UE', 'suivis hors UE')}`;
    const avis = (l) => l.length ? `<h3>Non repris, ou à savoir</h3><ul class="mq-alertes">${l.map((t) => `<li>ⓘ ${e(t)}</li>`).join('')}</ul>` : '';
    const listeEtapes = () => `<details><summary>Ce que le fichier contient</summary><div class="mq-defile"><table class="mq-table"><thead><tr><th scope="col">Onglet</th><th scope="col">Étape</th><th scope="col" class="mq-d">UE</th><th scope="col" class="mq-d">Modules</th><th scope="col" class="mq-d">Hors UE</th></tr></thead><tbody>${A.etapes.map((x) => `<tr><td>${esc(x.onglet)}</td><th scope="row">${esc(x.nom)} ${x.nouvelle ? '<span class="pm-badge">nouvelle</span>' : '<span class="pm-discret">déjà dans la maquette</span>'}</th><td class="mq-d">${x.ue}</td><td class="mq-d">${x.modules}</td><td class="mq-d">${x.hors}</td></tr>`).join('')}</tbody></table></div></details>`;

    function vueQuestions() {
        const n = reste(), connues = A.etapes.filter((x) => !x.nouvelle).length;
        return `<section class="mq-carte"><div class="mq-tete"><h2>${esc(fichier.nom)}</h2><span class="pm-discret">${lues()} lus.</span></div>
            ${connues ? `<p class="pm-bandeau info">ⓘ La maquette contient déjà ${connues === A.etapes.length ? 'ces étapes' : `${connues} de ces étapes`}. Les lignes sont rapprochées par leur code${N}: vous verrez chaque changement avant et après.</p>` : ''}${listeEtapes()}
            <h3>${n ? `${pl(n, 'point demande', 'points demandent')} une réponse` : '✓ Tout est réglé'}</h3>
            <ul class="mq-imp">${A.questions.map((q, i) => `<li><div><strong>${e(q.titre)}</strong><p>${e(q.probleme)}</p></div><div class="mq-rep" role="group" aria-label="${e(q.titre)}">${q.choix.map(([v, t], k) => `<button type="button" class="pm-btn${k ? ' pm-leger' : ''}" data-a="repondre|${i}|${k}" data-k="q|${i}|${k}" aria-pressed="${rep[q.id] === v}">${rep[q.id] === v ? '✓ ' : ''}${e(t)}</button>`).join('')}</div></li>`).join('')}</ul>${avis(A.avis)}
            <div class="mq-bas mq-colle"><button type="button" class="pm-btn" data-a="abandonner">Abandonner</button>${n ? '<button type="button" class="pm-btn" data-a="accepter" data-k="accepter">Accepter toutes les corrections</button>' : ''}<span class="mq-fin">${n ? `<span class="pm-discret">Répondez d'abord ${n > 1 ? `aux ${n} points` : 'au dernier point'}.</span> ` : ''}<button type="button" class="pm-btn pm-principal" data-a="suite" data-k="suite"${n ? ' disabled' : ''}>Voir les changements →</button></span></div></section>`;
    }

    function vueChangements() {
        const l = A.changements, dec = l.filter(aDecider), mods = l.filter((x) => x.sorte === 'modif'), ign = l.filter((x) => x.sorte === 'ignore');
        const r = dec.filter((x) => !choix[x.cle]).length, pris = (x) => choix[x.cle] !== 'planif', n = mods.filter(pris).length + dec.filter((x) => choix[x.cle] === 'fichier').length;
        const bouton = (x, v, t) => `<button type="button" class="pm-btn" data-a="decider|${l.indexOf(x)}|${v}" data-k="d|${l.indexOf(x)}|${v}" aria-pressed="${choix[x.cle] === v}">${choix[x.cle] === v ? '✓ ' : ''}${e(t)}</button>`;
        const ligne = {ue: 'l\'UE', mod: 'le module', hors: 'la ligne'};
        const decision = (x) => `<li><div><strong>${e(x.ou)}</strong><p>${x.sorte === 'conflit' ? `${e(maj(x.quoi))}${N}: changé des deux côtés depuis l'export.` : x.sorte === 'retrait' ? `Cette ligne n'est plus dans le fichier.${x.g === 'ue' ? ' La retirer enlève aussi ses coefficients.' : ''}` : `${e(maj(x.quoi))}${N}: «${N}${esc(val(x.apres))}${N}» ${e(x.apres ? x.pourquoi : 'n\'est pas accepté')}.`}</p></div>
            <div class="mq-rep" role="group" aria-label="${esc(`${x.ou}, ${x.quoi}`)}">${x.sorte === 'conflit' ? bouton(x, 'planif', `Garder ${val(x.avant)} (planif)`) + bouton(x, 'fichier', `Prendre ${val(x.apres)} (fichier)`) : x.sorte === 'retrait' ? bouton(x, 'planif', `Garder ${ligne[x.g]}`) + bouton(x, 'fichier', 'Retirer de la planif') : bouton(x, 'planif', x.nouveau ? 'Ne pas ajouter la ligne' : `Garder ${val(x.avant)} (planif)`)}</div></li>`;
        const total = mods.length + dec.length;
        return `<section class="mq-carte"><div class="mq-tete"><h2>${esc(fichier.nom)}</h2><span class="pm-discret">${total ? `${pl(total, 'changement trouvé', 'changements trouvés')}. Rien n'est enregistré avant «${N}${etape ? 'Appliquer' : 'Importer'}${N}».` : 'Aucun changement : la planif contient déjà tout ce que dit ce fichier.'.replace(' :', `${N}:`)}</span></div>
            ${etape ? '' : listeEtapes()}
            ${dec.length ? `<h3>${r ? pl(r, 'point à décider', 'points à décider') : '✓ Tout est décidé'}</h3><ul class="mq-imp">${dec.map(decision).join('')}</ul>${dec.some((x) => x.sorte === 'erreur') ? '<p class="pm-discret">Pour une valeur refusée, vous pouvez aussi corriger le fichier et le réimporter.</p>' : ''}` : ''}
            ${mods.length ? `<h3>Modifications du fichier</h3><div class="mq-boite" tabindex="0" role="region" aria-label="Modifications du fichier"><table class="mq-table"><thead><tr><th scope="col"><label class="mq-coche"><input type="checkbox" data-a="tous" data-k="tous"${mods.every(pris) ? ' checked' : ''}> Prendre</label></th><th scope="col">Ligne</th><th scope="col">Donnée</th><th scope="col">Dans la planif</th><th scope="col">Dans le fichier</th></tr></thead><tbody>
            ${mods.map((x) => `<tr><td><input type="checkbox" data-a="prendre|${l.indexOf(x)}" data-k="p|${l.indexOf(x)}"${pris(x) ? ' checked' : ''} aria-label="Prendre${N}: ${esc(`${x.ou}, ${x.quoi}`)}"></td><th scope="row">${e(x.ou)}</th><td>${e(x.quoi)}${x.note ? `<span class="mq-petit">${e(x.note)}</span>` : ''}</td><td>${e(val(x.avant))}</td><td><strong>${e(val(x.apres))}</strong></td></tr>`).join('')}</tbody></table></div>` : ''}
            ${avis([...ign.map((x) => `${x.ou}, ${x.quoi} : ${x.pourquoi}.`), ...A.avis])}
            <div class="mq-bas mq-colle"><button type="button" class="pm-btn" data-a="abandonner">${total ? 'Abandonner' : 'Fermer'}</button>${A.questions.length ? '<button type="button" class="pm-btn" data-a="questions">← Revenir aux réponses</button>' : ''}<span class="mq-fin">${r ? `<span class="pm-discret">Répondez d'abord ${r > 1 ? `aux ${r} points` : 'au dernier point'}. </span>` : ''}${total ? `<button type="button" class="pm-btn pm-principal" data-a="appliquer" data-k="appliquer"${r || !n ? ' disabled' : ''}>${etape ? 'Appliquer' : 'Importer dans la maquette :'.replace(' :', `${N}:`)} ${pl(n, 'changement', 'changements')}</button>` : ''}</span></div></section>`;
    }

    function dessiner() {
        const k = document.activeElement?.dataset?.k, y = scrollY, b = document.querySelector('.mq-boite')?.scrollTop, ouvert = document.querySelector('details')?.open;
        $('contenu').innerHTML = {depot: vueDepot, questions: vueQuestions, changements: vueChangements}[vue]();
        if (b) document.querySelector('.mq-boite')?.scrollTo(0, b); if (ouvert && document.querySelector('details')) document.querySelector('details').open = true;
        scrollTo(0, y); if (k) document.querySelector(`[data-k="${CSS.escape(k)}"]`)?.focus({preventScroll: true});
    }

    const ACTIONS = {
        choisir: () => $('fichier').click(),
        exporter: async () => { if (await telecharger(D.urls.exporter, 'Préparation du fichier…')) { exporte = 'à l\'instant'; dessiner(); $('choisir')?.focus(); } },
        generer: async () => { const n = await telecharger(D.urls.generer, 'Préparation du fichier…'); if (n) message(`Fichier téléchargé : ${n}`); },
        repondre: ([i, k]) => { const q = A.questions[i]; rep[q.id] = q.choix[k][0]; dessiner(); $('annonce').textContent = reste() ? `${pl(reste(), 'point restant', 'points restants')}` : 'Tout est réglé'; },
        accepter: () => { A.questions.forEach((q) => { rep[q.id] ??= q.choix[0][0]; }); dessiner(); document.querySelector('[data-k=suite]').focus(); },
        suite: analyser, questions: () => { vue = 'questions'; dessiner(); scrollTo(0, 0); $('titre').focus(); },
        decider: ([i, v]) => { choix[A.changements[i].cle] = v; dessiner(); },
        prendre: ([i]) => { const c = A.changements[i].cle; if (choix[c] === 'planif') delete choix[c]; else choix[c] = 'planif'; dessiner(); },
        tous: (_, b) => { A.changements.filter((x) => x.sorte === 'modif').forEach((x) => { if (b.checked) delete choix[x.cle]; else choix[x.cle] = 'planif'; }); dessiner(); },
        abandonner: () => { A = fichier = null; vue = 'depot'; rep = {}; choix = {}; erreur(''); message(''); dessiner(); $('titre').focus(); },
        appliquer, annuler: ([id]) => annuler(id, false), annulerQuandMeme: ([id]) => annuler(id, true), taire: () => { message(''); $('titre').focus(); },
    };
    $('mq').addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-a]'); if (!b || b.disabled) return;
        const [a, ...arg] = b.dataset.a.split('|'); ACTIONS[a]?.(arg, b);
    });
    $('mq').addEventListener('change', (ev) => { if (ev.target.id === 'fichier') { choisir(ev.target.files[0]); ev.target.value = ''; } });
    ['dragover', 'dragleave', 'drop'].forEach((t) => addEventListener(t, (ev) => {
        const z = ev.target.closest?.('#depot'); $('depot')?.classList.toggle('mq-survol', t === 'dragover' && Boolean(z));
        if ($('depot')) ev.preventDefault(); if (t === 'drop' && z) choisir(ev.dataTransfer.files[0]);
    }));
    if (D.mode === 'generer') document.querySelectorAll('.typo').forEach((x) => { x.textContent = nb(x.textContent); }); else dessiner();
})();
