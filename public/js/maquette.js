/* Remplir une maquette (UC-33, UC-20), repris du wireframe « Remplir une maquette » de l'analyse : étapes (VET), puis pour chaque étape
   UE, modules, coefficients, heures et partage ; enfin vérifier. Tout est calculé par le serveur (heures équivalent TD, partage, contrôles),
   qui rend l'état après chaque enregistrement. Chaque case part seule, avec la valeur qu'on avait sous les yeux (T1).
   Clé d'une case : data-k="ele-12:heures.CM" (objet:champ), les mêmes que dans les contrôles. */
(() => {
    const {$, N, esc, nb, pl, nbr} = PL, D = PL.donnees(), RAFRAICHIR_MS = 5000;
    const TYPES = ['CM', 'TD', 'TP'], PAS = [['ue', 'UE'], ['modules', 'Modules'], ['coef', 'Coefficients'], ['heures', 'Heures et partage']];
    const L = D.listes, MODES = [['forfait', 'forfait'], ['groupe', 'par groupe'], ['etudiant', 'par étudiant']], VIDE = 'aucun module';
    let M = D.etat, lecture = D.lecture;

    // ---------- lire l'état ----------
    const E = () => M.etapes, parId = (id) => E().find((e) => e.id === Number(id));
    const nomE = (id) => parId(id)?.nom || 'une étape retirée', courtE = (id) => parId(id)?.court || 'une étape retirée';
    const maj = (t) => t.charAt(0).toUpperCase() + t.slice(1), esp = (t) => nb(esc(t));
    const NIV = {bloquant: ['à corriger', '⛔', 'bloquant'], remplir: ['à remplir', '○', 'neutre'], attention: ['à vérifier', '⚠', 'attention'], ok: ['complet', '✓', 'succes']};
    const compte = (c) => ['bloquant', 'remplir', 'attention'].map((n) => [n, c.filter((x) => x.niveau === n).length]).filter(([, n]) => n);
    const pasVide = (e, pas, ss = e.semestres) => !ss.some((s) => (pas === 'ue' ? s.ues : s.modules).length);
    // état d'un pas (toute l'étape ou un seul semestre), ou d'un semestre entier si pas est nul
    function etatPas(e, pas, un) {
        const c = e.controles.filter((x) => (!pas || x.pas === pas) && (!un || x.semestre === un.s)), [[niv, n] = ['ok', 0]] = compte(c);
        const court = niv === 'remplir' && pas && pasVide(e, pas, un ? [un] : e.semestres) ? 'à faire' : niv === 'ok' ? 'complet' : `${n} ${NIV[niv][0]}`;
        return {t: court, n, niv, c: NIV[niv][2], i: NIV[niv][1], fini: !['bloquant', 'remplir'].includes(niv)};
    }
    // semestre à ouvrir : le premier où il reste quelque chose à faire pour ce pas
    const semA = (e, pas) => Math.max(0, e.semestres.findIndex((s) => !etatPas(e, pas, s).fini));

    // ---------- navigation : étapes › une étape, un semestre, un pas › vérifier ----------
    let vue = 'etapes', eid = null, sem = 0, pas = 'ue', ouvert = null, detail = false, retrait = null, defait = null, info = '', question = null, nature = '';
    const etapeC = () => parId(eid), semC = () => etapeC().semestres[sem];
    function adresse(pousse) {
        const u = new URL(location); u.search = '';
        if (vue === 'etape') { u.searchParams.set('etape', eid); u.searchParams.set('semestre', semC().s); u.searchParams.set('pas', pas); } else if (vue === 'verifier') u.searchParams.set('vue', 'verifier');
        if (u.href !== location.href) history[pousse ? 'pushState' : 'replaceState'](null, '', u);
    }
    function lireAdresse() {
        const q = new URLSearchParams(location.search), e = parId(q.get('etape'));
        vue = e ? 'etape' : q.get('vue') === 'verifier' ? 'verifier' : 'etapes';
        if (e) { eid = e.id; sem = Math.max(0, e.semestres.findIndex((s) => String(s.s) === q.get('semestre'))); pas = PAS.some(([k]) => k === q.get('pas')) ? q.get('pas') : 'ue'; }
    }
    function aller(v, o = {}, focus) {
        vue = v; if (o.e) eid = Number(o.e); if ('sem' in o) sem = o.sem; if (o.pas) pas = o.pas; if (v === 'etape' && !semC()) sem = 0;
        ouvert = null; retrait = null; question = null; detail = false; nature = ''; adresse(true); dessiner(); window.scrollTo(0, 0);
        if (focus) viser(focus); else $('titre').focus();
    }
    // la case d'un contrôle ; le code de l'étape se saisit dans sa ligne
    function viser(k) {
        if (/^etp-\d+:code$/.test(k) && !lecture) { const id = Number(k.slice(4).split(':')[0]); if (vue !== 'etapes') aller('etapes'); ouvert = `m${id}`; dessiner(); document.querySelector('#f-etape [name=code]')?.focus(); return; }
        (document.querySelector(`[data-k="${k}"]`) || $('titre')).focus();
    }
    const ro = () => lecture ? ' disabled' : '';
    const champ = (k, v, cl, aria, plus = '') => `<input type="text" class="${cl}" data-k="${k}" data-avant="${esc(v)}" value="${esc(v)}" aria-label="${esc(aria)}"${ro()}${plus}>`;
    const num = (k, v, aria, plus) => champ(k, v ? nbr(v) : '', 'mq-n', aria, ' inputmode="decimal" autocomplete="off"' + (plus || ''));
    const choix = (k, v, l, aria) => `<select data-k="${k}" data-avant="${esc(v)}" aria-label="${esc(aria)}"${ro()}>${PL.opt(l, v)}</select>`;
    const pastille = (x) => `<span class="pm-pastille ${x.c}"><span aria-hidden="true">${x.i}</span> ${x.t}</span>`;
    const excel = (route, id, lib, cl = '', aria = '') => D.excel[route] ? `<a class="pm-btn ${cl}" href="${esc(D.excel[route].replace(D.modele, id))}"${aria ? ` aria-label="${esc(aria)}"` : ''}>${lib}</a>` : '';

    // ---------- étapes ----------
    function vueEtapes() {
        if (!E().length) {
            if (lecture) return '<section class="mq-carte mq-vide"><h2>Étapes de la maquette</h2><p class="pm-discret">Aucune étape pour l\'instant.</p></section>';
            return `<section class="mq-carte mq-vide"><h2>Comment voulez-vous remplir cette maquette${N}?</h2>
            <div class="mq-choix">${D.excel.maquette_importer ? `<a class="mq-option" href="${esc(D.excel.maquette_importer)}"><strong>Importer le fichier Excel de l'université</strong><span>Le fichier de l'an dernier, ou celui que vous avez déjà commencé. Tout reste modifiable ensuite.</span></a>` : ''}
            <button type="button" class="mq-option" data-a="ajout"><strong>Saisir ici</strong><span>Vous listez d'abord les étapes (${D.but ? 'BUT 1, BUT 2 parcours A…' : 'une par année et par parcours'}), puis vous remplissez chacune.</span></button></div>${ouvert === 'ajout' ? formEtape() : ''}</section>`;
        }
        const suite = E().map((e) => { const p = PAS.find(([k]) => !etatPas(e, k).fini); return p ? [e, p[0]] : null; }).find(Boolean);
        return `<section class="mq-carte"><div class="mq-tete"><h2>Étapes de la maquette</h2><span class="pm-discret">Une étape (VET) est un onglet du fichier de l'université${N}: une année, un parcours et, si besoin, une modalité.</span></div>
            <div class="mq-defile"><table class="mq-table"><thead><tr><th scope="col">Étape</th><th scope="col">Code</th><th scope="col" class="mq-d">Effectif prévu</th>${PAS.map(([, l], i) => `<th scope="col">${i + 1}. ${l}</th>`).join('')}<th scope="col" class="mq-d">HeTD portées</th><th scope="col"><span class="pm-sr">Actions</span></th></tr></thead><tbody>
            ${E().map((e) => `<tr><th scope="row"><button type="button" class="pm-lien mq-fort" data-e="${e.id}" data-p="ue">${esc(e.nom)}</button></th><td><code>${esc(e.code)}</code></td><td class="mq-d">${num(`etp-${e.id}:prevision`, e.prevision, `Effectif prévu, ${e.nom}`)}</td>
                ${PAS.map(([k, l]) => { const x = etatPas(e, k); return `<td><button type="button" class="mq-pas" data-e="${e.id}" data-p="${k}" data-sem="${semA(e, k)}" aria-label="${esc(`${l}, ${e.nom} : ${x.t}`)}">${pastille(x)}</button></td>`; }).join('')}
                <td class="mq-d">${nbr(e.hetd)}</td><td><span class="mq-act">${lecture ? '' : `${e.copier ? `<button type="button" class="pm-btn pm-petit" data-copie="${e.id}|${e.copier.id}" aria-label="${esc(`Copier ${e.copier.nom} dans ${e.nom}`)}">Copier «${N}${esc(e.copier.court.replace('parcours ', ''))}${N}»</button>` : ''}<button type="button" class="pm-btn pm-petit" data-mod="${e.id}" aria-expanded="${ouvert === `m${e.id}`}" aria-label="${esc(`Modifier ${e.nom}`)}">Modifier</button>`}${boutonsExcel(e, 'pm-petit')}</span></td></tr>${ouvert === `m${e.id}` ? `<tr><td colspan="9">${formEtape(e)}</td></tr>` : ''}`).join('')}
            </tbody><tfoot><tr><th scope="row" colspan="7">Total de la maquette</th><td class="mq-d"><strong>${nbr(M.hetd)}</strong></td><td></td></tr></tfoot></table></div>
            <div class="mq-bas">${lecture ? '' : '<button type="button" class="pm-btn" data-a="ajout">+ Ajouter une étape</button>'}${suite && !lecture ? `<button type="button" class="pm-btn pm-principal mq-fin" data-e="${suite[0].id}" data-p="${suite[1]}" data-sem="${semA(...suite)}">Continuer${N}: ${esc(suite[0].nom)}, semestre ${suite[0].semestres[semA(...suite)].s}, ${PAS.find(([k]) => k === suite[1])[1]} →</button>` : ''}</div>
            ${ouvert === 'ajout' ? formEtape() : ''}</section>`;
    }
    const boutonsExcel = (e, cl) => excel('etape_exporter', e.id, 'Exporter', cl, `Exporter ${e.nom} en Excel`) + (lecture ? '' : excel('etape_importer', e.id, 'Réimporter', cl, `Réimporter le fichier Excel de ${e.nom}`));
    const voies = (mod) => mod === 'initial' ? ['etudiant', 'fc'] : mod === 'alternance' ? ['apprenti', 'pro'] : L.voies.map(([k]) => k);
    // un BUT : BUT 1, BUT 2, BUT 3 ; sinon un nom et les semestres
    const ANNEES = [['1,2', 'BUT 1'], ['3,4', 'BUT 2'], ['5,6', 'BUT 3']], SEMESTRES = [['1,2', 'S1 et S2'], ['3,4', 'S3 et S4'], ['5,6', 'S5 et S6']];
    const formEtape = (e) => `<form class="mq-form" id="f-etape" data-id="${e?.id || ''}" autocomplete="off" aria-label="${e ? esc(`Modifier ${e.nom}`) : 'Ajouter une étape'}">${D.but ? (e ? `<strong>${esc(e.base)}</strong>` : `<label>Année <select name="semestres">${PL.opt(ANNEES)}</select></label>`) : `<label>Nom <input name="nom" size="24" maxlength="60" value="${esc(e ? e.base : D.formation)}"></label>${e ? '' : `<label>Semestres <select name="semestres">${PL.opt(SEMESTRES, '5,6')}</select></label>`}`}
        <label>Parcours <select name="parcours">${PL.opt(M.parcours, e?.parcours, 'aucun')}</select></label><label>Modalité <select name="modalite">${PL.opt([['commune', 'commune'], ['initial', 'initial'], ['alternance', 'alternance']], e?.modalite || 'commune')}</select></label><label>Code Apogée <input name="code" size="12" maxlength="20" value="${esc(e?.code)}"></label>
        <fieldset class="mq-ligne"><legend>Voies d'accès</legend>${L.voies.map(([k, t]) => `<label><input type="checkbox" name="voie" value="${k}"${(e ? e.voies : voies('')).includes(k) ? ' checked' : ''}> ${t}</label>`).join('')}</fieldset>${e ? '' : '<label>Effectif <input name="effectif" size="4" inputmode="numeric"></label>'}
        <button type="submit" class="pm-btn pm-principal">${e ? 'Valider' : 'Ajouter'}</button><button type="button" class="pm-btn" data-a="annuler">Annuler</button>${e ? `<span class="mq-fin">${suppr(`etp-${e.id}`, `Retirer ${e.nom}`, 'Retirer l\'étape')}</span>` : ''}<span class="mq-err" role="alert"></span>${M.parcours.length ? '' : `<span class="pm-discret">Les parcours se déclarent dans les caractéristiques de la maquette (<a href="${esc(D.urls.liste)}">liste des maquettes</a>).</span>`}</form>`;

    // ---------- une étape ----------
    function vueEtape() {
        const e = etapeC(), s = semC(), i = PAS.findIndex(([k]) => k === pas), ie = E().indexOf(e);
        const suivant = i < 3 ? `<button type="button" class="pm-btn pm-principal" data-e="${e.id}" data-p="${PAS[i + 1][0]}">${i + 2}. ${PAS[i + 1][1]} →</button>`
            : e.semestres[sem + 1] ? `<button type="button" class="pm-btn pm-principal" data-e="${e.id}" data-p="ue" data-sem="${sem + 1}">Semestre ${e.semestres[sem + 1].s} →</button>`
            : E()[ie + 1] ? `<button type="button" class="pm-btn pm-principal" data-e="${E()[ie + 1].id}" data-p="ue" data-sem="0">Étape suivante${N}: ${esc(E()[ie + 1].nom)} →</button>` : `<button type="button" class="pm-btn pm-principal" data-a="verifier">${VERIFIER} →</button>`;
        const prec = i > 0 ? `<button type="button" class="pm-btn" data-e="${e.id}" data-p="${PAS[i - 1][0]}">← ${i}. ${PAS[i - 1][1]}</button>` : '<button type="button" class="pm-btn" data-a="etapes">← Toutes les étapes</button>';
        const c = e.controles.filter((x) => x.pas === pas && x.semestre === s.s);
        return `<div class="mq-nav"><div class="lm-bascule" role="group" aria-label="Semestre">${e.semestres.map((x, k) => `<button type="button" aria-pressed="${k === sem}" data-e="${e.id}" data-p="${pas}" data-sem="${k}">Semestre ${x.s} ${ico(etatPas(e, null, x))}</button>`).join('')}</div>
            <ol class="mq-etapes" aria-label="Remplir ${esc(e.nom)}, semestre ${s.s}">${PAS.map(([k, l], n) => { const x = etatPas(e, k, s); return `<li><button type="button" data-e="${e.id}" data-p="${k}"${k === pas ? ' aria-current="step"' : ''}><span class="mq-num">${n + 1}</span> ${l} ${ico(x)}</button></li>`; }).join('')}</ol></div>
            <section class="mq-carte"><h2 class="pm-sr">${PAS[i][1]} du semestre ${s.s}</h2><div class="mq-tete"><span class="pm-discret">${AIDE[pas]}</span><span class="mq-fin">${c.length ? `<button type="button" class="mq-resume" data-a="detail" aria-expanded="${detail}" aria-controls="alertes">${compte(c).map(([k, n]) => `<span class="mq-ico ${NIV[k][2]}"><span aria-hidden="true">${NIV[k][1]}</span> ${n} ${NIV[k][0]}</span>`).join(' ')} <span class="mq-voir">${detail ? 'Masquer' : 'Voir'}</span></button>` : '<span class="mq-ok">✓ complet</span>'}</span></div>
            <ul class="mq-alertes" id="alertes"${detail && c.length ? '' : ' hidden'}>${c.map((x) => `<li><span class="mq-ico ${NIV[x.niveau][2]}" aria-hidden="true">${NIV[x.niveau][1]}</span> ${x.cle ? `<button type="button" class="pm-lien" data-f="${x.cle}">${txt(x)}</button>` : txt(x)}</li>`).join('')}</ul>${({ue: pasUE, modules: pasModules, coef: pasCoef, heures: pasHeures})[pas](e, s)}
            <div class="mq-bas">${prec}<span class="mq-fin">${suivant}</span></div></section>`;
    }
    const VERIFIER = D.excel.maquette_generer ? 'Vérifier et générer' : 'Vérifier';
    const ico = (x) => `<span class="mq-ico ${x.c}" aria-hidden="true">${x.i}${x.n ? ` ${x.n}` : ''}</span><span class="pm-sr">, ${x.t}</span>`;
    const AIDE = {ue: 'Une UE par compétence. Le total doit faire 30 ECTS.', modules: `Chaque module est saisi une seule fois, même s'il compte dans plusieurs UE.`,
        coef: `Une case vide${N}: le module ne compte pas dans cette UE. Chaque UE doit faire 100.`, heures: 'Heures par étudiant. Le nombre de groupes est celui de l\'étape, sauf si vous le changez pour un module.'};
    const txt = (x) => esp(maj(x.niveau === 'remplir' ? `à remplir : ${x.texte}` : x.texte));
    // retrait : direct si rien n'est perdu, sinon confirmation sur place ; toujours annulable
    const suppr = (k, aria, lib) => lecture ? '' : retrait?.k === k ? `<span class="mq-confirme" role="group" aria-label="${esc(aria)}">${esp(retrait.t)} ${retrait.non ? '' : `<button type="button" class="pm-btn pm-petit pm-danger" data-oui="${k}">Retirer</button>`}<button type="button" class="pm-btn pm-petit" data-a="garder">${retrait.non ? 'Fermer' : 'Annuler'}</button></span>`
        : `<button type="button" class="pm-btn pm-petit${lib ? '' : ' pm-leger'}" data-x="${k}" aria-label="${esc(aria)}" title="${esc(aria)}">${lib || '×'}</button>`;
    const caractere = (k, v, nom) => choix(k, v ? 'oui' : 'non', [['non', 'obligatoire'], ['oui', 'optionnel']], `Obligatoire ou optionnel, ${nom}`);
    const total = (t, but) => Math.abs(t - but) < 0.01 ? `<span class="mq-ok">✓ ${nbr(t)}</span>` : `<span class="mq-ko">⛔ ${nbr(t)} / ${but}</span>`;
    const numUE = (u, k) => u.libelle.split(' ')[0] || String(k + 1);

    const pasUE = (e, s) => `<div class="mq-defile"><table class="mq-table"><thead><tr><th scope="col">UE</th><th scope="col">Code Apogée</th><th scope="col">Caractère</th><th scope="col" class="mq-d">ECTS</th><th scope="col"><span class="pm-sr">Retirer</span></th></tr></thead><tbody>
        ${s.ues.map((u, k) => { const o = `ue-${u.id}`; return `<tr><td>${champ(`${o}:libelle`, u.libelle, 'mq-l', `Libellé de l'UE ${k + 1}`, ' maxlength="120"')}</td><td>${champ(`${o}:code`, u.code, 'mq-c', `Code, ${u.libelle}`, ' maxlength="20"')}</td><td>${caractere(`${o}:opt`, u.opt, u.libelle)}</td><td class="mq-d">${num(`${o}:ects`, u.ects, `ECTS, ${u.libelle}`)}</td><td>${suppr(o, `Retirer ${u.libelle || 'cette UE'}`)}</td></tr>`; }).join('') || '<tr><td colspan="5" class="pm-discret">Aucune UE pour ce semestre.</td></tr>'}
        </tbody><tfoot><tr><th scope="row" colspan="3">Total</th><td class="mq-d">${total(s.ects, 30)}</td><td></td></tr></tfoot></table></div>${lecture ? '' : '<button type="button" class="pm-btn" data-ajout="ue">+ Ajouter une UE</button>'}`;

    function pasModules(e, s) {
        const natures = [...new Set(s.modules.map((m) => m.nature))], l = s.modules.filter((m) => !nature || m.nature === nature);
        return `${natures.length > 1 ? `<div class="mq-tete"><label class="mq-filtre">Nature <select id="filtre-nature">${PL.opt(natures, nature, 'toutes')}</select></label>${nature ? `<span class="pm-discret">${l.length} sur ${pl(s.modules.length, 'module', 'modules')}</span>` : ''}</div>` : ''}
        <div class="mq-defile"><table class="mq-table mq-modules"><thead><tr><th scope="col">Numéro</th><th scope="col">Libellé</th><th scope="col">Nature</th><th scope="col">Code Apogée</th><th scope="col">Caractère</th><th scope="col"><abbr title="Le cours compte pour l'obligation légale d'enseignement TEDS">TEDS</abbr></th><th scope="col">Section CNU</th><th scope="col">Évaluation</th><th scope="col">Enseignement</th><th scope="col">Commentaire</th><th scope="col"><span class="pm-sr">Retirer</span></th></tr></thead><tbody>
        ${l.map((m) => { const o = `ele-${m.id}`, n = m.num || 'module sans numéro'; return `<tr><td>${champ(`${o}:numero`, m.num, 'mq-num', `Numéro, ${m.nom || 'nouveau module'}`, ` maxlength="40" placeholder="R${s.s}.…"`)}</td><td>${champ(`${o}:libelle`, m.nom, 'mq-l', `Libellé, ${n}`, ` maxlength="120" title="${esc(m.nom)}"`)}</td><td>${choix(`${o}:nature`, m.nature, L.natures, `Nature, ${n}`)}</td><td>${champ(`${o}:codeApogee`, m.code, 'mq-c', `Code Apogée, ${n}`, ' maxlength="20"')}</td><td>${caractere(`${o}:opt`, m.opt, n)}</td><td class="mq-teds"><label><input type="checkbox" data-k="${o}:teds" data-avant="${m.teds ? 'oui' : 'non'}"${m.teds ? ' checked' : ''}${ro()}><span class="pm-sr">Compte pour l'obligation TEDS, ${esc(n)}</span></label></td>
        <td><select data-k="${o}:sectionCnu" data-avant="${m.cnu}" aria-label="Section CNU, ${esc(n)}"${ro()}>${PL.opt(L.cnu.map(([k, v]) => [k, `${k} ${v}`]), m.cnu, 'à choisir')}</select></td><td>${choix(`${o}:evaluation`, m.eval, L.evaluations, `Évaluation, ${n}`)}</td><td>${choix(`${o}:typeEnseignement`, m.type, L.enseignements, `Type d'enseignement, ${n}`)}</td>
        <td>${champ(`${o}:commentaire`, m.com, 'mq-com', `Commentaire, ${n}`, ` maxlength="255" title="${esc(m.com)}"`)}</td><td>${suppr(o, `Retirer ${n}`)}</td></tr>${question?.id === m.id ? `<tr><td colspan="11">${formNumero()}</td></tr>` : ''}`; }).join('') || '<tr><td colspan="11" class="pm-discret">Aucun module pour ce semestre.</td></tr>'}
        </tbody></table></div>${lecture ? '' : '<button type="button" class="pm-btn" data-ajout="module">+ Ajouter un module</button>'}
        <h3>Hors UE${N}: encadrement pédagogique (heures de projet) et suivis</h3><div class="mq-defile"><table class="mq-table"><thead><tr><th scope="col">Libellé</th><th scope="col">Calcul</th><th scope="col" class="mq-d">Heures</th><th scope="col" class="mq-d">HeTD</th><th scope="col"><span class="pm-sr">Retirer</span></th></tr></thead><tbody>
        ${s.suivis.map((x) => { const o = `ele-${x.id}`; return `<tr><td>${champ(`${o}:libelle`, x.nom, 'mq-l', 'Libellé', ' maxlength="120"')}</td><td>${choix(`${o}:mode`, x.mode, MODES, `Calcul, ${x.nom}`)}</td><td class="mq-d">${num(`${o}:heures.suivi`, x.h, `Heures, ${x.nom}`)}</td><td class="mq-d">${nbr(x.hetd)}${x.mode === 'etudiant' ? ` <span class="pm-discret">× ${e.prevision || 0} étudiants</span>` : ''}</td><td>${suppr(o, `Retirer ${x.nom || 'ce suivi'}`)}</td></tr>`; }).join('') || '<tr><td colspan="5" class="pm-discret">Aucun.</td></tr>'}
        </tbody></table></div>${lecture ? '' : '<button type="button" class="pm-btn" data-ajout="suivi">+ Ajouter un suivi</button>'}`;
    }
    // un nouveau numéro pour un module que d'autres étapes suivent : partout, ou seulement ici
    const formNumero = () => `<div class="mq-form" role="group" id="f-num" aria-label="Nouveau numéro"><span>${esp(question.t)} Donner le numéro ${esc(question.v)}${N}:</span><button type="button" class="pm-btn" data-portee="partout">à toutes ces étapes</button><button type="button" class="pm-btn" data-portee="ici">${question.groupe ? 'aux étapes qui le partagent avec celle-ci' : 'à cette étape seulement'}</button><button type="button" class="pm-btn" data-portee="">Annuler</button></div>`;

    const vides = (e) => `<p class="mq-info">Ce semestre n'a pas encore de module. <button type="button" class="pm-lien" data-e="${e.id}" data-p="modules">${lecture ? 'Voir' : 'Saisir'} les modules</button></p>`;
    const pasCoef = (e, s) => !s.modules.length ? vides(e) : `<div class="mq-defile mq-fige"><table class="mq-table mq-mat"><thead><tr><th scope="col">Module</th>${s.ues.map((u, k) => `<th scope="col" title="${esc(u.libelle)}"><span class="mq-uen">UE ${esc(numUE(u, k))}</span><span class="mq-uel">${esc(u.libelle.split(' ').slice(1).join(' '))}</span></th>`).join('')}</tr></thead><tbody>
        ${s.modules.map((m) => `<tr><th scope="row"><span class="mq-code">${esc(m.num)}</span> ${esc(m.nom)}</th>${s.ues.map((u, k) => `<td>${num(`ele-${m.id}:coef.${u.id}`, m.coef[u.id], `Coefficient, ${m.num}, UE ${numUE(u, k)}`)}</td>`).join('')}</tr>`).join('')}
        </tbody><tfoot><tr><th scope="row">Total</th>${s.ues.map((u) => `<td class="mq-d">${total(u.total, 100)}</td>`).join('')}</tr></tfoot></table></div>`;

    // ---------- heures et partage ----------
    function pasHeures(e, s) {
        if (!s.modules.length) return vides(e);
        const lignes = s.modules.map((m) => {
            const o = `ele-${m.id}`, p = m.partage;
            const cases = TYPES.map((t) => { const x = m.types[t];
                return x.porte ? `<td class="mq-porte mq-d mq-type" title="Heures saisies dans ${esc(nomE(x.porte))}">${nbr(x.h)}</td><td class="mq-porte" title="Portées par ${esc(nomE(x.porte))}"><span aria-hidden="true">→ ${esc(parId(x.porte)?.parcours || nomE(x.porte))}</span><span class="pm-sr">portées par ${esc(nomE(x.porte))}</span></td>`
                    : `<td class="mq-d mq-type">${num(`${o}:heures.${t}`, x.h, `Heures de ${t}, ${m.num}`)}</td><td class="mq-g mq-d">${champ(`${o}:groupes.${t}`, x.g ?? '', x.g !== null ? 'mq-n mq-propre' : 'mq-n', `Groupes de ${t}, ${m.num} (vide : ${e.groupes[t] ?? 0}, comme l'étape)`, ` inputmode="numeric" autocomplete="off" placeholder="${e.groupes[t] ?? 0}"`)}</td>`; }).join('');
            const autres = p && p.avec.filter((x) => x !== e.id).map(courtE).join(', '), types = p && p.types.join(' et '), pluriel = p && p.types.length > 1 ? 's' : '';
            const lib = !p ? 'propre à cette étape' : p.porte === e.id ? `${types} porté${pluriel} ici, aussi pour ${autres}` : `${types} porté${pluriel} par ${courtE(p.porte)}`;
            const sel = m.voisines.length && !lecture ? `<button type="button" class="pm-lien" data-part="${m.id}" aria-expanded="${ouvert === `p${m.id}`}" aria-label="${esc(`Partage, ${m.num} : ${lib}`)}" data-k="${o}:partage">${esc(lib)}</button>` : `<span class="pm-discret">${esc(lib)}</span>`;
            const ailleurs = p && p.porte !== e.id && !m.hetd ? `<span class="mq-ailleurs">compté dans ${esc(courtE(p.porte))}</span>` : '';
            return `<tr><th scope="row"><span class="mq-code">${esc(m.num)}</span> ${esc(m.nom)}</th>${cases}<td class="mq-d mq-type">${num(`${o}:heures.perso`, m.perso, `Heures de travail personnel, ${m.num}`)}</td><td class="mq-type">${sel}</td><td class="mq-d">${nbr(m.hetd)}${ailleurs}</td></tr>${ouvert === `p${m.id}` ? `<tr><td colspan="10">${formModule(e, m)}</td></tr>` : ''}`;
        }).join('');
        return `<div class="mq-groupes"><strong>Groupes de l'étape</strong> ${TYPES.map((t) => `<label>${t} ${num(`etp-${e.id}:groupes.${t}`, e.groupes[t], `Groupes de ${t} de l'étape`)}</label>`).join('')}
            ${s.soeurs.length && !lecture ? '<button type="button" class="pm-btn" data-a="partager">Partager d\'après les numéros…</button>' : ''}</div>${ouvert === 'partager' ? formPartage(e, s) : ''}
            <div class="mq-defile mq-fige"><table class="mq-table mq-heures"><thead><tr><th scope="col" rowspan="2">Module</th>${TYPES.map((t) => `<th scope="colgroup" colspan="2">${t}</th>`).join('')}<th scope="col" rowspan="2" class="mq-d mq-type" title="Pour mémoire : ne figure pas dans le fichier de l'université">Travail<br>personnel</th><th scope="col" rowspan="2">Partage entre étapes</th><th scope="col" rowspan="2" class="mq-d">HeTD</th></tr><tr>${TYPES.map(() => '<th scope="col" class="mq-d">heures</th><th scope="col" class="mq-d">groupes</th>').join('')}</tr></thead><tbody>${lignes}</tbody>
            <tfoot><tr><th scope="row" colspan="9">Total du semestre, hors UE compris</th><td class="mq-d"><strong>${nbr(s.hetd)}</strong></td></tr></tfoot></table></div>`;
    }
    // types communs, étapes qui suivent, étape qui porte
    const casesTypes = (types) => `<fieldset class="mq-ligne"><legend>Types communs</legend>${TYPES.map((t) => `<label><input type="checkbox" name="type" value="${t}"${types.includes(t) ? ' checked' : ''}> ${t}</label>`).join('')}</fieldset>`;
    const choixPorte = (l, porte) => `<label>Porté par <select name="porte">${l.map((x) => `<option value="${x}"${x === porte ? ' selected' : ''}>${esc(nomE(x))}</option>`).join('')}</select></label>`;
    // un même numéro peut avoir plusieurs partages (initial, alternance), mais une étape n'en suit qu'un : cocher une étape d'un autre partage l'en retire
    function formModule(e, m) {
        const p = m.partage || m.partages.find((q) => m.proposer.some((x) => q.avec.includes(x))), libre = m.voisines.find((x) => !m.partages.some((q) => q.avec.includes(x)));
        const avec = p ? p.avec : m.proposer.length ? m.proposer : libre ? [libre] : [];
        const ailleurs = (x) => { const q = m.partages.find((y) => y.avec.includes(x)); return q && q.avec.join() !== p?.avec.join() ? ` <span class="pm-discret">(partagé avec ${esc(q.avec.filter((y) => y !== x).map(courtE).join(', '))})</span>` : ''; };
        return `<form class="mq-form" id="f-mod" data-m="${m.id}" data-empreinte="${m.empreinte}" autocomplete="off" aria-label="${esc(`Partage de ${m.num}`)}">${casesTypes(p ? p.types : ['CM'])}
            <fieldset class="mq-ligne"><legend>Suivi aussi par</legend>${m.voisines.map((x) => `<label><input type="checkbox" name="avec" value="${x}"${avec.includes(x) ? ' checked' : ''}> <span>${esc(nomE(x))}${ailleurs(x)}</span></label>`).join('')}</fieldset>
            ${choixPorte([e.id, ...m.voisines], p ? p.porte : e.id)}<label>Code Apogée commun <input name="commun" size="12" maxlength="20" placeholder="facultatif" value="${esc(p ? p.code : m.commun)}"></label><button type="submit" class="pm-btn pm-principal">Valider</button>${m.partage ? '<button type="button" class="pm-btn" data-partage="separer">Ne plus partager</button>' : m.proposer.length ? '<button type="button" class="pm-btn" data-partage="garder_separe">Garder séparé</button>' : ''}<button type="button" class="pm-btn" data-a="annuler">Annuler</button><span class="mq-err" role="alert"></span></form>`;
    }
    // proposition d'après les numéros : deux numéros de parcours ou aucun
    function formPartage(e, s) {
        const l = s.modules.filter((m) => m.proposer.length && !m.partages.some((p) => p.avec.some((x) => m.proposer.includes(x)))), avec = [...new Set(l.flatMap((m) => m.proposer))], noms = (x) => x.map(nomE).join(', ');
        if (!l.length) return `<div class="mq-form" role="group"><span>Rien à proposer${N}: les modules communs sont déjà partagés, ou ne sont pas encore saisis dans ${esc(noms(s.soeurs))}.</span><button type="button" class="pm-btn" data-a="annuler">Fermer</button></div>`;
        return `<form class="mq-form" id="f-part"><fieldset><legend>D'après leur numéro (deux parcours, ou aucun), ces modules sont communs avec ${esc(noms(avec))}</legend>${l.map((m) => `<label><input type="checkbox" name="m" value="ele-${m.id}" checked> ${esc(m.num)} ${esc(m.nom)}</label>`).join('')}</fieldset>
            ${casesTypes(['CM'])}${choixPorte([e.id, ...avec], e.id)}<button type="submit" class="pm-btn pm-principal">Partager</button><button type="button" class="pm-btn" data-a="annuler">Annuler</button><span class="mq-err" role="alert"></span></form>`;
    }

    // ---------- vérifier ----------
    function vueVerifier() {
        const tous = (e) => e.controles.filter((x) => ['ue', 'modules'].includes(x.pas) || x.texte !== VIDE), c = E().flatMap(tous), b = compte(c).filter(([n]) => n !== 'attention'), pret = !b.length && E().length, fini = (e) => !tous(e).length;
        const ligne = (e, s, k, l) => { const x = tous(e).filter((y) => y.semestre === s.s && y.pas === k); if (!x.length) return ''; const v = etatPas(e, k, s);
            return `<li><span class="mq-ico ${v.c}" aria-hidden="true">${v.i}</span> <button type="button" class="pm-lien" data-e="${e.id}" data-p="${k}" data-sem="${e.semestres.indexOf(s)}" data-f="${esc(x[0].cle || '')}">Semestre ${s.s}, ${l}</button>${N}: ${compte(x).map(([n]) => { const z = x.filter((y) => y.niveau === n); return `${n === 'remplir' && x[0].texte !== VIDE ? 'à remplir, ' : ''}${esp(z.slice(0, 3).map((y) => y.texte).join(' ; '))}${z.length > 3 ? ` et ${z.length - 3} de plus` : ''}`; }).join(`${N}; `)}</li>`; };
        const teds = (e) => { const l = e.semestres.flatMap((x) => x.modules.filter((m) => m.teds).map((m) => m.num)); return `<p class="pm-discret">Cours TEDS${N}: ${esc(l.join(', ')) || 'aucun'}</p>`; };
        const lignes = (e) => e.semestres.map((s) => PAS.filter(([k]) => s.modules.length || ['ue', 'modules'].includes(k)).map(([k, l]) => ligne(e, s, k, l)).join('')).join('');
        const g = D.excel.maquette_generer, etat = pret ? pastille({c: 'succes', i: '✓', t: 'prêt'}) : `${b.map(([n, k]) => pastille({c: NIV[n][2], i: NIV[n][1], t: `${k} ${NIV[n][0]}`})).join(' ')} avant le fichier définitif.`;
        const generer = g ? `${pret ? `<a class="pm-btn pm-principal" href="${esc(g)}">Générer le fichier Excel de l'université</a>` : '<button type="button" class="pm-btn pm-principal" disabled aria-describedby="gen-raison">Générer le fichier Excel de l\'université</button>'}<span id="gen-raison">${etat}</span>${pret ? '' : `<a class="pm-btn" href="${esc(g)}?brouillon=1">Générer un brouillon quand même</a>`}` : `<span id="gen-raison">${etat}</span>`;
        return `<section class="mq-carte"><div class="mq-tete"><h2>${VERIFIER}</h2><span class="pm-discret">Le fichier a un onglet par étape${N}; chaque module y est répété dans les UE où il compte, avec ses heures une seule fois.</span></div>
            <div class="mq-gen">${E().length ? generer : 'Aucune étape pour l\'instant.'}</div>
            <ul class="mq-verif">${[...E().filter((e) => !fini(e)), ...E().filter(fini)].map((e) => `<li><h3>${esc(e.nom)} ${fini(e) ? pastille({c: 'succes', i: '✓', t: 'complet'}) : ''}</h3>${fini(e) ? '' : `<ul class="mq-alertes">${lignes(e)}</ul>`}${teds(e)}</li>`).join('')}</ul></section>`;
    }

    // ---------- dessin ----------
    // une saisie en cours n'est jamais perdue : sa valeur, son curseur et la valeur d'avant sont remis dans la nouvelle case
    const enCours = () => { const a = document.activeElement; return a?.matches?.('#contenu input[type=text][data-k]') && a.value !== a.dataset.avant ? {k: a.dataset.k, v: a.value, avant: a.dataset.avant, d: a.selectionStart, f: a.selectionEnd} : null; };
    let dessin = false;
    function dessiner() {
        const saisie = enCours(), actif = document.activeElement?.dataset?.k, titre = document.activeElement === $('titre'), def = document.querySelector('.mq-fige'), pos = def && [def.scrollTop, def.scrollLeft], y = scrollY;
        if (vue === 'etape' && !etapeC()) { vue = 'etapes'; ouvert = null; info = 'Cette étape vient d\'être retirée par quelqu\'un d\'autre.'; adresse(false); }
        const e = vue === 'etape' && etapeC();
        $('fil').innerHTML = `<a href="${esc(D.urls.liste)}">Maquettes</a> <span aria-hidden="true">›</span> ${vue === 'etapes' ? `<span aria-current="page">${esc(M.nom)}</span>` : `<button type="button" class="pm-lien" data-a="etapes">${esc(M.nom)}</button> <span aria-hidden="true">›</span> <span aria-current="page">${e ? esc(e.nom) : VERIFIER}</span>`}`;
        $('titre').textContent = e ? e.nom : `Maquette ${M.nom}`;
        PL.lecture(lecture, D.close ? 'l\'année de travail est close.' : 'vous n\'avez pas la modification sur cette formation.');
        $('actions').innerHTML = `${vue === 'etapes' && E().length && !lecture ? excel('maquette_importer', M.id, 'Importer…') : ''}${e ? boutonsExcel(e, '') : ''}${vue !== 'verifier' && E().length ? `<button type="button" class="pm-btn" data-a="verifier">${VERIFIER}</button>` : ''}`;
        $('defaire').hidden = !defait && !info; $('defaire').innerHTML = defait ? `${esp(defait)} <button type="button" class="pm-btn pm-petit" data-a="defaire">Annuler</button>` : info ? esp(info) : '';
        dessin = true; $('contenu').innerHTML = ({etapes: vueEtapes, etape: vueEtape, verifier: vueVerifier})[vue](); dessin = false;
        const nd = document.querySelector('.mq-fige'); if (pos && nd) [nd.scrollTop, nd.scrollLeft] = pos;
        for (const [k, v] of enVol) { const c = caseDe(k); if (c && k !== saisie?.k) { poserValeur(c, v); c.dataset.avant = v; } }
        for (const [k, x] of refus) { const c = caseDe(k); if (c && k !== saisie?.k) { poserValeur(c, x.valeur); c.classList.add('mq-attente'); } }
        if (actif) {
            const c = caseDe(actif); c?.focus({preventScroll: true});
            if (saisie && c) { c.value = saisie.v; c.dataset.avant = saisie.avant; c.setSelectionRange(saisie.d, saisie.f); } else if (c?.matches('input[type=text]')) c.select();
        } else if (titre) $('titre').focus({preventScroll: true});
        scrollTo(0, y); dessinerRefus();
    }
    const caseDe = (k) => document.querySelector(`#contenu [data-k="${CSS.escape(k)}"]`);
    const valeurDe = (c) => c.type === 'checkbox' ? (c.checked ? 'oui' : 'non') : c.value.trim(), poserValeur = (c, v) => { if (c.type === 'checkbox') c.checked = v === 'oui'; else c.value = v; };

    // ---------- envoyer : un enregistrement à la fois, dans l'ordre ----------
    let file = Promise.resolve(), attente = 0, minuterie = null, mienne = false;
    // valeurs pas enregistrées : changées par quelqu'un d'autre entre-temps, ou serveur injoignable ; à la personne de choisir
    const refus = new Map();
    // valeurs parties, dont on attend la réponse : montrées telles quelles si l'écran est redessiné entre-temps
    const enVol = new Map();
    const connues = () => Object.fromEntries(E().map((e) => [e.id, e.v]));
    // les étapes inchangées ne reviennent que par leur version : on garde celles qu'on a
    function recevoir(n) { const avant = new Map(E().map((e) => [e.id, e])); M = {...n, etapes: n.etapes.map((e) => e.semestres ? e : avant.get(e.id))}; }
    function envoyer(url, corps) {
        attente++;
        const suite = file.then(() => PL.envoyer(D.urls[url], {...corps, connues: connues()}, D.jeton)).then((r) => { if (r.etat) recevoir(r.etat); return r; }).finally(() => { attente--; });
        file = suite.catch(() => {});
        return suite;
    }
    let enfonce = false;
    addEventListener('pointerdown', () => { enfonce = true; }, true); ['pointerup', 'pointercancel'].forEach((x) => addEventListener(x, () => { enfonce = false; }, true));
    // une saisie validée par un clic ailleurs : attendre la fin du clic avant de redessiner, sinon il se perd ; une liste ouverte ou un formulaire commencé aussi
    const occupe = () => enfonce || document.querySelector('form.mq-form, #f-num') || (!mienne && document.activeElement?.matches?.('#contenu select'));
    function redessiner(cEstMoi = false) {
        mienne = mienne || cEstMoi; clearTimeout(minuterie);
        if (occupe()) minuterie = setTimeout(redessiner, 120); else { mienne = false; dessiner(); }
    }

    const annoncer = (t) => { $('annonce').textContent = ''; $('annonce').textContent = nb(t); };
    const LIBS = {numero: 'numéro', libelle: 'libellé', codeApogee: 'code Apogée', code: 'code', ects: 'ECTS', prevision: 'effectif', sectionCnu: 'section CNU', opt: 'caractère', teds: 'TEDS', nature: 'nature', evaluation: 'évaluation', typeEnseignement: 'enseignement', commentaire: 'commentaire', mode: 'calcul'};
    async function enregistrer(k, valeur, avant, portee = '') {
        const [cle, ...reste] = k.split(':'), ch = reste.join(':'), c0 = caseDe(k), aria = c0?.getAttribute('aria-label') || c0?.closest('label')?.innerText.trim() || LIBS[ch] || ch;
        refus.delete(k); $('msg').textContent = '';
        if (c0) { if (valeurDe(c0) === avant) poserValeur(c0, valeur); c0.dataset.avant = valeur; } // sert de valeur d'avant si on change encore la case avant la réponse
        enVol.set(k, valeur);
        const r = await envoyer('champ', {cle, champ: ch, avant, valeur, ...(portee ? {portee} : {})});
        if (enVol.get(k) === valeur) enVol.delete(k);
        if (r.ok) {
            defait = null; info = r.message || '';
            const e = vue === 'etape' && etapeC(), s = e && semC(), u = s && ch.startsWith('coef.') && s.ues.find((x) => String(x.id) === ch.slice(5));
            redessiner(true);
            annoncer(u ? `UE ${numUE(u, 0)} : ${nbr(u.total)} sur 100` : s && ch === 'ects' ? `${nbr(s.ects)} ECTS sur 30` : r.message || '');
            return;
        }
        const c = caseDe(k); if (c && c.dataset.avant === valeur) c.dataset.avant = avant;
        if (r.choix === 'portee') { question = {id: Number(cle.slice(4)), t: r.erreur, v: valeur, avant, groupe: r.groupe}; dessiner(); document.querySelector('#f-num button')?.focus(); return; }
        if (r.statut === 409 && r.actuel !== undefined) refus.set(k, {valeur, avant: r.actuel, t: `${aria} : ${r.erreur}`, actuel: r.actuelNom});
        else if (!r.statut) refus.set(k, {valeur, avant, t: `${aria} : le serveur ne répond pas, « ${valeur || 'vide'} » n'est pas enregistré.`});
        else { // refusé : la valeur précédente est gardée
            if (c && document.activeElement === c && valeurDe(c) !== valeur) { /* déjà en train de retaper */ } else if (c) poserValeur(c, avant);
            redessiner(true); $('msg').textContent = nb(`${r.erreur} Valeur précédente gardée.`); if (r.statut === 404) rafraichir(); return;
        }
        redessiner(true); dessinerRefus(); if (r.statut) rafraichir();
    }
    function dessinerRefus() {
        $('conflits').innerHTML = [...refus].map(([k, x]) => `<div class="pm-bandeau attention mq-conflit"><span>⚠ ${esp(x.t)}${x.actuel !== undefined ? ` ${esp(`Valeur enregistrée : « ${nbr(x.actuel) || 'vide'} ».`)}` : ''}</span>${x.actuel !== undefined ? `<button type="button" class="pm-btn pm-petit" data-mienne="${esc(k)}">Garder la mienne (${esc(x.valeur) || 'vide'})</button><button type="button" class="pm-btn pm-petit" data-sienne="${esc(k)}">Prendre l'autre</button>` : `<button type="button" class="pm-btn pm-petit" data-mienne="${esc(k)}">Renvoyer</button><button type="button" class="pm-btn pm-petit" data-sienne="${esc(k)}">Abandonner</button>`}</div>`).join('');
    }
    // une action (ajouter, retirer, partager…) : la réponse dit quoi montrer ensuite
    async function agir(action, corps, {erreur, apres} = {}) {
        $('msg').textContent = '';
        const r = await envoyer('action', {action, ...corps});
        if (!r.ok) { if (erreur) erreur(r); else { dessiner(); $('msg').textContent = nb(r.erreur + (r.actuelNom ? ` Enregistré : ${r.actuelNom}.` : '')); } return r; }
        defait = r.defaire ? r.message : null; info = r.defaire ? '' : r.message || '';
        if (apres) apres(r);
        dessiner(); if (r.focus) viser(r.focus);
        annoncer(r.message || '');
        return r;
    }

    // ---------- rafraîchissement : ce que les autres ont saisi ----------
    async function rafraichir() {
        if (document.hidden || attente) return;
        try {
            const r = await fetch(D.urls.etat, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': D.jeton}, body: JSON.stringify({v: M.v, connues: connues()})});
            if (!r.ok || attente) return; // une saisie est partie pendant ce temps : sa réponse sera plus fraîche
            const d = await r.json(); let change = d.lecture !== lecture; lecture = d.lecture;
            if (d.etat && !attente) { change = change || JSON.stringify([d.etat.nom, d.etat.parcours, d.etat.etapes.map((e) => [e.id, e.v])]) !== JSON.stringify([M.nom, M.parcours, E().map((e) => [e.id, e.v])]); recevoir(d.etat); }
            if (change) redessiner();
        } catch (e) { /* coupure : la prochaine fois */ }
    }
    setInterval(rafraichir, RAFRAICHIR_MS);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) rafraichir(); });

    // ---------- actions ----------
    const ACTIONS = {
        etapes: () => aller('etapes'), verifier: () => aller('verifier'),
        ajout: () => { ouvert = 'ajout'; dessiner(); document.querySelector('#f-etape select, #f-etape input').focus(); },
        annuler: () => { const o = ouvert; fermer(); document.querySelector(o?.[0] === 'p' && o !== 'partager' ? `[data-part="${o.slice(1)}"]` : o?.[0] === 'm' ? `[data-mod="${o.slice(1)}"]` : `[data-a="${o}"]`)?.focus(); },
        partager: () => { ouvert = 'partager'; dessiner(); document.querySelector('.mq-form input, .mq-form button').focus(); },
        detail: () => { detail = !detail; dessiner(); document.querySelector('[data-a="detail"]').focus(); },
        garder: () => { const k = retrait.k; retrait = null; dessiner(); document.querySelector(`[data-x="${k}"]`)?.focus(); },
        defaire: () => agir('defaire', {}, {apres: () => $('titre').focus()}),
    };
    function fermer() { ouvert = null; retrait = null; dessiner(); }
    async function retirer(k, confirme) {
        const r = await agir('retirer', {cle: k, confirme}, {erreur: (x) => { retrait = {k, non: true, t: x.erreur}; if (x.statut === 404) retrait = null; dessiner(); if (!retrait) $('msg').textContent = nb(x.erreur); document.querySelector('[data-a="garder"]')?.focus(); }, apres: (x) => { if (x.confirmer) retrait = {k, t: x.confirmer}; else { retrait = null; if (k.startsWith('etp-')) ouvert = null; } }});
        if (r.ok) document.querySelector(r.confirmer ? '[data-a="garder"]' : '[data-a="defaire"]')?.focus();
    }
    const erreurForm = (id) => (r) => { const z = document.querySelector(`#${id} .mq-err`); if (z) z.textContent = nb(r.erreur + (r.actuelNom ? ` Enregistré : ${r.actuelNom}. Annulez pour voir l'état actuel.` : '')); };

    $('contenu').addEventListener('focusin', (ev) => { if (ev.target.matches('table input[type=text]')) ev.target.select(); });
    $('mq').addEventListener('click', (ev) => {
        const b = ev.target.closest('button'); if (!b || b.disabled || b.type === 'submit') return;
        const d = b.dataset, s = vue === 'etape' ? semC()?.s : null, etp = `etp-${eid}`;
        if (d.a) ACTIONS[d.a]();
        else if (d.part) { const o = `p${d.part}`; ouvert = ouvert === o ? null : o; dessiner(); (document.querySelector('#f-mod input') || document.querySelector(`[data-part="${d.part}"]`)).focus(); }
        else if (d.e) { const f = d.f; aller('etape', {e: d.e, pas: d.p, ...(d.sem !== undefined ? {sem: Number(d.sem)} : Number(d.e) === eid ? {} : {sem: 0})}, f); }
        else if (d.copie) { const [a, c] = d.copie.split('|'); agir('copier', {cle: `etp-${a}`, source: `etp-${c}`}, {apres: () => setTimeout(() => document.querySelector(`[data-e="${a}"]`)?.focus())}); }
        else if (d.mod) { const o = `m${d.mod}`; ouvert = ouvert === o ? null : o; retrait = null; dessiner(); (document.querySelector('#f-etape select, #f-etape input') || document.querySelector(`[data-mod="${d.mod}"]`)).focus(); }
        else if (d.f) viser(d.f);
        else if (d.ajout) { nature = ''; b.disabled = true; agir(d.ajout, {cle: etp, semestre: s}); }
        else if (d.x) retirer(d.x, false);
        else if (d.oui) retirer(d.oui, true);
        else if (d.portee !== undefined) { const q = question; question = null; dessiner(); if (d.portee) enregistrer(`ele-${q.id}:numero`, q.v, q.avant, d.portee); viser(`ele-${q.id}:numero`); }
        else if (d.partage) { const f = b.closest('form'); agir(d.partage, {cle: `ele-${f.dataset.m}`, empreinte: f.dataset.empreinte}, {erreur: erreurForm('f-mod'), apres: () => { ouvert = null; setTimeout(() => document.querySelector(`[data-part="${f.dataset.m}"]`)?.focus()); }}); }
        else if (d.mienne) { const x = refus.get(d.mienne); enregistrer(d.mienne, x.valeur, x.avant); dessinerRefus(); }
        else if (d.sienne) { const k = d.sienne; refus.delete(k); dessiner(); caseDe(k)?.focus(); rafraichir(); }
    });
    $('contenu').addEventListener('change', (ev) => {
        const t = ev.target;
        if (t.matches('#f-etape [name=modalite]')) document.querySelectorAll('#f-etape [name=voie]').forEach((c) => { c.checked = voies(t.value).includes(c.value); }); // la modalité propose les voies d'accès
        if (t.id === 'filtre-nature') { nature = t.value; dessiner(); $('filtre-nature')?.focus(); }
        valider(t);
    });
    // une case remise en place par un rafraîchissement ne signale pas toujours son changement : on vérifie aussi en la quittant ; retirer la case
    // où l'on tape, pour redessiner, n'est pas la quitter (« dessin »)
    $('contenu').addEventListener('focusout', (ev) => { if (ev.target.matches('input[type=text]')) valider(ev.target); });
    function valider(t) {
        if (dessin || !t.dataset.k || refus.get(t.dataset.k)?.valeur === valeurDe(t)) return;
        const k = t.dataset.k, v = valeurDe(t), avant = t.dataset.avant; if (v === avant) { t.value = avant; return; }
        // un texte qui n'est pas un nombre est refusé, la valeur précédente est gardée
        const entier = /:(prevision|groupes\..+)$/.test(k);
        if (/:(prevision|groupes\..+|ects|coef\..+|heures\..+)$/.test(k) && !(entier ? /^\d*$/ : /^(\d+([.,]\d+)?)?$/).test(v)) { t.value = avant; if (document.activeElement === t) t.select(); $('msg').textContent = `«${N}${v}${N}» refusé${N}: il faut un nombre${entier ? ' entier' : ''}. Valeur précédente gardée.`; return; }
        enregistrer(k, v, avant);
    }
    // Entrée, flèches haut et bas : même colonne, ligne suivante ou précédente ; Échap rétablit la valeur
    const colonne = (x) => x.dataset.k.replace(/^[^:]+/, '');
    $('contenu').addEventListener('keydown', (ev) => {
        const t = ev.target;
        if (ev.key === 'Escape') {
            if (t.matches('input[type=text][data-k]')) { t.value = t.dataset.avant; t.select(); } else if (t.closest('.mq-form') && ouvert) ACTIONS.annuler();
            return;
        }
        if (!t.matches('input[type=text][data-k]') || !['Enter', 'ArrowDown', 'ArrowUp'].includes(ev.key)) return;
        ev.preventDefault();
        const l = t.closest('table') ? [...t.closest('tbody').querySelectorAll('input[type=text][data-k]')].filter((x) => colonne(x) === colonne(t)) : [t], c = l[l.indexOf(t) + (ev.key === 'ArrowUp' ? -1 : 1)];
        if (c) { c.focus(); c.select(); } else { t.blur(); t.focus(); }
    });
    $('contenu').addEventListener('submit', (ev) => {
        ev.preventDefault(); const f = ev.target, d = new FormData(f), err = (t) => { f.querySelector('.mq-err').textContent = t; }, bouton = f.querySelector('[type=submit]');
        if (bouton.disabled) return;
        const libre = (fn) => (r) => { bouton.disabled = false; fn(r); };
        if (f.id === 'f-etape') {
            const x = parId(f.dataset.id), sems = d.get('semestres')?.split(',').map(Number), nom = D.but ? (x ? x.base : ANNEES.find(([k]) => k === d.get('semestres'))[1]) : d.get('nom');
            if (!d.getAll('voie').length) return err('Cochez au moins une voie d\'accès.');
            const v = {nom, parcours: d.get('parcours'), modalite: d.get('modalite'), code: d.get('code'), voies: d.getAll('voie')};
            bouton.disabled = true;
            if (x) agir('modifier_etape', {cle: `etp-${x.id}`, ...v, avant: lu}, {erreur: libre(erreurForm('f-etape')), apres: () => { ouvert = null; setTimeout(() => document.querySelector(`[data-mod="${x.id}"]`)?.focus()); }});
            else agir('etape', {...v, semestres: sems, effectif: d.get('effectif')}, {erreur: libre(erreurForm('f-etape')), apres: (r) => { ouvert = null; setTimeout(() => document.querySelector(`[data-e="${r.etape}"]`)?.focus()); }});
            return;
        }
        const types = d.getAll('type'), porte = d.get('porte');
        if (!types.length) return err('Cochez au moins un type commun.');
        if (f.id === 'f-mod') {
            const avec = d.getAll('avec');
            if (!avec.length) return err('Cochez au moins une autre étape.');
            if (![String(eid), ...avec].includes(porte)) return err('L\'étape qui porte doit suivre le module.');
            bouton.disabled = true;
            agir('partager', {cle: `ele-${f.dataset.m}`, avec, types, porte, code: d.get('commun'), empreinte: f.dataset.empreinte}, {erreur: libre(erreurForm('f-mod')), apres: () => { ouvert = null; setTimeout(() => document.querySelector(`[data-part="${f.dataset.m}"]`)?.focus()); }});
        } else if (f.id === 'f-part') {
            if (!d.getAll('m').length) return err('Cochez au moins un module.');
            bouton.disabled = true;
            agir('partager_numeros', {cles: d.getAll('m'), types, porte}, {erreur: libre(erreurForm('f-part')), apres: () => { ouvert = null; setTimeout(() => document.querySelector('[data-a="partager"]')?.focus()); }});
        }
    });
    // ce que montrait le formulaire d'une étape à son ouverture : un changement fait entre-temps par quelqu'un d'autre n'est pas écrasé
    let lu = {};
    $('contenu').addEventListener('focusin', (ev) => { const f = ev.target.closest('#f-etape'); if (f && !f.dataset.lu) { f.dataset.lu = '1'; const x = parId(f.dataset.id); if (x) lu = {nom: x.base, parcours: x.parcours, modalite: x.modalite, code: x.code, voies: x.voies.join(',')}; } });
    addEventListener('beforeunload', (ev) => { if (attente || refus.size || enCours()) ev.preventDefault(); });
    addEventListener('popstate', () => { ouvert = null; retrait = null; question = null; lireAdresse(); dessiner(); });

    lireAdresse(); dessiner();
})();
