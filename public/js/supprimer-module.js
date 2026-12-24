/* Supprimer un module (3.3.1) depuis son écran : la confirmation montre la planification perdue, relue au serveur à l'ouverture.
   Si elle change avant la confirmation, le serveur refuse et l'écran montre la nouvelle (T1). */
(() => {
    const $ = (id) => document.getElementById(id), D = $('suppr'), N = '\u00a0';
    const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const nb = (t) => String(t).replace(/ ([:;?!»])/g, N + '$1').replace(/« /g, '«' + N);
    const pl = (n, un, des) => `${String(n).replace('.', ',')} ${n > 1 ? des : un}`;
    let perte = null;
    const erreur = (t) => { $('suppr-err').hidden = !t; $('suppr-err').textContent = t ? nb(`⛔ ${t}`) : ''; };
    function montrer(p) {
        perte = p; const l = [];
        if (p.seances) l.push(`<strong>${pl(p.seances, 'séance planifiée', 'séances planifiées')}</strong> sur ${pl(p.semaines, 'semaine', 'semaines')}`);
        if (p.enseignants.length) l.push(`${pl(p.enseignants.length, 'enseignant', 'enseignants')}${N}: ${p.enseignants.map(esc).join(', ')}`);
        if (p.remarques) l.push(`les remarques de ${pl(p.remarques, 'semaine', 'semaines')}`);
        $('suppr-perte').innerHTML = `${l.length ? `<p>Sa planification est perdue avec lui${N}:</p><ul>${l.map((x) => `<li>${x}</li>`).join('')}</ul>` : '<p>Il n\'a ni séance, ni enseignant, ni remarque.</p>'}<p>Il n'y a pas d'archive${N}: la suppression ne s'annule pas.</p>`;
        $('suppr-oui').disabled = false;
    }
    async function appel(url, corps) {
        try {
            const r = await fetch(url, corps ? {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': D.dataset.jeton}, body: JSON.stringify(corps)} : {});
            const d = await r.json().catch(() => ({}));
            return r.ok ? {ok: true, ...d} : {...d, ok: false, erreur: r.status === 404 ? 'Ce module n\'existe plus : revenez à la liste des modules.' : d.erreur || 'Le serveur a refusé : rechargez la page.'};
        } catch (e) { return {ok: false, erreur: 'Le serveur ne répond pas : rien n\'est supprimé.'}; }
    }
    $('suppr-btn').addEventListener('click', async () => {
        erreur(''); perte = null; $('suppr-oui').disabled = true; $('suppr-perte').innerHTML = '<p>Lecture de la planification…</p>';
        D.showModal(); $('suppr-titre').focus();
        const r = await appel(D.dataset.perte); if (r.ok) montrer(r.perte); else { $('suppr-perte').innerHTML = ''; erreur(r.erreur); }
    });
    $('suppr-non').addEventListener('click', () => D.close());
    D.addEventListener('close', () => $('suppr-btn').focus());
    // les touches de la grille ne doivent pas agir pendant la confirmation
    D.addEventListener('keydown', (e) => e.stopPropagation());
    $('suppr-oui').addEventListener('click', async () => {
        $('suppr-oui').disabled = true; erreur('');
        const r = await appel(D.dataset.supprimer, {perte});
        if (r.ok) { location.href = D.dataset.liste; return; }
        if (r.perte) montrer(r.perte);
        erreur(r.erreur);
    });
})();
