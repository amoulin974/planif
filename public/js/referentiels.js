/* Administration › Référentiels (UC-18 ; 1.5.1, 1.5.2, 1.5.4, 1.5.5), repris du wireframe /wireframes/referentiels de l'analyse.
   Chaque champ s'enregistre seul, avec la valeur qu'on avait sous les yeux (data-avant) : si elle a changé entre-temps,
   le serveur refuse et l'écran propose de choisir (T1). Coefficients (1.5.3) : itération 5. */
(() => {
    const {$, N, esc, nb, pl, nbr, opt} = PL, racine = $('ecran'), D = PL.donnees();
    const ONGLETS = [['poles', 'Pôles'], ['statuts', 'Statuts'], ['types', 'Types d\'enseignement'], ['salles', 'Types de salle']];
    const GENRES = {poles: 'pole', statuts: 'statut', salles: 'salle'};
    const u0 = new URLSearchParams(location.search);
    let S = D.etat, o = ONGLETS.some(([k]) => k === u0.get('onglet')) ? u0.get('onglet') : S.admin ? 'statuts' : 'poles';
    let form = String((S.formations.find((x) => String(x.id) === u0.get('formation')) || S.formations.find((x) => x.modif && x.poles.length) || S.formations.find((x) => x.modif) || S.formations[0])?.id ?? ''), aj = null, erreur = '', suppr = null, conflit = null;
    const F = () => S.formations.find((x) => String(x.id) === form);
    const liste = () => o === 'poles' ? F()?.poles ?? [] : S[o], par = (k) => liste().find((x) => x.cle === k);
    const droit = () => !S.close && (o === 'poles' ? !!F()?.modif : S.admin), dis = () => droit() ? '' : ' disabled';
    const envoyer = async (quoi, corps) => { const r = await PL.envoyer(D.urls[quoi], {annee: D.etat.annee, ...corps}, D.jeton); if (r.ok) S = r.etat; return r; };

    // ---------- cellules ----------
    const txt = (c, x, cl, lib, v = x[c], plus = '', ok = droit()) => `<input class="${cl}" data-c="${c}" data-k="${c}|${x.cle}" data-avant="${esc(v)}" value="${esc(['obligation', 'plafond'].includes(c) ? nbr(v) : v)}" aria-label="${esc(lib)}, ${esc(x.nom)}"${plus}${ok ? '' : ' disabled'}>`;
    const coche = (c, x, lib) => `<input type="checkbox" data-a="coche|${c}|${x.cle}" data-k="${c}|${x.cle}"${x[c] === '1' ? ' checked' : ''} aria-label="${esc(lib)}, ${esc(x.nom)}"${dis()}>`;
    const utilise = (x) => x.sert > 0 || x.droits > 0;
    // utilisé : se désactive ; jamais utilisé : se supprime, après confirmation
    const bouton = (a, x, t, cl = '') => `<button type="button" class="pm-btn pm-petit${cl}" data-a="${a}|${x.cle}" data-k="${a}|${x.cle}" aria-label="${t} ${esc(x.nom)}">${t}</button>`;
    function fin(x) {
        const off = '<span class="pm-pastille neutre">ⓘ désactivé</span>';
        if (!droit()) return `<td>${x.desactive ? off : ''}</td>`;
        if (suppr === x.cle) return `<td class="en-d">${bouton('supprimer', x, 'Supprimer', ' pm-danger')} <button type="button" class="pm-btn pm-petit" data-a="garder|${x.cle}">Annuler</button></td>`;
        return `<td class="en-d">${x.desactive ? `${off} ${bouton('activer', x, 'Réactiver')}` : o === 'types' || utilise(x) ? bouton('desactiver', x, 'Désactiver') : bouton('demander', x, 'Supprimer…', ' pm-danger')}</td>`;
    }
    const tetes = (l) => l.map((t) => { const [lib, d, i] = [].concat(t); return `<th scope="col"${d ? ` class="${d}"` : ''}${i ? ` title="${esc(i)}"` : ''}>${lib ? esc(lib) : '<span class="pm-sr">Action</span>'}</th>`; }).join('');
    const table = (tete, corps, avant = '') => corps ? `<div class="lm-boite"><table class="lm-table en-lecture"><thead>${avant}<tr${avant ? ' class="i3-sous"' : ''}>${tetes(tete)}</tr></thead><tbody>${corps}</tbody></table></div>` : '<p class="pm-discret">Aucun pour l\'instant.</p>';
    const off = (x) => x.desactive ? ' class="i3-off"' : '', nom = (x, max) => `<th scope="row">${txt('nom', x, 'i3-l', 'Libellé', x.nom, ` maxlength="${max}"`)}</th>`;
    const sert = (x, m) => `<td class="en-d pm-discret">${x.sert ? pl(x.sert, ...m) : x.droits ? pl(x.droits, 'droit donné', 'droits donnés') : 'jamais utilisé'}</td>`;
    // rien n'est créé avant que le nom soit saisi
    const plus = (t, max) => !droit() ? '' : aj !== null ? `<form class="en-panneau" id="f-ajout" autocomplete="off"><div class="en-ligne"><label>Libellé <input name="nom" value="${esc(aj)}" maxlength="${max}" style="width: 260px"></label><button type="submit" class="pm-btn pm-principal">Ajouter</button><button type="button" class="pm-btn" data-a="ajout">Annuler</button></div>${erreur ? `<p class="en-err" role="alert">⛔ ${nb(esc(erreur))}</p>` : ''}</form>` : `<div class="i3-bas"><button type="button" class="pm-btn" data-a="ajout" data-k="ajout">+ ${t}</button></div>`;
    const PERS = ['personne', 'personnes'], MODS = ['module', 'modules'], USAGE = ['Utilisé, toutes années', 'en-d'];
    const durees = (x) => x.durees.split(';').filter(Boolean);

    // ---------- onglets ----------
    const VUES = {
        poles: () => `<div class="i3-barre"><label>Formation <select id="f-form" data-k="f-form">${opt(S.formations.map((x) => [x.id, x.nom]), form)}</select></label><span class="pm-discret">Les pôles servent au suivi du budget et aux droits.</span></div>${table(['Pôle', 'Couleur', ['Groupe de pôles', '', 'Facultatif : réunit plusieurs pôles dans le suivi du budget'], USAGE, ''], liste().map((x) => `<tr${off(x)}>${nom(x, 60)}<td><span class="i3-couleur" style="${x.couleur ? `background: var(--pl-type-${x.couleur})` : 'visibility: hidden'}"></span><select data-c="couleur" data-k="couleur|${x.cle}" data-avant="${x.couleur}" aria-label="Couleur, ${esc(x.nom)}"${dis()}>${opt([1, 2, 3, 4, 5, 6, 7, 8].map((c) => [c, `couleur ${c}`]), x.couleur, 'aucune')}</select></td><td>${txt('groupe', x, 'i3-l', 'Groupe de pôles', x.groupe, ' list="groupes" maxlength="60" placeholder="aucun"')}</td>${sert(x, MODS)}${fin(x)}</tr>`).join(''))}<datalist id="groupes">${[...new Set(liste().map((x) => x.groupe).filter(Boolean))].map((g) => `<option value="${esc(g)}">`).join('')}</datalist>${F() ? plus('Ajouter un pôle', 60) : ''}`,
        statuts: () => `${table(['Statut', ['Obligation (h)', 'en-d', `Heures équivalent TD dues en ${S.annee}`], ['Plafond (h)', 'en-d', 'Sans dérogation ; vide : pas de plafond'], ['Permanent', 'i3-centre', 'Pour un non-permanent, le prévisionnel déclaré ne peut pas être dépassé au paiement'], ['Dans le budget', 'i3-centre'], ['Sur facture', 'i3-centre'], USAGE, ''], S.statuts.map((x) => `<tr${off(x)}>${nom(x, 60)}<td class="en-d">${txt('obligation', x, `i3-n${x.obligation === '' ? ' en-manque' : ''}`, 'Obligation', x.obligation, ' inputmode="decimal" placeholder="à saisir"')}</td><td class="en-d">${txt('plafond', x, 'i3-n', 'Plafond', x.plafond, ' inputmode="decimal" placeholder="aucun"')}</td><td class="i3-centre">${coche('permanent', x, 'Permanent')}</td><td class="i3-centre">${coche('budget', x, 'Compté dans le budget')}</td><td class="i3-centre">${coche('facture', x, 'Payé sur facture')}</td>${sert(x, PERS)}${fin(x)}</tr>`).join(''), `<tr><th></th><th scope="colgroup" colspan="2" class="i3-centre">Année ${esc(S.annee)}</th><th scope="colgroup" colspan="3" class="i3-centre">Toutes les années</th><th colspan="2"></th></tr>`)}${plus('Ajouter un statut', 60)}`,
        types: () => `${table(['Type', 'Abrégé', ['Durées standard', '', 'Proposées dans l\'entête d\'un module ; la première est choisie d\'office'], ['Regroupé avec', '', 'Pour l\'affichage des services ; ne change ni la grille ni le paiement'], USAGE, ''], S.types.map((x) => { const l = durees(x); return `<tr${off(x)}><th scope="row">${esc(x.nom)}</th><td>${esc(x.abrege)}</td><td><span class="i3-puces">${l.map((v, i) => `<span class="i3-puce">${nbr(v)} h${droit() ? `<button type="button" data-a="duree|${x.cle}|${i}" aria-label="Retirer ${nbr(v)} h, ${esc(x.nom)}">×</button>` : ''}</span>`).join('')}${droit() ? `<input class="i3-n" data-c="durees" data-k="durees|${x.cle}" data-avant="${esc(x.durees)}" inputmode="decimal" placeholder="+ h" style="text-align: left" aria-label="Ajouter une durée en heures, ${esc(x.nom)}">` : ''}</span></td><td><select data-c="avec" data-k="avec|${x.cle}" data-avant="${x.avec}" aria-label="Regroupé avec, ${esc(x.nom)}"${dis()}>${opt(S.types.filter((y) => y !== x && (!y.desactive || y.cle === x.avec)).map((y) => [y.cle, y.desactive ? `${y.nom} (désactivé)` : y.nom]), x.avec, 'aucun')}</select></td>${sert(x, MODS)}${fin(x)}</tr>`; }).join(''))}<p class="pm-discret">${nb('ⓘ Ces quatre types sont ceux de la grille et des maquettes : pour l\'instant, on n\'en ajoute pas, on ne les renomme pas et on ne les supprime pas.')}</p>`,
        salles: () => `${table(['Type de salle', ['Code Hyperplanning', '', 'Famille de salles'], ...S.lieux.map((l) => [l.nom, 'en-d']), USAGE, ''], S.salles.map((x) => `<tr${off(x)}>${nom(x, 40)}<td>${txt('hp', x, 'i3-c', 'Code Hyperplanning', x.hp, ' maxlength="30" placeholder="facultatif"')}</td>${S.lieux.map((l) => { const h = l.parent && x.nombres[l.parent]; return `<td class="en-d">${txt(`nombre-${l.cle}`, x, 'i3-n', `Nombre de salles, ${l.nom}${h ? `, sinon ${h} comme la composante` : ''}`, x.nombres[l.cle] ?? '', ` inputmode="numeric" maxlength="4" placeholder="${h || '—'}"`, l.modif && !S.close)}</td>`; }).join('')}${sert(x, MODS)}${fin(x)}</tr>`).join(''), S.lieux.length ? `<tr><th colspan="2"></th><th scope="colgroup" colspan="${S.lieux.length}" class="i3-centre">Nombre de salles en ${esc(S.annee)}</th><th colspan="2"></th></tr>` : '')}${plus('Ajouter un type de salle', 40)}<p class="pm-discret">${nb('Le nombre saisi pour la composante vaut pour ses départements, sauf pour ceux qui ont le leur. Il sert au contrôle de l\'occupation. La salle précise se choisit dans Hyperplanning.')}</p>`,
    };
    const PORTEES = {poles: 'un changement vaut partout.', statuts: `le libellé et les trois cases valent partout ; l'obligation et le plafond, pour ${S.annee} seulement.`, types: 'un changement vaut partout.', salles: `le libellé et le code valent partout ; les nombres de salles, pour ${S.annee} seulement.`};
    function dessin() {
        const nombres = o === 'salles' && S.lieux.some((l) => l.modif);
        PL.lecture(!droit() && !S.close, o === 'poles' ? 'il faut la modification en planification sur la formation.' : nombres ? 'réservé aux administrateurs, sauf les nombres de salles de vos départements.' : 'réservé aux administrateurs.'); $('etat').hidden = S.close || (!droit() && !nombres);
        $('contenu').innerHTML = `<div class="i3-onglets" role="tablist" aria-label="Référentiels">${ONGLETS.map(([k, l]) => `<button type="button" role="tab" id="o-${k}" aria-selected="${k === o}" aria-controls="p-ref" tabindex="${k === o ? 0 : -1}" data-a="onglet|${k}" data-k="o|${k}">${esc(l)}</button>`).join('')}</div>
            <div role="tabpanel" id="p-ref" aria-labelledby="o-${o}"><p class="pm-discret"><strong>${['poles', 'types'].includes(o) ? 'Toutes les années' : 'Portée'}</strong>${nb(` : ${esc(PORTEES[o])} ${o === 'types' ? 'Un type qui ne sert plus se désactive.' : 'Un élément déjà utilisé se désactive ; jamais utilisé, il se supprime.'}`)}</p>${VUES[o]()}</div>`;
    }

    // ---------- enregistrer ----------
    // non : montrer un refus sous la ligne ; un conflit propose de choisir
    function refus(t, r, renvoyer) {
        if (!t?.isConnected) { X.noter(`⛔ ${esc(r.erreur)}`); $('etat').textContent = 'Pas enregistré'; return X.dessiner(); }
        if (r.statut === 409 && r.actuel !== undefined) {
            PL.erreur(t, `${esc(r.erreur)} Valeur enregistrée : « ${esc(r.actuelNom) || 'vide'} ».`);
            conflit = {t, actuel: r.actuel, renvoyer};
            $('i3-err').insertAdjacentHTML('afterend', ' <button type="button" class="pm-btn pm-petit" data-a="mienne">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-a="sienne">Prendre l\'autre</button>');
        } else PL.erreur(t, esc(r.erreur));
    }
    async function champ(objet, c, avant, valeur, t, dit) {
        const r = await envoyer('champ', {objet, champ: c, avant, valeur});
        if (!r.ok) { X.apres(() => refus(t, r, (a) => champ(objet, c, a, valeur, t, dit))); return false; }
        X.noter(dit || '', dit && dit !== 'Annulé.' ? () => champ(objet, c, valeur, avant, null, 'Annulé.') : null);
        X.apres(X.dessiner);
        return true;
    }
    async function etatDe(objet, desactive) {
        const x = par(objet), r = await envoyer('desactiver', {objet, desactive});
        X.noter(!r.ok ? `⛔ ${esc(r.erreur)}` : desactive === '0' ? `✓ ${esc(x.nom)} : de nouveau proposé.` : `✓ ${esc(x.nom)} : n'est plus proposé. ${!utilise(x) ? '' : o === 'statuts' ? `Les personnes qui ont ce statut (${x.sert}) le gardent.` : 'Les modules et les années qui l\'utilisent le gardent.'}`, r.ok ? () => etatDe(objet, desactive === '1' ? '0' : '1') : null);
        if (!r.ok) $('etat').textContent = 'Pas enregistré';
        X.dessiner(`[data-k="${desactive === '1' ? 'activer' : 'desactiver'}|${objet}"]`);
    }
    const adresse = () => { const u = new URL(location); u.searchParams.set('onglet', o); if (o === 'poles') u.searchParams.set('formation', form); else u.searchParams.delete('formation'); history.replaceState(null, '', u); };
    const aller = (k, f) => { o = k; aj = null; erreur = ''; suppr = null; X.taire(); adresse(); X.dessiner(f || `#o-${k}`); };
    const X = PL.ecran({racine, lire: () => ({}), remettre: (annuler) => annuler(), dessin, actions: {
        onglet: (k) => aller(k),
        coche: (a, b) => { const [c, k] = a.split('|'), x = par(k), v = b.checked ? '1' : '0'; champ(k, c, x[c], v, b, c === 'permanent' && x.sert ? `${esc(x.nom)} : ${v === '1' ? 'permanent, le paiement pourra dépasser le prévisionnel déclaré' : 'non permanent, le paiement ne pourra pas dépasser le prévisionnel déclaré'}.` : ''); },
        ajout: () => { aj = aj === null ? '' : null; erreur = ''; X.taire(); X.dessiner(aj === '' ? '#f-ajout [name=nom]' : '[data-a="ajout"]'); },
        desactiver: (k) => etatDe(k, '1'), activer: (k) => etatDe(k, '0'),
        demander: (k) => { suppr = k; X.taire(); X.dessiner(`[data-a="garder|${k}"]`); },
        garder: (k) => { suppr = null; X.dessiner(`[data-k="demander|${k}"]`); },
        supprimer: async (k) => { const n = par(k).nom, r = await envoyer('supprimer', {objet: k}); suppr = null; X.noter(r.ok ? `${esc(n)} : supprimé.` : `⛔ ${esc(r.erreur)}`); if (!r.ok) $('etat').textContent = 'Pas enregistré'; X.dessiner('[data-a="ajout"]'); },
        duree: (a) => { const [k, i] = a.split('|'), x = par(k), l = durees(x), [v] = l.splice(Number(i), 1), t = racine.querySelector(`[data-k="durees|${k}"]`); champ(k, 'durees', x.durees, l.join(';'), t, `${esc(x.nom)} : ${nbr(v)} h n'est plus proposé. Les modules qui l'utilisent le gardent.`).then((ok) => ok && t.isConnected && t.focus()); },
        // conflit : garder la mienne en connaissance de cause, ou prendre celle qui est enregistrée
        mienne: () => { const c = conflit; conflit = null; PL.erreur(); c.renvoyer(c.actuel); },
        sienne: () => { adresse(); location.reload(); },
    }});
    racine.addEventListener('change', (ev) => {
        const t = ev.target, c = t.dataset.c;
        if (t.id === 'f-form') { form = t.value; aj = null; suppr = null; X.taire(); adresse(); return X.apres(X.dessiner); }
        if (!c) return;
        const k = t.dataset.k.split('|')[1], x = par(k), avant = t.dataset.avant; let v = t.value.trim();
        if (c === 'durees') { if (!v) return PL.erreur(); v = `${x.durees};${v}`; }
        else if (v === avant || (['obligation', 'plafond'].includes(c) && v === nbr(avant))) return PL.erreur();
        const h = (y) => y === '' ? 'aucun' : `${nbr(y.replace(',', '.'))} h`;
        champ(k, c, avant, v, t, c === 'obligation' || c === 'plafond' ? `✓ ${c === 'obligation' ? 'Obligation' : 'Plafond'}, ${esc(x.nom)} : ${avant === '' && c === 'obligation' ? 'à saisir' : h(avant)} → ${esc(h(v))}, en ${S.annee}.` : c === 'nom' && utilise(x) ? '✓ Le nouveau libellé s\'affiche partout, dans toutes les années.' : '');
    });
    // flèches gauche et droite entre les onglets
    racine.addEventListener('keydown', (ev) => { const b = ev.target.closest('[role=tab]'); if (!b || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(ev.key)) return; ev.preventDefault(); const l = ONGLETS.map(([k]) => k), i = l.indexOf(o); aller({ArrowRight: l[(i + 1) % l.length], ArrowLeft: l[(i + l.length - 1) % l.length], Home: l[0], End: l.at(-1)}[ev.key]); });
    racine.addEventListener('input', (ev) => { if (ev.target.closest('#f-ajout')) aj = ev.target.value; });
    racine.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && ev.target.closest('#f-ajout')) { aj = null; erreur = ''; X.dessiner('[data-a="ajout"]'); } });
    racine.addEventListener('submit', async (ev) => {
        ev.preventDefault(); const b = ev.target.querySelector('[type=submit]'); if (b.disabled) return; b.disabled = true;
        const n = aj.trim(), r = await envoyer('creer', {genre: GENRES[o], nom: n, formation: o === 'poles' ? form : ''});
        if (!r.ok) { erreur = r.erreur; return X.dessiner('#f-ajout [name=nom]'); }
        aj = null; erreur = ''; X.noter(`✓ ${esc(n)} : ajouté.`); X.dessiner(`[data-k="nom|${r.cree}"]`);
    });
    PL.colonnes(racine);
    X.dessiner();
})();
