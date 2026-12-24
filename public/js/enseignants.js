/* Services › Enseignants (UC-17 ; 1.4.1 à 1.4.5), repris du wireframe /wireframes/enseignants de l'analyse.
   L'état vient du serveur, qui le renvoie après chaque enregistrement ; chaque case s'enregistre seule, avec la valeur qu'on
   avait sous les yeux (data-avant) : si elle a changé entre-temps, le serveur refuse et la ligne propose de choisir (T1). */
(() => {
    const {$, N, esc, nb, pl, nbr, plat} = PL, D = PL.donnees();
    let S = D.etat;
    const FORM = (id) => S.formations.find((x) => String(x.id) === String(id));
    const url = new URL(location), voulue = url.searchParams.get('formation');
    let f = {form: voulue === 'toutes' || FORM(voulue) ? voulue : String((S.formations.find((x) => x.modif) || S.formations[0])?.id ?? ''), texte: '', statut: '', inc: false};
    let panneau = null, retrait = null, garde = null, fiche = null, q = '', anciennes = false, trouvees = null, msg = '', defaire = null;

    const envoyer = async (quoi, corps) => { const r = await PL.envoyer(D.urls[quoi], {annee: D.etat.annee, ...corps}, D.jeton); if (r.ok && r.etat) S = r.etat; return r; };
    const parId = (id) => S.personnes.find((p) => String(p.id) === String(id));
    const ro = () => f.form === 'toutes' || !FORM(f.form)?.modif;
    const formsDe = () => f.form === 'toutes' ? S.formations.map((x) => x.id) : [f.form];
    const dedans = (p) => formsDe().some((k) => p.f[k]);
    const statut = (id) => S.statuts.find((x) => String(x.id) === String(id)), ratt = (k) => S.rattachements.find((x) => x.cle === k);
    const libStatut = (id) => { const s = statut(id); return s ? s.nom + (s.desactive ? ' (désactivé)' : '') : ''; };
    const libRatt = (k) => { const r = ratt(k); return r ? r.nom + (r.archive ? ' (archivé)' : '') : ''; };
    const manques = (p) => [!p.statut && 'statut', !p.ratt && 'rattachement', Number(p.dech) > 0 && p.motif === '' && 'motif de la décharge', !p.hp && 'code Hyperplanning'].filter(Boolean);
    // département de rattachement à prévenir : tout autre que celui de la formation
    const autreDept = (k) => k?.startsWith('dep-') && k !== FORM(f.form)?.departement ? ratt(k)?.nom ?? '' : '';
    const nomP = (p) => `${p.prenom} ${p.nom}`;
    const absents = () => S.absents[f.form] || [];

    // ---------- liste ----------
    // une valeur désactivée ou archivée n'est plus proposée, sauf si elle est déjà choisie
    const optsStatut = (v, vide) => PL.opt(S.statuts.filter((x) => !x.desactive || String(x.id) === v).map((x) => [x.id, libStatut(x.id)]), v, vide);
    const optsRatt = (v) => PL.opt(S.rattachements.filter((x) => !x.archive || x.cle === v).map((x) => [x.cle, libRatt(x.cle)]), v, 'à choisir');
    const planif = (p) => { const l = formsDe().map((k) => p.f[k]).filter(Boolean); return [l.flatMap((x) => x.modules), l.reduce((t, x) => t + x.heures, 0)]; };
    const lienModules = (l) => l.map((m) => `<a href="${esc(m.url)}">${esc(m.nom)}</a>`).join(', ');
    function ligne(p) {
        const [mods, h] = planif(p), r = ro(), k = (c) => `data-k="${c}|${p.id}" data-avant="${esc(p[c])}"`, qui = esc(nomP(p)), alerte = (x) => x ? ' en-manque' : '';
        const vide = (x) => x ? esc(x) : '<span class="pm-pastille attention"><span aria-hidden="true">⚠</span> à compléter</span>';
        const modules = mods.length ? `<button type="button" class="pm-lien" data-m="${p.id}" data-k="m|${p.id}" aria-expanded="${retrait?.id === p.id && retrait.voir}" title="${esc(mods.map((m) => m.nom).join(', '))}" aria-label="${pl(mods.length, 'module', 'modules')}, ${qui}">${mods.length}</button>` : '<span class="pm-discret">aucun</span>';
        const dech = Number(p.dech) > 0;
        const cells = r ? `<td>${vide(libStatut(p.statut))}</td><td>${dech ? `${nbr(p.dech)} h${p.motif === undefined ? '' : `, ${vide(p.motif)}`}` : p.dech === '' ? '<span class="pm-discret">non saisie</span>' : '<span class="pm-discret">aucune</span>'}</td><td>${vide(libRatt(p.ratt))}</td><td>${vide(p.hp)}</td>`
            : `<td><select ${k('statut')} class="${alerte(!p.statut)}" aria-label="Statut, ${qui}">${optsStatut(p.statut, 'à choisir')}</select></td>
            <td><input ${k('dech')} class="en-h" inputmode="decimal" value="${nbr(p.dech)}" aria-label="Heures de décharge, ${qui}"> h ${p.motif === undefined && dech ? '<span class="pm-discret" title="Seul le département de rattachement voit et modifie le motif">motif réservé</span> ' : ''}<input ${k('motif')} class="en-motif${alerte(dech && p.motif === '')}" value="${esc(p.motif)}" title="${esc(p.motif)}" maxlength="120" placeholder="motif à saisir" aria-label="Motif de la décharge, ${qui}"${dech && p.motif !== undefined ? '' : ' hidden'}></td>
            <td><select ${k('ratt')} class="${alerte(!p.ratt)}" aria-label="Rattachement, ${qui}">${optsRatt(p.ratt)}</select></td>
            <td><input ${k('hp')} class="en-hp${alerte(!p.hp)}" value="${esc(p.hp)}" maxlength="30" placeholder="à saisir" aria-label="Code Hyperplanning, ${qui}"></td>`;
        const forms = f.form === 'toutes' ? `<td>${S.formations.filter((x) => p.f[x.id]).map((x) => esc(x.nom)).join(', ')}</td>` : '';
        const nom = `<strong>${esc(p.nom)} ${esc(p.prenom)}</strong>`, cols = r ? 8 : 8;
        const sous = retrait?.id !== p.id ? '' : `<tr class="en-ouvert"><td colspan="${cols}"><div class="en-detail" role="alert"><span>${retrait.voir ? `Modules${N}: ` : `⛔ ${nb(esc(retrait.erreur))} `}${lienModules(retrait.voir ? mods : retrait.modules)}</span><button type="button" class="pm-btn pm-petit" data-a="fermer-retrait">Fermer</button></div></td></tr>`;
        return `<tr data-p="${p.id}"><th scope="row">${r ? nom : `<button type="button" class="en-nom" data-fiche="${p.id}" data-k="f|${p.id}" title="Modifier la fiche" aria-label="Modifier la fiche de ${qui}">${nom}</button>`} ${p.ident ? `<code>${esc(p.ident)}</code>` : ''}${p.login ? '' : ' <span class="pm-badge" title="Se connecte seulement si un compte local lui est ouvert">sans compte CAS</span>'}<span class="en-autre" data-autre="${p.id}">${r ? '' : prevenu(p)}</span></th>${forms}${cells}<td class="en-d">${modules}</td><td class="en-d">${h ? `${nbr(h)} h` : ''}</td>
            ${r ? '' : `<td><button type="button" class="pm-btn pm-petit pm-leger" data-x="${p.id}" data-k="x|${p.id}" aria-label="Retirer ${qui} de la formation" title="Retirer de la formation">×</button></td>`}</tr>${sous}`;
    }
    const prevenu = (p) => { const d = autreDept(p.ratt); return d ? `${esc(d)} sera prévenu d'un changement` : ''; };
    function dessiner(focus) {
        const actif = focus || document.activeElement?.dataset?.k, r = ro(), boite = $('boite'), haut = boite.scrollTop, F = FORM(f.form), nomF = f.form === 'toutes' ? 'vos formations' : F?.nom ?? '';
        $('f-form').innerHTML = S.formations.map((x) => `<option value="${x.id}">${esc(x.nom)}</option>`).join('') + (S.formations.length > 1 ? '<option value="toutes">Toutes mes formations (lecture seule)</option>' : '');
        $('f-form').value = f.form; $('f-inc').checked = f.inc; if ($('f-texte').value !== f.texte) $('f-texte').value = f.texte;
        $('f-statut').innerHTML = PL.opt(S.statuts.map((x) => [x.id, libStatut(x.id)]), f.statut, 'Tous');
        $('b-ro').hidden = S.close || !r; $('b-ro').textContent = nb(f.form === 'toutes' ? 'ⓘ Lecture seule : choisissez une formation pour modifier.' : 'ⓘ Lecture seule : vous n\'avez pas la modification sur cette formation.');
        $('etat').hidden = r;
        const tous = S.personnes.filter(dedans), t = plat(f.texte);
        // une ligne complétée reste affichée jusqu'au prochain changement de filtre
        if (!f.inc) garde = null; else if (!garde) garde = new Set(tous.filter((p) => manques(p).length).map((p) => p.id));
        const cle = (p) => plat(`${p.nom} ${p.prenom}`), l = tous.filter((p) => (!t || plat(`${nomP(p)} ${p.nom} ${p.prenom} ${p.ident}`).includes(t)) && (!f.statut || p.statut === f.statut) && (!f.inc || manques(p).length || garde.has(p.id))).sort((a, b) => cle(a) > cle(b) ? 1 : -1);
        const na = r ? 0 : absents().length;
        $('actions').innerHTML = r ? '' : `${na && tous.length ? `<button type="button" class="pm-btn" data-a="reprendre">Reprendre de ${esc(S.precedente)}… (${na})</button>` : ''}<button type="button" class="pm-btn${panneau || (na && !tous.length) ? '' : ' pm-principal'}" data-a="ajouter" aria-expanded="${panneau === 'ajout'}">+ Ajouter un enseignant</button>`;
        $('compte').textContent = l.length === tous.length ? pl(tous.length, 'enseignant', 'enseignants') : `${l.length} sur ${tous.length}`;
        $('filtres').hidden = $('barre').hidden = !!panneau; boite.hidden = !!panneau && !tous.length;
        compterManques();
        boite.innerHTML = !tous.length ? `<div class="lm-vide"><p><strong>Aucun enseignant dans ${esc(nomF)} pour ${esc(S.annee)}.</strong></p>${r ? '' : `${na ? `<p><button type="button" class="pm-btn pm-principal" data-a="reprendre">Reprendre les enseignants de ${esc(S.precedente)}…</button></p>` : ''}<p><button type="button" class="pm-btn" data-a="ajouter">+ Ajouter un enseignant</button></p>`}</div>`
            : !l.length ? '<div class="lm-vide"><p><strong>Aucun enseignant ne correspond aux filtres.</strong></p><button type="button" class="pm-btn" data-a="effacer">Effacer les filtres</button></div>'
            : `<table class="lm-table${r ? ' en-lecture' : ''}"><caption class="pm-sr">Enseignants, ${esc(nomF)}, ${esc(S.annee)}</caption><thead><tr><th scope="col">Enseignant</th>${f.form === 'toutes' ? '<th scope="col">Formations</th>' : ''}<th scope="col">Statut</th><th scope="col">Décharge et motif</th><th scope="col">Rattachement</th><th scope="col">Code Hyperplanning</th><th scope="col" class="en-d">Modules</th><th scope="col" class="en-d" title="Heures prévues dans la formation">Heures</th>${r ? '' : '<th scope="col"><span class="pm-sr">Retirer</span></th>'}</tr></thead><tbody>${l.map(ligne).join('')}</tbody></table>`;
        boite.scrollTop = haut;
        dessinerPanneau(); dessinerAvis(); message();
        if (actif) document.querySelector(`[data-k="${CSS.escape(actif)}"]`)?.focus();
    }
    function message() {
        $('message').hidden = !msg; $('message').innerHTML = msg ? `${msg}${defaire ? ' <button type="button" class="pm-btn pm-petit" data-a="defaire">Annuler</button>' : ''}` : '';
    }

    // ce qui manque, en détail
    function compterManques() {
        const n = {}; S.personnes.filter(dedans).forEach((p) => manques(p).forEach((m) => { n[m] = (n[m] || 0) + 1; }));
        const noms = {statut: ['statut', 'statuts'], rattachement: ['rattachement', 'rattachements'], 'motif de la décharge': ['motif de décharge', 'motifs de décharge'], 'code Hyperplanning': ['code Hyperplanning', 'codes Hyperplanning']};
        const t = Object.keys(noms).filter((k) => n[k]).map((k) => pl(n[k], ...noms[k])).join(', ');
        $('note').innerHTML = t && !f.inc ? `<button type="button" class="pm-pastille attention en-compteur" data-a="voir-inc"><span aria-hidden="true">⚠</span> À compléter${N}: ${t}</button>` : t ? `Reste à compléter${N}: ${t}` : f.inc ? '✓ Tout est complet' : '';
    }
    const cellule = (c, id) => document.querySelector(`#boite [data-k="${CSS.escape(`${c}|${id}`)}"]`);
    // après une saisie, seule la ligne change, sans être redessinée : ni le curseur ni un clic en cours ne se perdent
    function majLigne(id) {
        const p = parId(id); if (!p || !cellule('statut', id)) return;
        ['statut', 'dech', 'motif', 'ratt', 'hp'].forEach((c) => {
            const e = cellule(c, id), v = c === 'dech' ? nbr(p.dech) : p[c] ?? '';
            // une case où l'on tape déjà la suite, ou refusée, garde ce qui y est écrit
            const sale = e.value !== (e.tagName === 'SELECT' ? e.dataset.avant : e.defaultValue) && e.dataset.fait !== e.value;
            if (e.tagName === 'SELECT') e.innerHTML = c === 'statut' ? optsStatut(sale ? e.value : v, 'à choisir') : optsRatt(sale ? e.value : v);
            else { if (!sale) e.value = v; e.defaultValue = v; }
            if (!sale) e.dataset.avant = p[c] ?? '';
            delete e.dataset.fait;
        });
        const manque = (c, x) => cellule(c, id).classList.toggle('en-manque', !!x), dech = Number(p.dech) > 0;
        manque('statut', !p.statut); manque('ratt', !p.ratt); manque('hp', !p.hp); manque('motif', dech && p.motif === '');
        cellule('motif', id).hidden = !dech || p.motif === undefined; cellule('motif', id).title = p.motif || '';
        document.querySelector(`[data-autre="${id}"]`).textContent = prevenu(p);
        compterManques();
    }
    // un clic en cours : attendre qu'il soit fini avant de faire bouger la page, sinon il se perd
    let enfonce = false; ['pointerup', 'pointercancel'].forEach((x) => document.addEventListener(x, () => { enfonce = false; }, true)); document.addEventListener('pointerdown', () => { enfonce = true; }, true);
    const apresClic = (fn) => { if (enfonce) document.addEventListener('pointerup', () => setTimeout(fn, 0), {once: true}); else fn(); };
    // message sous la ligne : erreur, conflit, ou département prévenu ; suite : boutons
    function sousLigne(id, t, {erreurDe, suite = ''} = {}) { apresClic(() => {
        const tr = document.querySelector(`tr[data-p="${id}"]`); if (!tr) { if (t) { msg = t; defaire = null; message(); } return; }
        if (tr.nextElementSibling?.classList.contains('en-sous')) tr.nextElementSibling.remove();
        tr.querySelectorAll('[aria-invalid]').forEach((x) => { x.removeAttribute('aria-invalid'); x.removeAttribute('aria-describedby'); });
        if (!t) return;
        if (erreurDe) { erreurDe.setAttribute('aria-invalid', 'true'); erreurDe.setAttribute('aria-describedby', `s-${id}`); }
        tr.insertAdjacentHTML('afterend', `<tr class="en-sous"><td colspan="8"><div class="en-detail${erreurDe ? ' en-err' : ''}" id="s-${id}" role="${erreurDe ? 'alert' : 'status'}"><span>${nb(t)}</span>${suite}</div></td></tr>`);
    }); }

    // ---------- enregistrer une case ----------
    let conflit = null, retour = null;
    const NOMS = {statut: 'statut', dech: 'décharge', motif: 'motif de la décharge', ratt: 'rattachement'};
    async function enregistrer(t, force) {
        const [c, id] = t.dataset.k.split('|'), v = t.value.trim(), avant = t.dataset.avant, motif = parId(id)?.motif, formation = f.form;
        if (!force && (v === avant || (c === 'dech' && v === nbr(avant)))) { sousLigne(id, ''); return; }
        if (t.dataset.envoi === v) return;
        t.dataset.envoi = v; retour = null;
        const r = await envoyer('champ', {formation, personne: id, champ: c, avant, valeur: v});
        delete t.dataset.envoi;
        if (!r.ok) {
            conflit = r.statut === 409 && r.actuel !== undefined ? {id, c, actuel: r.actuel} : null;
            sousLigne(id, conflit ? `⛔ ${esc(r.erreur)} Valeur enregistrée : « ${esc(r.actuelNom) || 'vide'} ».` : `⛔ ${esc(r.erreur)} Pas enregistré ; Échap remet la valeur précédente.`, {erreurDe: t, suite: conflit ? '<button type="button" class="pm-btn pm-petit" data-a="mienne">Garder la mienne</button><button type="button" class="pm-btn pm-petit" data-a="sienne">Prendre l\'autre</button>' : ''});
            return;
        }
        if (formation !== f.form || !t.isConnected) { dessiner(); return; }
        t.dataset.fait = t.value; msg = ''; defaire = null; message();
        majLigne(id);
        const efface = c === 'dech' && motif && !parId(id)?.motif, dits = [efface && `Décharge effacée, avec son motif « ${esc(motif)} ».`, r.prevenus.length && `ⓘ Changement de ${NOMS[c]} : ${r.prevenus.map(esc).join(' et ')} ${r.prevenus.length > 1 ? 'sont prévenus' : 'est prévenu'}.`].filter(Boolean);
        if (dits.length) retour = {id, c, avant, motif: efface ? motif : ''};
        sousLigne(id, dits.join(' '), {suite: dits.length ? '<button type="button" class="pm-btn pm-petit" data-a="revenir">Annuler</button>' : ''});
        if (c === 'dech' && Number(parId(id)?.dech) > 0 && parId(id).motif === '' && [document.body, t].includes(document.activeElement)) cellule('motif', id).focus();
    }

    // ---------- avis au département : changements faits par d'autres formations ----------
    function dessinerAvis() {
        const l = S.avis; $('avis').hidden = !l.length; if (!l.length) { $('avis').innerHTML = ''; return; }
        $('avis').innerHTML = `<h2 id="avis-titre">ⓘ ${pl(l.length, 'changement fait', 'changements faits')} par d'autres formations</h2><ul>${l.map((a) => `<li><span><strong>${esc(a.personne)}</strong>, ${esc(a.champ)}${N}: ${esc(a.avant) || 'vide'} → ${esc(a.apres) || 'vide'}</span><span class="pm-discret">${a.auteur ? `par ${esc(a.auteur)}, ` : ''}le ${esc(a.date)}, ${esc(a.departement)}</span>${S.close ? '' : `<button type="button" class="pm-btn pm-petit" data-lu="${a.id}" aria-label="Marquer comme lu, ${esc(a.personne)}, ${esc(a.champ)}">Lu</button>`}</li>`).join('')}</ul>${l.length > 1 && !S.close ? `<button type="button" class="pm-btn pm-petit" data-lu="${l.map((a) => a.id).join(',')}">Tout marquer comme lu</button>` : ''}`;
    }

    // ---------- ajouter : chercher d'abord, créer ensuite ----------
    const infos = (p) => [p.statut, p.ratt, p.formations.join(', ')].filter(Boolean).map(esc).join(' · ') || (p.ancienne && p.derniere ? `ancienne personne, dernière année ${esc(p.derniere)}` : `n'intervient pas en ${esc(S.annee)}`);
    const puce = (p, lib = 'Ajouter') => { const ici = p.dans.map(String).includes(f.form), l = ici && lib === 'Ajouter' ? 'Voir' : lib; return `<li><span><strong>${esc(p.nom)} ${esc(p.prenom)}</strong> ${p.ident ? `<code>${esc(p.ident)}</code>` : '<span class="pm-badge">sans compte CAS</span>'}</span><span class="pm-discret">${infos(p)}</span>${ici ? '<span class="pm-discret">✓ déjà dans la formation</span>' : ''}<button type="button" class="pm-btn pm-petit" data-${ici ? 'voir' : 'ajout'}="${p.id}" aria-label="${esc(l)} ${esc(nomP(p))}">${esc(l)}</button></li>`; };
    function resultats() {
        if (plat(q).length < 2) return '<p class="pm-discret">Tapez au moins deux lettres. La recherche porte sur toutes les personnes connues, de toutes les formations.</p>';
        if (!trouvees) return '<p class="pm-discret">Recherche…</p>';
        if (trouvees.erreur) return `<p class="en-err">⛔ ${nb(esc(trouvees.erreur))}</p>`;
        const l = trouvees.personnes, na = trouvees.anciennes;
        return `${l.length ? `<ul class="en-res">${l.map((p) => puce(p)).join('')}</ul>${trouvees.encore ? `<p class="pm-discret">Et ${pl(trouvees.encore, 'autre', 'autres')}${N}: précisez la recherche.</p>` : ''}` : `<p>${anciennes ? 'Personne' : 'Personne d\'actif'} ne correspond à «${N}${esc(q)}${N}».</p>`}
            ${na ? `<p>${pl(na, 'ancienne personne correspond', 'anciennes personnes correspondent')}. <button type="button" class="lm-lien" data-a="anciennes">${na > 1 ? 'Les afficher' : 'L\'afficher'}</button></p>` : `<p>La personne cherchée n'est pas dans la liste${N}? <button type="button" class="pm-btn pm-petit" data-a="creer">Créer une personne…</button></p>`}`;
    }
    let attente, tour = 0, valide = null;
    async function lancer() {
        const n = ++tour, r = await fetch(D.urls.chercher, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': D.jeton}, body: JSON.stringify({annee: D.etat.annee, formation: f.form, q, anciennes: anciennes ? '1' : ''})}).then((x) => x.json()).catch(() => ({erreur: 'Le serveur ne répond pas : vérifiez votre connexion, puis recommencez.'}));
        if (n !== tour || !$('p-res')) return; // une recherche plus récente est partie
        trouvees = r; $('p-res').innerHTML = resultats(); $('p-nb').textContent = r.personnes ? pl(r.personnes.length, 'résultat', 'résultats') : '';
        if (valide) { valide = null; if (r.personnes?.length === 1) $('p-res').querySelector('button').click(); }
    }
    function chercher(aussitot) { trouvees = null; valide = null; clearTimeout(attente); ++tour; $('p-res').innerHTML = resultats(); if (plat(q).length >= 2) attente = setTimeout(lancer, aussitot ? 0 : 200); else $('p-nb').textContent = ''; }
    const tete = (t) => `<div class="en-tete"><h2>${t}</h2><button type="button" class="pm-btn pm-petit pm-leger" data-a="fermer" aria-label="Fermer">×</button></div>`;
    let montre = null; // panneau déjà dessiné : on ne redessine pas un formulaire en cours de saisie
    function dessinerPanneau() {
        if (ro()) panneau = null;
        const cle = panneau && `${panneau}|${f.form}|${fiche || ''}`; if (cle === montre) return;
        montre = cle; const o = $('panneau'), F = FORM(f.form);
        if (!panneau) o.innerHTML = '';
        if (panneau === 'ajout') { o.innerHTML = `<section class="en-panneau" aria-label="Ajouter un enseignant">${tete(`Ajouter à ${esc(F.nom)}, ${esc(S.annee)}`)}<div class="en-ligne en-cherche"><label>Nom ou identifiant <input type="search" id="p-q" value="${esc(q)}" autocomplete="off"></label><label class="en-coche"><input type="checkbox" id="p-anc"${anciennes ? ' checked' : ''}> Inclure les anciennes personnes</label></div><p class="pm-sr" id="p-nb" role="status"></p><div id="p-res"></div></section>`; chercher(true); }
        if (panneau === 'reprise') { const l = absents(); o.innerHTML = `<form class="en-panneau" id="f-reprise">${tete(`Reprendre les enseignants de ${esc(S.precedente)}`)}<p class="pm-discret">Statut, décharge et rattachement sont repris s'ils ne sont pas déjà saisis pour ${esc(S.annee)}. Vous pourrez les ajuster.</p><label class="en-coche"><input type="checkbox" id="p-tous" checked> <strong>Tous</strong> <span class="pm-discret" id="p-coches">${l.length} sur ${l.length} ${l.length > 1 ? 'cochés' : 'coché'}</span></label><ul class="en-res en-reprise">${l.map((p) => { const d = Number(p.dech) > 0; return `<li><label class="en-coche"><input type="checkbox" name="p" value="${p.id}" checked> ${esc(p.nom)} ${esc(p.prenom)}</label><span class="pm-discret">${[libStatut(p.statut), d && `décharge ${nbr(p.dech)} h`, libRatt(p.ratt), d && !p.motif && 'motif manquant'].filter(Boolean).map(esc).join(' · ')}</span></li>`; }).join('')}</ul><div class="en-err" id="p-err" role="alert"></div><div class="en-ligne"><button type="submit" class="pm-btn pm-principal" id="p-ok">Reprendre ${pl(l.length, 'enseignant', 'enseignants')}</button><button type="button" class="pm-btn" data-a="fermer">Annuler</button></div></form>`; }
        if (panneau === 'creer' || panneau === 'fiche') {
            const x = panneau === 'fiche' ? parId(fiche) : null, m = q.trim().split(/\s+/), [prenom, nom] = x ? [x.prenom, x.nom] : m.length > 1 ? [m[0], m.slice(1).join(' ')] : ['', m[0] || ''], maj = (t) => x ? t : t.replace(/(^|[ -])\p{L}/gu, (c) => c.toUpperCase());
            const ch = (n, lib, v, aide = '', plus = '', max = 60) => `<label>${lib}<input name="${n}" value="${esc(v)}" data-avant="${esc(v)}" maxlength="${max}" autocomplete="off"${plus}>${aide && `<span class="en-aide">${aide}</span>`}</label>`;
            o.innerHTML = `<form class="en-panneau" id="f-creer" novalidate>${tete(x ? `Fiche de ${esc(nomP(x))}` : 'Créer une personne')}<div class="en-champs">${ch('nom', 'Nom', maj(nom))}${ch('prenom', 'Prénom', maj(prenom))}${ch('login', 'Identifiant CAS', x?.login || '', x?.login ? 'ne se modifie pas' : 'ou l\'identifiant RH à droite', x?.login ? ' readonly' : '', 50)}${x && x.rh === undefined ? '' : ch('rh', 'Identifiant RH', x?.rh || '', 'pour un vacataire sans compte CAS', '', 30)}${ch('mail', 'Mail professionnel', x?.mail || '', '', ' type="email"', 120)}${ch('tel', 'Téléphone (facultatif)', x?.tel || '', '', '', 20)}
                ${x ? '' : `<label>Statut en ${esc(S.annee)}<select name="statut">${optsStatut('', 'à choisir')}</select></label><label>Rattachement en ${esc(S.annee)}<select name="ratt">${optsRatt('')}</select></label>${ch('hp', 'Code Hyperplanning', '', 'peut être complété plus tard', '', 30)}`}</div>
                ${x ? `<p class="pm-discret">Ces informations valent pour toutes les années et toutes les formations. Chaque modification est tracée.${x.rh === undefined ? ' L\'identifiant RH n\'est visible que par le département de rattachement, qui est prévenu des changements.' : ''}</p>` : ''}<div id="p-err" role="alert"></div><div class="en-ligne" id="p-btns"><button type="submit" class="pm-btn pm-principal">${x ? 'Enregistrer' : 'Créer et ajouter'}</button><button type="button" class="pm-btn" data-a="${x ? 'fermer' : 'ajouter'}">${x ? 'Annuler' : '← Revenir à la recherche'}</button></div></form>`;
        }
    }
    const sansFiltre = () => { f = {...f, texte: '', statut: '', inc: false}; };
    async function ajouter(id) {
        const r = await envoyer('ajouter', {formation: f.form, personne: String(id)});
        if (!r.ok) { trouvees = null; const z = $('p-err') || $('p-res'); z.innerHTML = `<p class="en-err" role="alert">⛔ ${nb(esc(r.erreur))}</p>`; if ($('p-btns')) $('p-btns').hidden = false; return; }
        ajoutee(id);
    }
    function ajoutee(id, creee) {
        const p = parId(id), m = manques(p);
        msg = nb(`${esc(nomP(p))} : ${creee ? 'fiche créée, dans la liste' : 'dans la liste'}${m.length ? `, à compléter : ${m.join(', ')}` : ''}.`) + (m.length ? ` <button type="button" class="pm-btn pm-petit" data-voir="${p.id}">Compléter</button>` : '');
        defaire = {quoi: 'retirer', corps: {formation: f.form, personne: String(id)}, dit: `${nomP(p)} : retrait fait. Sa fiche est gardée.`};
        panneau = 'ajout'; montre = null; q = ''; sansFiltre(); dessiner(); $('p-q')?.focus();
    }
    // ouvre la liste sur une personne, à sa première case vide
    function voir(id) { panneau = null; sansFiltre(); dessiner(); const tr = document.querySelector(`tr[data-p="${id}"]`); (tr?.querySelector('.en-manque') || tr?.querySelector('select'))?.focus(); }
    async function valider(forcer) {
        const o = $('f-creer'), x = panneau === 'fiche' ? fiche : null, v = Object.fromEntries(new FormData(o)), b = o.querySelector('[type=submit]');
        if (b.disabled) return;
        if (x) [...o.querySelectorAll('input[name]')].forEach((c) => { v[`avant_${c.name}`] = c.dataset.avant; });
        b.disabled = true;
        const r = await envoyer(x ? 'fiche' : 'creer', {...v, formation: f.form, ...(x ? {personne: String(x)} : {forcer: forcer ? '1' : ''})});
        b.disabled = false;
        o.querySelectorAll('[aria-invalid]').forEach((c) => c.removeAttribute('aria-invalid'));
        if (!r.ok) {
            const conf = r.statut === 409 && r.actuel !== undefined, l = r.personnes || [];
            $('p-err').innerHTML = `<div class="${r.doute ? 'en-doute' : 'en-err'}"><p>${r.doute ? '⚠' : '⛔'} ${nb(esc(r.erreur))}${conf ? ` ${nb(`Valeur enregistrée : « ${esc(r.actuelNom) || 'vide'} ».`)} <button type="button" class="pm-btn pm-petit" data-a="fiche-mienne">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-a="fiche-sienne">Prendre l'autre</button>` : ''}</p>${l.length ? `<ul class="en-res">${l.map((p) => puce(p, x ? 'Ajouter' : 'C\'est elle')).join('')}</ul>` : ''}${r.doute ? '<p><button type="button" class="pm-btn" data-a="forcer">Créer une autre personne</button></p>' : ''}</div>`;
            if (conf) conflit = {champ: r.champ, actuel: r.actuel};
            $('p-btns').hidden = !!r.doute; const c = o.elements[r.champ];
            if (r.doute) $('p-err').querySelector('button').focus(); else if (c) { c.setAttribute('aria-invalid', 'true'); if (!l.length) c.focus(); }
            return;
        }
        if (x) { const k = `f|${x}`; panneau = null; fiche = null; msg = nb(`Fiche de ${esc(nomP(parId(x)))} enregistrée.`); defaire = null; dessiner(k); return; }
        ajoutee(r.cree, true);
    }
    const ACTIONS = {
        forcer: () => valider(true),
        ajouter: () => { panneau = 'ajout'; msg = ''; retrait = null; dessiner(); $('p-q').focus(); $('p-q').select(); },
        reprendre: () => { panneau = 'reprise'; msg = ''; retrait = null; dessiner(); $('p-tous').focus(); },
        creer: () => { panneau = 'creer'; dessiner(); document.querySelector('#f-creer [name=nom]').focus(); },
        fermer: () => { const k = panneau === 'fiche' && `f|${fiche}`; panneau = null; fiche = null; dessiner(); (k ? document.querySelector(`[data-k="${CSS.escape(k)}"]`) : document.querySelector('[data-a="ajouter"]') || $('titre'))?.focus(); },
        anciennes: () => { anciennes = true; $('p-anc').checked = true; chercher(true); $('p-anc').focus(); },
        defaire: async () => { const d = defaire, r = await envoyer(d.quoi, d.corps); msg = nb(esc(r.ok ? d.dit : r.erreur)); defaire = null; montre = null; dessiner(); $('titre').focus(); },
        'voir-inc': () => { f.inc = true; dessiner(); $('f-inc').focus(); },
        effacer: () => { sansFiltre(); dessiner(); $('f-texte').focus(); },
        'fermer-retrait': () => { const k = `${retrait.voir ? 'm' : 'x'}|${retrait.id}`; retrait = null; dessiner(k); },
        // conflit sur une case : garder la mienne en connaissance de cause, ou prendre celle qui est enregistrée
        mienne: () => { const t = cellule(conflit.c, conflit.id); t.dataset.avant = conflit.actuel; enregistrer(t, true); t.focus(); },
        sienne: () => { const {c, id, actuel} = conflit, p = parId(id); p[c] = actuel; if (c === 'dech' && !(Number(actuel) > 0)) p.motif = ''; conflit = null; sousLigne(id, ''); dessiner(`${c}|${id}`); $('etat').textContent = ''; },
        revenir: async () => {
            const {id, c, avant, motif} = retour, t = cellule(c, id); retour = null; if (!t) return;
            if (t.tagName === 'SELECT' && ![...t.options].some((o) => o.value === avant)) t.add(new Option(c === 'ratt' ? libRatt(avant) : libStatut(avant), avant));
            t.value = c === 'dech' ? nbr(avant) : avant; t.focus(); await enregistrer(t);
            if (motif && Number(parId(id)?.dech) > 0) { const m = cellule('motif', id); m.value = motif; await enregistrer(m); }
        },
        'fiche-mienne': () => { document.querySelector(`#f-creer [name="${conflit.champ}"]`).dataset.avant = conflit.actuel; valider(false); },
        'fiche-sienne': () => { const c = document.querySelector(`#f-creer [name="${conflit.champ}"]`); c.dataset.avant = c.value = conflit.actuel; c.removeAttribute('aria-invalid'); $('p-err').innerHTML = ''; c.focus(); },
    };
    $('en').addEventListener('click', async (ev) => {
        const b = ev.target.closest('button'); if (!b || b.disabled) return; const d = b.dataset;
        if (d.a) ACTIONS[d.a]?.();
        else if (d.ajout) { b.disabled = true; await ajouter(d.ajout); if (b.isConnected) b.disabled = false; }
        else if (d.voir) voir(d.voir);
        else if (d.fiche) { fiche = d.fiche; panneau = 'fiche'; msg = ''; retrait = null; dessiner(); document.querySelector('#f-creer [name=nom]').focus(); }
        else if (d.lu) { await envoyer('avis', {avis: d.lu}); dessinerAvis(); ($('avis').querySelector('button') || $('titre')).focus(); }
        else if (d.m) { const id = Number(d.m); retrait = retrait?.id === id && retrait.voir ? null : {id, voir: true}; dessiner(`m|${id}`); }
        else if (d.x) {
            const id = Number(d.x), p = parId(id); if (retrait?.id === id && !retrait.voir) return ACTIONS['fermer-retrait']();
            b.disabled = true; const r = await envoyer('retirer', {formation: f.form, personne: d.x}); b.disabled = false;
            if (!r.ok) { if (r.modules) { retrait = {id, erreur: r.erreur, modules: r.modules}; msg = ''; return dessiner(`x|${id}`); } msg = `⛔ ${nb(esc(r.erreur))}`; defaire = null; return message(); }
            retrait = null; msg = nb(`${esc(nomP(p))} : retrait de ${esc(FORM(f.form).nom)} fait. Sa fiche est gardée.`);
            defaire = {quoi: 'ajouter', corps: {formation: f.form, personne: d.x}, dit: `${nomP(p)} : de nouveau dans la liste.`}; dessiner(); $('message').querySelector('button').focus();
        }
    });
    $('boite').addEventListener('change', (ev) => { if (ev.target.dataset.k) enregistrer(ev.target); });
    $('en').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (ev.target.id === 'f-reprise') {
            const l = new FormData(ev.target).getAll('p'); if (!l.length || $('p-ok').disabled) return; $('p-ok').disabled = true;
            const r = await envoyer('reprendre', {formation: f.form, personnes: l.join(',')});
            if (!r.ok) { $('p-ok').disabled = false; $('p-err').textContent = nb(`⛔ ${r.erreur}`); return; }
            panneau = null; defaire = null; msg = `${pl(r.repris, 'enseignant repris', 'enseignants repris')} de ${esc(S.precedente)}.`; dessiner(); $('titre').focus();
        }
        if (ev.target.id === 'f-creer') valider(false);
    });
    $('en').addEventListener('input', (ev) => {
        const t = ev.target;
        // l'alerte « nom proche » tombe dès qu'on change la fiche : le contrôle sera refait
        if (t.closest('#f-creer') && $('p-err').innerHTML) { $('p-btns').hidden = false; $('p-err').innerHTML = ''; }
        if (t.id === 'p-q') { q = t.value; chercher(); } if (t.id === 'f-texte') { f.texte = t.value; dessiner(); }
    });
    $('en').addEventListener('change', (ev) => {
        const t = ev.target;
        if (t.id === 'p-anc') { anciennes = t.checked; chercher(true); }
        if (t.closest('#f-reprise')) { const c = [...document.querySelectorAll('#f-reprise [name=p]')]; if (t.id === 'p-tous') c.forEach((x) => { x.checked = t.checked; }); const n = c.filter((x) => x.checked).length; $('p-tous').checked = n === c.length; $('p-tous').indeterminate = n > 0 && n < c.length; $('p-ok').disabled = !n; $('p-coches').textContent = `${n} sur ${c.length} ${n > 1 ? 'cochés' : 'coché'}`; $('p-ok').textContent = `Reprendre ${pl(n, 'enseignant', 'enseignants')}`; }
        if (t.id === 'f-form') { f.form = t.value; garde = null; msg = ''; defaire = null; retrait = null; const u = new URL(location); u.searchParams.set('formation', f.form); history.replaceState(null, '', u); dessiner('f-form'); }
        if (t.id === 'f-statut') { f.statut = t.value; garde = null; dessiner(); } if (t.id === 'f-inc') { f.inc = t.checked; dessiner(); }
    });
    $('filtres').addEventListener('submit', (ev) => ev.preventDefault());
    $('en').addEventListener('keydown', (ev) => {
        const t = ev.target;
        if (ev.key === 'Escape' && panneau && t.closest('#panneau')) return ACTIONS.fermer();
        if (ev.key === 'Enter' && t.id === 'p-q') { ev.preventDefault(); if (trouvees?.personnes) { if (trouvees.personnes.length === 1) $('p-res').querySelector('button').click(); } else valide = true; return; }
        // valeur refusée dans une liste : Échap la remet comme avant
        if (ev.key === 'Escape' && t.matches('#boite select[aria-invalid]')) { t.value = t.dataset.avant; conflit = null; sousLigne(t.dataset.k.split('|')[1], ''); $('etat').textContent = ''; return; }
        if (!t.matches('#boite input')) return;
        if (ev.key === 'Escape') { t.value = t.defaultValue; conflit = null; sousLigne(t.dataset.k.split('|')[1], ''); $('etat').textContent = ''; t.select(); }
        // Entrée, flèches haut et bas : même colonne, ligne suivante ou précédente
        if (['Enter', 'ArrowDown', 'ArrowUp'].includes(ev.key)) { ev.preventDefault(); const c = t.dataset.k.split('|')[0], l = [...document.querySelectorAll(`#boite input[data-k^="${c}|"]:not([hidden])`)], n = l[l.indexOf(t) + (ev.key === 'ArrowUp' ? -1 : 1)]; if (n) n.focus(); else { t.blur(); t.focus(); } }
    });
    $('boite').addEventListener('focusin', (ev) => { if (ev.target.matches('input')) ev.target.select(); });
    dessiner();
})();
