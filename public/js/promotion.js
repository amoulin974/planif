/* Page d'une promotion (UC-15 ; 1.2.2 à 1.2.5, 1.2.8), reprise du wireframe /wireframes/promotion de l'analyse. L'état vient du serveur, qui le renvoie
   après chaque enregistrement ; chaque champ s'enregistre seul, avec la valeur qu'on avait sous les yeux (T1). Un champ se désigne par data-k="genre|clé". */
(() => {
    const {$, N, esc, nb, pl, envoyer, donnees, apres} = window.PL, pp = $('pp'), {etat, promos: D} = donnees();
    let S = etat, conf = null; // confirmation ouverte : {genre: 'nombre'|'supprimer'|'semaine', …, info}
    const erreurs = new Map(), ro = () => !!S.lecture, dis = () => ro() ? ' disabled' : '', h = (x) => String(x).replace('.', ','), page = String(S.id);
    const CSS_K = (k) => pp.querySelector(`[data-k="${CSS.escape(k)}"]`);

    // ---------- serveur ----------
    async function demander(quoi, corps) {
        const r = await envoyer(D.urls[quoi], {page, ...corps}, D.jeton);
        if (r.ok) S = r.etat; else if (r.confirmer) $('etat').textContent = '';
        return r;
    }
    let minuterie;
    function toast(texte, jeton) {
        const t = $('toast'); if (!texte) { t.hidden = true; return; } t.innerHTML = `<span>${nb(esc(texte))}</span>${jeton ? '<button type="button" id="defaire">Annuler</button>' : ''}`;
        t.hidden = false; clearTimeout(minuterie); minuterie = setTimeout(() => { if (t.matches(':focus-within, :hover')) minuterie = setTimeout(() => { t.hidden = true; }, 5000); else t.hidden = true; }, jeton ? 12000 : 7000);
        if (jeton) $('defaire').addEventListener('click', async () => { $('defaire').disabled = true; const avant = S.etapes, r = await demander('annuler', {jeton}); if (r.ok && !S.etapes !== !avant) return recharger(r); if (r.ok) dessiner(); toast(r.ok ? r.message : r.erreur); $('titre').focus({preventScroll: true}); });
    }
    /** Une action hors des champs : dessine et montre le message, avec « Annuler » si le serveur le permet. */
    async function agir(quoi, corps, focus) {
        const r = await demander(quoi, corps);
        if (r.ok) { conf = null; dessiner(focus); toast(r.message, r.annuler); } else if (!r.confirmer) toast(r.erreur);
        return r;
    }

    // ---------- un champ : data-k, data-avant ----------
    const genre = (t) => t.dataset.k.split('|')[0], cle = (t) => t.dataset.k.split('|')[1];
    function demande(t, valeur) {
        const g = genre(t), c = cle(t), avant = t.dataset.avant;
        if (g === 'i') return ['champ', {id: page, champ: c, avant, valeur}];
        if (g === 'nom') return ['decoupages', {action: 'nom', decoupage: c, avant, valeur}];
        if (g === 'plafond' || g === 'note') return ['semaine', {lundi: c, champ: g, avant, valeur}];
        return ['decoupages', {action: g, groupe: c, avant, valeur}];
    }
    async function enregistrer(t) {
        const k = t.dataset.k, v = t.value.trim();
        if (v === t.dataset.avant) { t.value = v; montrer(t); return; }
        if (t.dataset.envoi === v) return;
        t.dataset.envoi = v; const r = await demander(...demande(t, v)); await new Promise(apres); const ici = CSS_K(k); if (ici) delete ici.dataset.envoi;
        if (!r.ok) { if (ici) { ici.value = v; montrer(ici, r); } else toast(r.erreur); return; }
        erreurs.delete(k); if (ici && ici.value.trim() === v) ici.dataset.avant = ici.value; // plus « en cours de saisie » : la valeur du serveur s'affiche
        dessiner();
    }
    // refus sous la ligne : la valeur tapée reste ; valeur changée par quelqu'un d'autre : on choisit
    function montrer(t, r) {
        const k = t.dataset.k; pp.querySelectorAll('[data-err]').forEach((x) => { if (x.dataset.err === k) { if (x.id) { x.hidden = true; x.innerHTML = ''; } else x.remove(); } });
        t.removeAttribute('aria-invalid'); t.removeAttribute('aria-describedby'); erreurs.delete(k); if (!r) return; erreurs.set(k, r);
        const c = r.statut === 409 && r.actuel !== undefined, id = `err-${k.replace(/\W/g, '-')}`, tr = t.closest('tr');
        const html = `<span class="pm-msg bloquant" id="${id}" role="alert">⛔ ${nb(esc(`${r.erreur} ${c ? `Valeur enregistrée : « ${r.actuel || 'vide'} ».` : 'Pas enregistré ; Échap remet la valeur précédente.'}`))}</span>${c ? ` <button type="button" class="pm-btn pm-petit" data-mienne="${esc(k)}">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-sienne="${esc(k)}">Prendre l'autre</button>` : ''}`;
        t.setAttribute('aria-invalid', 'true'); t.setAttribute('aria-describedby', id);
        if (tr) tr.insertAdjacentHTML('afterend', `<tr data-err="${esc(k)}"><td colspan="${tr.cells.length}">${html}</td></tr>`);
        else if (genre(t) === 'i') { const z = $('i-err'); z.dataset.err = k; z.hidden = false; z.innerHTML = html; } else t.closest('header').insertAdjacentHTML('afterend', `<div class="pp-err" data-err="${esc(k)}">${html}</div>`);
    }

    // ---------- onglets (flèches gauche et droite, Début, Fin) ----------
    const onglets = [...pp.querySelectorAll('[role=tab]')];
    function ouvrir(o, focus) {
        onglets.forEach((x) => { const oui = x === o; x.setAttribute('aria-selected', oui); x.tabIndex = oui ? 0 : -1; $(x.getAttribute('aria-controls')).hidden = !oui; });
        if (focus) o.focus(); try { sessionStorage.setItem('planif-promo-onglet', o.id); } catch (e) { /* stockage indisponible */ }
    }
    onglets.forEach((o, i) => {
        o.addEventListener('click', () => ouvrir(o));
        o.addEventListener('keydown', (e) => { const c = {ArrowRight: onglets[(i + 1) % onglets.length], ArrowLeft: onglets[(i - 1 + onglets.length) % onglets.length], Home: onglets[0], End: onglets[onglets.length - 1]}[e.key]; if (c) { e.preventDefault(); ouvrir(c, true); } });
    });

    // ---------- groupes : une carte par découpage ----------
    const nbModules = (d) => new Set(d.usages.map((u) => u.module)).size, urlModule = (id) => D.liens.module.replace(/0$/, id);
    function confirmation(d) {
        if (!conf || conf.decoupage !== d.id) return '';
        const {nombre: n, effet} = conf.info, titre = n ? `Passer « ${d.nom} » à ${pl(n, 'groupe', 'groupes')} ?` : `Supprimer « ${d.nom} » ?`;
        return `<div class="pp-confirm" role="alertdialog" aria-label="${esc(titre)}"><p class="pm-confirm-titre"><span aria-hidden="true">⚠ </span>${nb(esc(titre))}</p><p>${n ? 'Effet sur les modules qui l\'utilisent' : 'Ces types de séance n\'auront plus de découpage pour cette promotion, il faudra en choisir un autre'}${N}:</p>
            <ul class="pp-effet">${effet.map((x) => `<li><strong>${esc(x.module)}</strong>, ${esc(x.type)}${N}: ${h(x.n)} séance${x.n > 1 ? 's' : ''}${x.avant !== null ? ` = ${h(x.avant)} h étudiant` : ''}${n && x.apres !== null ? `, ${h(x.apres)} h avec ${pl(x.groupes, 'groupe', 'groupes')} en tout` : ''}${x.maquette !== null ? ` (maquette${N}: ${h(x.maquette)} h)` : ''}${n && x.inegal ? `${N}; les groupes n'auront pas tous le même nombre de séances` : ''}.</li>`).join('')}</ul>
            <p class="pm-discret">Les séances déjà saisies et leur coût ne changent pas${n ? '' : `${N}; elles ne pourront pas être exportées sans découpage`}. Le changement est annulable.</p>
            <div class="pm-confirm-actions"><button type="button" class="pm-btn ${n ? 'pm-principal' : 'pm-danger'}" data-a="confirmer">${n ? `Passer à ${pl(n, 'groupe', 'groupes')}` : 'Supprimer'}</button><button type="button" class="pm-btn pm-leger" data-a="renoncer">Annuler</button></div></div>`;
    }
    function carte(d) {
        const nm = nbModules(d), n = d.groupes.length, saisis = d.groupes.filter((g) => g.effectif !== ''), somme = saisis.reduce((a, g) => a + Number(g.effectif), 0), tot = Number(S.effectif);
        const eff = !saisis.length ? '<span class="pm-discret">effectifs des groupes à saisir</span>' : !tot ? `${somme} étudiants` : somme > tot ? `<span class="pm-msg attention">⚠ ${somme} / ${tot} étudiants${N}: plus que la promotion</span>` : `${somme} / ${tot} étudiants${somme < tot ? ' <span class="pm-discret">(partie de la promotion)</span>' : ''}`;
        return `<article class="pp-dec" id="dec-${d.id}" data-dec="${d.id}"><header class="pp-dec-tete">
                <label class="pm-sr" for="nom-${d.id}">Nom du découpage</label><input type="text" class="pp-dec-nom" id="nom-${d.id}" data-k="nom|${d.id}" data-avant="${esc(d.nom)}" value="${esc(d.nom)}" maxlength="40" size="${Math.max(10, d.nom.length + 2)}"${dis()}>
                <span class="pp-nature" title="Nature${N}: seuls les types de séance ${esc(d.nature)} des modules peuvent choisir ce découpage">${esc(d.nature)}</span><span class="pp-dec-info">${pl(n, 'groupe', 'groupes')}</span><span class="pp-dec-info" title="Somme des effectifs des groupes / effectif de la promotion">${eff}</span>
                <details class="pp-usage" data-d="u${d.id}"><summary>${nm ? `Utilisé dans ${pl(nm, 'module', 'modules')}` : 'Utilisé dans aucun module'}</summary>${nm ? `<ul>${d.usages.map((u) => `<li><a href="${esc(urlModule(u.module))}">${esc(u.nom)}</a> · ${esc(u.type)} · ${h(u.n)} séance${u.n > 1 ? 's' : ''}</li>`).join('')}</ul>` : '<p class="pm-discret">Aucun module ne l\'a choisi.</p>'}</details>
                <details class="pp-menu" data-d="m${d.id}"><summary aria-label="Autres actions sur ${esc(d.nom)}">…</summary><div class="pp-menu-corps"><button type="button" class="pm-btn pm-petit pm-danger" data-a="supprimer">Supprimer le découpage${nm ? '…' : ''}</button>${nm ? `<p class="pm-discret">Il est utilisé${N}: ce qui est touché s'affiche d'abord.</p>` : ''}</div></details>
            </header>
            <table class="pp-table pp-groupes"><thead><tr><th scope="col">Groupe</th><th scope="col" class="pp-droite">Effectif</th><th scope="col">Identifiants de groupe Hyperplanning</th></tr></thead><tbody>${d.groupes.map((g) => `<tr${g.ids.length ? '' : ' class="pp-manque"'}>
                <th scope="row"><input type="text" class="pp-lib" data-k="libelle|${g.id}" data-avant="${esc(g.libelle)}" value="${esc(g.libelle)}" maxlength="30" size="8" aria-label="Libellé du groupe ${esc(g.libelle)} de ${esc(d.nom)}"${dis()}></th>
                <td class="pp-droite"><input type="text" inputmode="numeric" class="pp-eff" data-k="effectif|${g.id}" data-avant="${esc(g.effectif)}" value="${esc(g.effectif)}" maxlength="5" aria-label="Effectif de ${esc(g.libelle)}, ${esc(d.nom)}"${dis()}></td>
                <td><div class="pp-ids">${g.ids.map((x) => `<span class="pp-id"><code>${esc(x)}</code><button type="button" class="pp-id-x" data-retirer="${esc(x)}" data-groupe="${g.id}" aria-label="Retirer ${esc(x)} de ${esc(g.libelle)}">×</button></span>`).join('')}<input type="text" class="pp-id-ajout" data-k="ids|${g.id}" data-avant="" list="groupes-hp" maxlength="30" size="20" placeholder="+ identifiant, Entrée" aria-label="Ajouter un identifiant Hyperplanning à ${esc(g.libelle)}, ${esc(d.nom)} (Entrée pour valider)"></div>${g.ids.length ? '' : `<p class="pm-msg bloquant">⛔ Sans identifiant${N}: bloque l'export des modules qui utilisent ce découpage.</p>`}</td></tr>`).join('')}</tbody></table>
            <div class="pp-dec-pied pm-edit"><button type="button" class="pm-btn pm-petit" data-a="plus"${n >= 20 ? ' disabled' : ''}>+ Ajouter un groupe</button><button type="button" class="pm-btn pm-petit" data-a="moins"${n < 2 ? ' disabled' : ''}>− Retirer le dernier groupe</button></div>${confirmation(d)}</article>`;
    }
    function alertes() {
        const manques = S.decoupages.flatMap((d) => d.groupes.filter((g) => !g.ids.length).map((g) => ({d, g}))), bloques = new Set(manques.flatMap(({d}) => d.usages.map((u) => u.module))).size, z = $('alertes');
        z.hidden = !manques.length;
        z.innerHTML = manques.length ? `<p class="pm-msg bloquant">⛔ ${pl(manques.length, 'groupe', 'groupes')} sans identifiant Hyperplanning${N}: ${bloques ? `${bloques > 1 ? 'bloquent' : 'bloque'} l'export de ${pl(bloques, 'module', 'modules')}`.replace(/^bloquent|^bloque/, manques.length > 1 ? 'bloquent' : 'bloque') : 'aucun module ne les utilise encore'}.</p><ul>${manques.map(({d, g}) => `<li><a href="#dec-${d.id}" data-vers="ids|${g.id}">${esc(d.nom)} · ${esc(g.libelle)}</a></li>`).join('')}</ul>` : '';
        $('compteurs').innerHTML = !S.decoupages.length ? '<span class="pm-pastille attention">⚠ aucun découpage</span>' : manques.length ? `<span class="pm-pastille bloquant">⛔ ${manques.length} sans identifiant</span>` : '<span class="pm-pastille succes">✓ prête pour l\'export</span>';
    }

    // ---------- calendrier, modules, entête ----------
    function calendrier() {
        $('calendrier').innerHTML = S.semaines.map((s) => {
            const c = conf?.genre === 'semaine' && conf.lundi === s.lundi ? conf.info : null, tot = c ? c.modules.reduce((t, m) => t + m.n, 0) : 0;
            return `<tr${s.cours ? '' : ' class="pp-vac"'}><th scope="row">${s.num} <span class="pm-discret">${s.jour}</span></th><td><input type="checkbox" data-cours="${s.lundi}" data-k="cours|${s.lundi}"${s.cours ? ' checked' : ''} aria-label="Cours en semaine ${s.num}, du ${s.jour}"${dis()}></td>
                <td class="pp-droite">${s.seances ? `${s.cours ? '' : '<span class="pm-msg attention" title="Séances prévues une semaine sans cours">⚠ </span>'}${h(s.seances)}` : ''}</td>
                <td><input type="text" inputmode="decimal" class="pp-eff" data-k="plafond|${s.lundi}" data-avant="${esc(s.plafond)}" value="${esc(s.plafond)}" placeholder="${esc(S.volume.valeur)}" maxlength="5" aria-label="Plafond de la semaine ${s.num}, ${esc(S.volume.valeur)} h par défaut"${ro() || !s.cours ? ' disabled' : ''}></td>
                <td><input type="text" class="pp-note" data-k="note|${s.lundi}" data-avant="${esc(s.note)}" value="${esc(s.note)}" maxlength="255" aria-label="Commentaire de la semaine ${s.num}"${dis()}>${s.commun ? ` <span class="pm-discret" title="Commentaire de la composante">ⓘ ${esc(s.commun)}</span>` : ''}</td></tr>
                ${c ? `<tr><td colspan="5"><div class="pp-confirm" role="alertdialog" aria-label="Retirer la semaine ${s.num}"><p class="pm-confirm-titre"><span aria-hidden="true">⚠ </span>Retirer ${s.num}${N}? ${h(tot)} séance${tot > 1 ? 's y sont prévues' : ' y est prévue'}${N}:</p><ul class="pp-effet">${c.modules.map((m) => `<li><strong>${esc(m.nom)}</strong>${N}: ${h(m.n)} séance${m.n > 1 ? 's' : ''}</li>`).join('')}</ul><p class="pm-discret">La semaine sera grisée dans ces modules${N}: ses séances y resteront visibles, à replacer. Le retrait est annulable.</p><div class="pm-confirm-actions"><button type="button" class="pm-btn pm-principal" data-a="confirmer">Retirer la semaine</button><button type="button" class="pm-btn pm-leger" data-a="renoncer">Annuler</button></div></div></td></tr>` : ''}`;
        }).join('');
    }
    function reste() {
        $('titre').textContent = $('fil-nom').textContent = S.libelle;
        $('etat-promo').innerHTML = {ouverte: '<span class="pm-pastille succes">✓ ouverte</span>', 'fermée': '<span class="pm-pastille info">ⓘ fermée</span>', 'verrouillée': '<span class="pm-pastille info">🔒 verrouillée</span>'}[S.etat] + (S.depuis ? ` <span class="pm-discret">depuis le ${S.depuis}</span>` : '');
        $('etat-l').hidden = ro(); $('etat-choix').value = S.etat;
        $('resume').innerHTML = `${S.codeHyperplanning ? `Code Hyperplanning <code>${esc(S.codeHyperplanning)}</code>` : '<span class="pm-msg attention">⚠ code Hyperplanning à saisir</span>'} · ${S.effectif ? `${esc(S.effectif)} étudiants` : '<span class="pm-msg attention">⚠ effectif à saisir</span>'} · ${esc(S.volume.valeur)} h par semaine au plus${S.volume.propre ? '' : ` (hérité${N}: ${esc(S.volume.de)})`}`;
        pp.querySelectorAll('[data-i]').forEach((t) => { const c = t.dataset.i, v = c === 'volume' ? S.volume.propre : S[c]; t.dataset.k = `i|${c}`; t.disabled = ro(); if (t.dataset.avant === undefined || t.value.trim() === t.dataset.avant.trim()) t.value = v; if (!erreurs.has(t.dataset.k)) t.dataset.avant = v; });
        $('i-volume').placeholder = S.volume.herite; $('volume-de').textContent = S.volume.propre ? `propre à la promotion${N}; vider le champ pour hériter de ${S.volume.herite} h (${S.volume.de})` : `hérité${N}: ${S.volume.herite} h, ${S.volume.de}`;
        $('nb-modules').textContent = S.modules.length;
        $('modules').innerHTML = S.modules.map((m) => `<tr><th scope="row"><a href="${esc(urlModule(m.id))}">${esc(m.nom)}</a></th><td>${m.types.map(([t, d]) => `${esc(t)} → ${d ? `<strong>${esc(d)}</strong>` : '<span class="pm-msg bloquant">⛔ à choisir dans le module</span>'}`).join('<br>')}</td><td>${esc(m.autres || '—')}</td></tr>`).join('') || '<tr><td colspan="3" class="pm-discret">Aucun module pour l\'instant.</td></tr>';
        const b = $('b-ro'); b.hidden = !ro(); b.textContent = ro() ? nb(`ⓘ Lecture seule : ${S.lecture}`) : ''; pp.classList.toggle('pm-ro', ro()); $('etat').hidden = ro();
    }

    /** Redessine tout ; ce qui est en cours de saisie, les volets ouverts et le focus restent. */
    function dessiner(focus) {
        const a = document.activeElement, k = a?.dataset?.k, deb = a?.selectionStart, fin = a?.selectionEnd, y = scrollY, cal = pp.querySelector('.pp-cal-boite').scrollTop;
        const saisies = [...pp.querySelectorAll('[data-k][data-avant]')].filter((t) => t.value !== t.dataset.avant && !t.dataset.i).map((t) => [t.dataset.k, t.value, t.dataset.avant]);
        const volets = [...pp.querySelectorAll('details[open][data-d]')].map((x) => x.dataset.d), errs = [...erreurs];
        $('decoupages').innerHTML = S.decoupages.map(carte).join('') || '<p class="pm-discret">Aucun découpage : créez-en un par nature de séance.</p>'.replace(' :', `${N}:`);
        $('groupes-hp').innerHTML = [...new Set(S.decoupages.flatMap((d) => d.groupes.flatMap((g) => g.ids)))].map((x) => `<option value="${esc(x)}">`).join('');
        alertes(); calendrier(); reste();
        saisies.forEach(([c, v, avant]) => { const t = CSS_K(c); if (t) { t.value = v; if (erreurs.has(c)) t.dataset.avant = avant; } });
        volets.forEach((v) => { const x = pp.querySelector(`details[data-d="${v}"]`); if (x && !(conf || focus) || v[0] === 'u') x && (x.open = true); });
        errs.forEach(([c, r]) => { const t = CSS_K(c); if (t) montrer(t, r); else erreurs.delete(c); });
        pp.querySelector('.pp-cal-boite').scrollTop = cal; scrollTo(0, y);
        const c = focus ? pp.querySelector(focus) : k && CSS_K(k); if (c) { c.focus({preventScroll: !focus}); if (!focus && deb !== null && deb !== undefined && c.type === 'text') c.setSelectionRange(deb, fin); }
    }

    // ---------- actions ----------
    async function touche(quoi, corps, c) {
        const r = await agir(quoi, corps, c.apres);
        if (r.confirmer) { conf = {...c, quoi, corps, info: r.confirmer}; dessiner('.pp-confirm .pm-leger'); } else if (!r.ok) dessiner(); // la case reprend sa valeur
    }
    const nombre = (d, n, b) => touche('decoupages', {action: 'nombre', decoupage: String(d.id), avant: String(d.groupes.length), valeur: String(n)}, {genre: 'nombre', decoupage: d.id, retour: `#dec-${d.id} [data-a="${b}"]`, apres: `#dec-${d.id} [data-a="${b}"]:not(:disabled), #dec-${d.id} [data-a="plus"]`});
    pp.addEventListener('click', async (ev) => {
        const b = ev.target.closest('button, a[data-vers]'); if (!b || b.disabled) return; const x = b.dataset, d = S.decoupages.find((y) => y.id === Number(b.closest('.pp-dec')?.dataset.dec));
        if (x.a === 'plus') nombre(d, d.groupes.length + 1, 'plus');
        else if (x.a === 'moins') nombre(d, d.groupes.length - 1, 'moins');
        else if (x.a === 'supprimer') touche('decoupages', {action: 'supprimer', decoupage: String(d.id)}, {genre: 'supprimer', decoupage: d.id, retour: `#dec-${d.id} .pp-menu summary`, apres: '#nouveau [name=nom]'});
        else if (x.a === 'confirmer') { const c = conf; b.disabled = true; const r = await agir(c.quoi, {...c.corps, confirme: '1'}, c.apres); if (!r.ok) { conf = null; dessiner(c.retour); } }
        else if (x.a === 'renoncer') { const c = conf; conf = null; dessiner(c.retour); }
        else if (x.retirer) agir('decoupages', {action: 'retirer', groupe: x.groupe, valeur: x.retirer}, `[data-k="ids|${x.groupe}"]`);
        else if (x.vers) { ev.preventDefault(); const t = CSS_K(x.vers); t.scrollIntoView({block: 'center'}); if (ro()) return; t.focus({preventScroll: true}); }
        else if (x.mienne) { const t = CSS_K(x.mienne); t.dataset.avant = erreurs.get(x.mienne).actuel; t.focus(); enregistrer(t); }
        else if (x.sienne) { const t = CSS_K(x.sienne); t.value = t.dataset.avant = erreurs.get(x.sienne).actuel; montrer(t); t.focus(); }
    });
    async function ajouterId(t) {
        const v = t.value.trim(); if (!v || t.dataset.envoi === v) return; t.dataset.envoi = v;
        const r = await demander('decoupages', {action: 'ajouter', groupe: cle(t), valeur: v}), ici = CSS_K(t.dataset.k); if (!ici) return; delete ici.dataset.envoi;
        if (!r.ok) { ici.value = v; montrer(ici, r); ici.select(); return; }
        erreurs.delete(ici.dataset.k); ici.value = ''; dessiner(`[data-k="${ici.dataset.k}"]`);
    }
    pp.addEventListener('change', (ev) => {
        const t = ev.target;
        if (t.id === 'etat-choix') agir('etat', {ids: page, etat: t.value}, '#etat-choix').then((r) => { if (!r.ok) t.value = S.etat; });
        else if (t.dataset.cours) touche('semaine', {lundi: t.dataset.cours, champ: 'cours', avant: t.checked ? '0' : '1', valeur: t.checked ? '1' : '0'}, {genre: 'semaine', lundi: t.dataset.cours, retour: `[data-cours="${t.dataset.cours}"]`, apres: `[data-cours="${t.dataset.cours}"]`});
        else if (t.dataset.k && genre(t) !== 'ids') enregistrer(t);
    });
    // un identifiant s'ajoute sur Entrée ou sur un choix dans la liste, jamais en quittant le champ
    pp.addEventListener('input', (ev) => { const t = ev.target; if (!t.dataset.k?.startsWith('ids|')) return; if (!ev.inputType || ev.inputType === 'insertReplacementText') { if ([...$('groupes-hp').options].some((o) => o.value === t.value)) ajouterId(t); } else if (erreurs.has(t.dataset.k)) montrer(t); });
    pp.addEventListener('keydown', (ev) => {
        const t = ev.target;
        if (ev.key === 'Escape' && conf && t.closest('.pp-confirm')) { const c = conf; conf = null; dessiner(c.retour); return; }
        if (!t.dataset.k || t.type === 'checkbox') return;
        if (ev.key === 'Escape') { t.value = t.dataset.avant; montrer(t); t.select(); return; }
        if (genre(t) === 'ids') { if (ev.key === 'Enter') { ev.preventDefault(); ajouterId(t); } return; }
        // Entrée, flèches haut et bas : même colonne du tableau ; ailleurs, Entrée enregistre
        if (!['Enter', 'ArrowDown', 'ArrowUp'].includes(ev.key)) return; const tab = t.closest('table');
        if (!tab) { if (ev.key === 'Enter') enregistrer(t); return; }
        ev.preventDefault(); const l = [...tab.querySelectorAll(`[data-k^="${genre(t)}|"]:not(:disabled)`)], n = l[l.indexOf(t) + (ev.key === 'ArrowUp' ? -1 : 1)];
        if (n) { n.focus(); n.select(); } else enregistrer(t);
    });
    $('nouveau').addEventListener('submit', async (ev) => {
        ev.preventDefault(); const o = ev.target, v = Object.fromEntries(new FormData(o)), b = o.querySelector('[type=submit]'); if (b.disabled) return; b.disabled = true; $('n-msg').textContent = '';
        const r = await demander('decoupages', {action: 'creer', ...v}); b.disabled = false; o.querySelectorAll('[aria-invalid]').forEach((c) => c.removeAttribute('aria-invalid'));
        if (!r.ok) { $('n-msg').textContent = nb(`⛔ ${r.erreur}`); const c = o.elements[r.champ]; if (c) { c.setAttribute('aria-invalid', 'true'); c.focus(); } return; }
        o.elements.nom.value = ''; dessiner(`#dec-${r.cree} .pp-id-ajout`); toast(r.message, r.annuler);
    });
    addEventListener('beforeunload', (ev) => { if (erreurs.size || [...pp.querySelectorAll('.pp-id-ajout')].some((t) => t.value.trim())) ev.preventDefault(); });

    // semestre et étape choisis : l'entête change, la page se recharge et garde le message avec « Annuler »
    const recharger = (r) => { try { sessionStorage.setItem('planif-promo-message', JSON.stringify([S.id, r.message, r.annuler])); } catch (e) { /* stockage indisponible */ } location.reload(); };
    $('completer')?.addEventListener('click', async () => {
        const c = $('i-etape'); if (!c.value) { toast('Choisissez une étape dans la liste.'); c.focus(); return; } const [s, etape] = c.value.split('|'), b = $('completer'); b.disabled = true;
        const r = await demander('completer', {id: page, s, etape}); b.disabled = false; if (r.ok) recharger(r); else toast(r.erreur);
    });

    dessiner();
    try { const m = JSON.parse(sessionStorage.getItem('planif-promo-message')); sessionStorage.removeItem('planif-promo-message'); if (m?.[0] === S.id) toast(m[1], m[2]); } catch (e) { /* stockage indisponible */ }
    try { const o = sessionStorage.getItem('planif-promo-onglet'); if (o && $(o)) ouvrir($(o)); } catch (e) { /* stockage indisponible */ }
})();
