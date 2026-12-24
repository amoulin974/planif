/* Formations › Maquettes (UC-33) : maquettes de chaque formation ; création à vide ou par copie, caractéristiques, suppression.
   Chaque caractéristique s'enregistre seule, avec la valeur qu'on avait sous les yeux (T1). */
(() => {
    const {$, N, esc, nb, pl} = PL, D = PL.donnees(), racine = $('mql');
    let S = D.etat, ouvert = null, msg = '', sale = false;
    const url = (quoi, id) => D.urls[quoi].replace(D.modele, id);
    const maquette = (id) => S.formations.flatMap((f) => f.maquettes).find((m) => String(m.id) === String(id));

    const champ = (m, k, lib, aide = '', plus = '') => `<label>${lib}<input name="${k}" data-champ="${k}" data-avant="${esc(m[k])}" value="${esc(m[k])}" ${plus}>${aide ? `<span class="en-aide">${aide}</span>` : ''}</label>`;
    const commune = (m) => `${champ(m, 'nom', 'Nom', '', 'maxlength="80"')}${champ(m, 'version', 'Version', '', 'inputmode="numeric" maxlength="4"')}${champ(m, 'premiereAnnee', 'Première année d\'application', `indicative${N}: la maquette d'un semestre se choisit chaque année`, 'maxlength="9" placeholder="2026-2027"')}${champ(m, 'lien', 'Lien vers le document voté', 'facultatif', 'type="url" maxlength="255" placeholder="https://"')}`;
    const contenu = (m) => `${champ(m, 'parcours', 'Parcours', `séparés par des virgules${N}; vide s'il n'y en a pas`, 'placeholder="A, D"')}<label>Compétences<textarea name="competences" data-champ="competences" data-avant="${esc(m.competences)}" rows="4">${esc(m.competences)}</textarea><span class="en-aide">une par ligne${N}; chaque nouvelle étape reçoit une UE par compétence</span></label>`;
    const err = '<div class="en-err" role="alert" hidden></div>';
    // caractéristiques : enregistrées une à une
    const panneau = (m) => `<div class="en-panneau" data-id="${m.id}"><div class="en-tete"><h3>Caractéristiques</h3><button type="button" class="pm-btn pm-petit" data-a="fermer">Fermer</button></div><div class="en-champs">${commune(m)}${contenu(m)}</div>${err}</div>`;
    function creation(f) {
        const v = Math.max(0, ...f.maquettes.map((m) => Number(m.version))) + 1, m = {nom: '', version: String(v), premiereAnnee: S.annee, lien: '', parcours: '', competences: ''};
        return `<form class="en-panneau" id="creer" data-formation="${f.id}" autocomplete="off" novalidate><div class="en-tete"><h3>Créer une maquette</h3></div><div class="en-champs">
            <label>Départ<select name="copie">${PL.opt(f.maquettes.map((x) => [x.id, `copie de « ${x.nom} »`.replace(/« | »/g, (g) => g.replace(' ', N))]), '', 'maquette vide')}</select><span class="en-aide">une copie garde les étapes, les modules et les heures${N}; l'original ne change pas</span></label>
            ${commune(m).replace(/data-champ="\w+" data-avant="[^"]*" /g, '')}</div><div class="en-champs" id="vide">${contenu(m).replace(/data-champ="\w+" data-avant="[^"]*" ?/g, '')}</div>${err}
            <div class="en-ligne"><button type="submit" class="pm-btn pm-principal">Créer</button><button type="button" class="pm-btn" data-a="fermer">Annuler</button></div></form>`;
    }
    function suivie(m) {
        const l = {}; m.suiviePar.forEach((p) => { (l[p.annee] = l[p.annee] || []).push(p.nom); });
        return Object.entries(l).map(([a, n]) => `<span class="pm-discret">${esc(a)}${N}:</span> ${esc(n.join(', '))}`).join('<br>') || '<span class="pm-discret">aucune promotion</span>';
    }
    const ligne = (f) => (m) => `<tr><th scope="row"><a href="${url('voir', m.id)}">${esc(m.nom)}</a></th><td>${esc(m.version)}</td><td>${esc(m.etat)}</td><td>${esc(m.premiereAnnee) || '<span class="pm-discret">—</span>'}</td><td>${esc(m.parcours) || '<span class="pm-discret">aucun</span>'}</td><td>${m.etapes.length ? `<span title="${esc(m.etapes.join(', '))}">${pl(m.etapes.length, 'étape', 'étapes')}</span>` : '<span class="pm-discret">à remplir</span>'}</td><td class="mql-large">${suivie(m)}</td>
        <td><span class="en-actions">${m.lien ? `<a class="pm-btn pm-petit" href="${esc(m.lien)}" target="_blank" rel="noopener noreferrer" aria-label="${esc(`Document voté, ${m.nom} (nouvel onglet)`)}">Document</a>` : ''}${f.modif ? `<button type="button" class="pm-btn pm-petit" data-a="modifier|${m.id}" aria-expanded="${ouvert === `m${m.id}`}" aria-label="${esc(`Modifier ${m.nom}`)}">Modifier</button><button type="button" class="pm-btn pm-petit" data-a="supprimer|${m.id}" aria-label="${esc(`Supprimer ${m.nom}`)}">Supprimer</button>` : ''}</span></td></tr>
        ${ouvert === `m${m.id}` ? `<tr class="mql-panneau"><td colspan="8">${panneau(m)}</td></tr>` : ouvert?.id === m.id ? `<tr class="mql-panneau"><td colspan="8">${suppression(m)}</td></tr>` : ''}`;
    const suppression = (m) => `<div class="en-panneau" role="group" aria-label="${esc(`Supprimer ${m.nom}`)}">${ouvert.liste ? `<p><strong>${nb(esc(ouvert.t))}</strong></p><ul>${ouvert.liste.map((x) => `<li>${esc(x)}</li>`).join('')}</ul><button type="button" class="pm-btn" data-a="fermer">Fermer</button>` : `<div class="en-ligne"><span>${nb(`Supprimer « ${esc(m.nom)} » et tout son contenu ?`)}</span><button type="button" class="pm-btn pm-danger" data-a="confirmer|${m.id}">Supprimer</button><button type="button" class="pm-btn" data-a="fermer">Annuler</button></div>${err}`}</div>`;

    function dessiner(focus) {
        PL.lecture(!S.formations.some((f) => f.modif), S.close ? 'l\'année de travail est close.' : 'vous n\'avez la modification sur aucune formation.');
        $('contenu').innerHTML = S.formations.map((f) => `<section aria-labelledby="f-${f.id}"><h2 id="f-${f.id}">${esc(f.nom)}${f.modif ? `<button type="button" class="pm-btn" data-a="creer|${f.id}" aria-label="${esc(`Créer une maquette, ${f.nom}`)}">+ Créer une maquette</button>` : ''}</h2>${ouvert === `c${f.id}` ? creation(f) : ''}
            ${f.maquettes.length ? `<div class="lm-boite"><table class="lm-table"><thead><tr><th scope="col">Maquette</th><th scope="col">Version</th><th scope="col">État</th><th scope="col">Première année</th><th scope="col">Parcours</th><th scope="col">Étapes</th><th scope="col">Suivie par</th><th scope="col"><span class="pm-sr">Actions</span></th></tr></thead><tbody>${f.maquettes.map(ligne(f)).join('')}</tbody></table></div>` : '<p class="pm-discret">Aucune maquette.</p>'}</section>`).join('') || '<p>Aucune formation dans votre périmètre.</p>';
        $('message').hidden = !msg; $('message').textContent = nb(msg);
        if (focus) document.querySelector(focus)?.focus();
    }
    function erreur(zone, r, c, suite = '') {
        const z = zone.querySelector('.en-err'); z.hidden = !r; z.innerHTML = r ? `⛔ ${nb(esc(r.erreur))}${suite}` : '';
        zone.querySelectorAll('[aria-invalid]').forEach((x) => x.removeAttribute('aria-invalid')); if (r && c) c.setAttribute('aria-invalid', 'true');
    }

    async function enregistrer(t) {
        const zone = t.closest('.en-panneau'), id = zone.dataset.id, k = t.dataset.champ, v = t.value.trim(), avant = t.dataset.avant;
        if (v === avant) { t.value = avant; erreur(zone, null); return; }
        if (t.dataset.envoi === v) return; // Entrée puis « change » : un seul envoi
        t.dataset.envoi = v;
        const r = await PL.envoyer(url('champ', id), {champ: k, avant, valeur: v}, D.jeton);
        delete t.dataset.envoi;
        if (r.ok) {
            S = r.etat; t.dataset.avant = maquette(id)[k]; if (t.value.trim() === v) t.value = t.dataset.avant; erreur(zone, null);
            // seule la ligne du tableau change : le champ où l'on tape déjà la suite n'est pas redessiné
            const f = S.formations.find((x) => x.maquettes.some((m) => String(m.id) === id)), tmp = document.createElement('tbody'); tmp.innerHTML = ligne(f)(maquette(id)); zone.closest('tr').previousElementSibling.replaceWith(tmp.rows[0]);
            return;
        }
        if (!t.isConnected) { msg = `${maquette(id)?.nom || 'Maquette'} : ${r.erreur} Pas enregistré.`; dessiner(); return; }
        const conflit = r.statut === 409 && r.actuel !== undefined;
        erreur(zone, r, t, conflit ? ` ${nb(`Valeur enregistrée : « ${esc(r.actuel) || 'vide'} ».`)} <button type="button" class="pm-btn pm-petit" data-a="mienne|${k}">Garder la mienne</button> <button type="button" class="pm-btn pm-petit" data-a="sienne|${k}">Prendre l'autre</button>` : ' Pas enregistré.');
        if (conflit) t.dataset.actuel = r.actuel;
    }

    const ACTIONS = {
        creer: (id) => { ouvert = `c${id}`; msg = ''; sale = false; dessiner('#creer [name=nom]'); },
        modifier: (id) => { ouvert = ouvert === `m${id}` ? null : `m${id}`; msg = ''; dessiner(ouvert ? '.en-panneau [name=nom]' : `[data-a="modifier|${id}"]`); },
        fermer: () => { const o = ouvert; ouvert = null; sale = false; dessiner(o?.id ? `[data-a="supprimer|${o.id}"]` : o[0] === 'c' ? `[data-a="creer|${o.slice(1)}"]` : `[data-a="modifier|${o.slice(1)}"]`); },
        supprimer: (id) => { ouvert = {id: Number(id)}; msg = ''; dessiner('.en-panneau [data-a="fermer"]'); },
        confirmer: async (id) => {
            const r = await PL.envoyer(url('supprimer', id), {}, D.jeton);
            if (r.ok) { S = r.etat; ouvert = null; msg = r.message; dessiner('#titre'); return; }
            ouvert = {id: Number(id), t: r.erreur, liste: r.liste || []}; dessiner('.en-panneau [data-a="fermer"]');
        },
        mienne: (k) => { const t = racine.querySelector(`[data-champ="${k}"]`); t.dataset.avant = t.dataset.actuel; enregistrer(t); t.focus(); },
        sienne: (k) => { const t = racine.querySelector(`[data-champ="${k}"]`); t.value = t.dataset.avant = t.dataset.actuel; erreur(t.closest('.en-panneau'), null); $('etat').textContent = ''; t.focus(); },
    };
    racine.addEventListener('click', (ev) => { const b = ev.target.closest('button[data-a]'); if (!b) return; const [a, x] = b.dataset.a.split('|'); ACTIONS[a](x); });
    racine.addEventListener('input', (ev) => { if (ev.target.closest('#creer')) sale = true; });
    racine.addEventListener('change', (ev) => { const t = ev.target; if (t.dataset.champ) enregistrer(t); if (t.name === 'copie') $('vide').hidden = !!t.value; });
    racine.addEventListener('keydown', (ev) => {
        const t = ev.target;
        if (t.dataset.champ && ev.key === 'Enter' && t.tagName === 'INPUT') enregistrer(t);
        if (ev.key !== 'Escape' || !t.closest('.en-panneau')) return;
        if (t.dataset.champ && t.value !== t.dataset.avant) { t.value = t.dataset.avant; erreur(t.closest('.en-panneau'), null); } else if (!sale) ACTIONS.fermer();
    });
    racine.addEventListener('submit', async (ev) => {
        ev.preventDefault(); const f = ev.target, b = f.querySelector('[type=submit]'); if (b.disabled) return;
        b.disabled = true;
        const r = await PL.envoyer(D.urls.creer, {formation: f.dataset.formation, ...Object.fromEntries(new FormData(f))}, D.jeton);
        if (r.ok) { sale = false; location.href = r.url; return; }
        b.disabled = false; const c = f.elements[r.champ]; erreur(f, r, c); c?.focus();
    });
    addEventListener('beforeunload', (ev) => { if (sale) ev.preventDefault(); });
    dessiner();
})();
