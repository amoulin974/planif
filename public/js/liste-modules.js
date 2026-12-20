// Liste des modules (UC-34 ; 3.1.1, 3.1.3) : filtres, tri et regroupement dans le navigateur,
// enregistrés sur le serveur à chaque changement pour être retrouvés à la connexion suivante.
(() => {
    const $ = (id) => document.getElementById(id);
    const N = '\u00a0';
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const fmt = (x) => String(Math.round(x * 10) / 10).replace('.', ',');
    const {lignes, filtres: initial, jeton, urlFiltres} = JSON.parse($('donnees').textContent);
    const DEFAUTS = {mes: false, texte: '', perimetre: '', promo: '', parcours: '', nature: '', pole: '', groupe: '', tri: 'code', sens: 1};
    let f = {...DEFAUTS, ...initial};

    // ---------- enregistrement des filtres (différé pour la recherche) ----------
    let minuterieEnr;
    function garder() {
        clearTimeout(minuterieEnr);
        minuterieEnr = setTimeout(async () => {
            try {
                const r = await fetch(urlFiltres, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Jeton': jeton}, body: JSON.stringify(f)});
                $('enregistre').textContent = r.ok ? '' : `⚠ Filtres non enregistrés${N}: ils seront perdus à la déconnexion.`;
            } catch (e) {
                $('enregistre').textContent = `⚠ Filtres non enregistrés (connexion perdue).`;
            }
        }, 400);
    }

    // ---------- colonnes ----------
    const COLS = [
        {k: 'code', lib: 'Code Apogée', val: (m) => m.code},
        {k: 'nom', lib: 'Module', val: (m) => m.nom.toLowerCase()},
        {k: 'promos', lib: 'Promotions', val: (m) => m.promos.map((p) => p.nom).join(', ')},
        {k: 'nature', lib: 'Nature', val: (m) => m.nature},
        {k: 'pole', lib: 'Pôle', val: (m) => m.pole},
        {k: 'ens', lib: 'Enseignants', val: (m) => m.ens.length},
        {k: 'heures', lib: 'Maquette (h étudiant)', val: (m) => (m.heures[1] ? m.heures[0] / m.heures[1] : 2)},
        {k: 'lecture', lib: 'Lecture seule', val: (m) => m.lecture},
    ];

    function visibles() {
        const t = f.texte.trim().toLowerCase();
        const [typePer, idPer] = f.perimetre.split(':');
        return lignes.filter((m) => (!f.mes || m.mes)
            && (!t || m.code.toLowerCase().includes(t) || m.nom.toLowerCase().includes(t) || m.officiel.toLowerCase().includes(t))
            && (!f.perimetre || (typePer === 'dept' ? String(m.departement) === idPer : String(m.formation) === idPer))
            && (!f.promo || m.promos.some((p) => p.nom === f.promo))
            && (!f.parcours || m.parcours.includes(f.parcours))
            && (!f.nature || m.nature === f.nature) && (!f.pole || m.pole === f.pole));
    }

    function maquette(m) {
        const [p, q] = m.heures;
        if (!q) return '<span class="discret">sans heures</span>';
        const r = Math.round((p - q) * 10) / 10, t = `${fmt(p)} / ${fmt(q)} h`;
        return r === 0 ? `<span class="pastille succes">✓ ${t}</span>`
            : r > 0 ? `<span class="pastille attention">⚠ ${t} · +${fmt(r)}</span>`
            : `<span class="pastille neutre">${t} · reste ${fmt(-r)}</span>`;
    }

    function ligne(m, groupe) {
        const autres = groupe ? m.promos.filter((p) => p.nom !== groupe).map((p) => p.nom) : [];
        return `<tr data-url="${esc(m.url)}">
            <td><code>${esc(m.code)}</code></td>
            <td><a href="${esc(m.url)}" title="Nom officiel${N}: ${esc(m.officiel)}">${esc(m.nom)}</a></td>
            <td>${groupe ? (autres.length ? `<span class="discret">aussi dans ${esc(autres.join(', '))}</span>` : '') : m.promos.map((p) => `<span class="lm-promo">${esc(p.nom)}${p.etat === 'fermée' ? ' <span class="lm-etat" title="Promotion fermée à la modification">ⓘ fermée</span>' : p.etat === 'verrouillée' ? ' <span class="lm-etat" title="Planification verrouillée">🔒</span>' : ''}</span>`).join(' ')}</td>
            <td>${esc(m.nature)}</td>
            <td class="lm-court" title="${esc(m.pole)}">${esc(m.pole) || '—'}</td>
            <td class="lm-court" title="${esc(m.ens.join(', '))}">${esc(m.ens.slice(0, 2).join(', '))}${m.ens.length > 2 ? ` <span class="discret">+${m.ens.length - 2}</span>` : ''}</td>
            <td class="lm-droite">${maquette(m)}</td>
            <td>${m.lecture ? `<span class="pastille info" title="Lecture seule${N}: ${esc(m.lecture)}">ⓘ lecture seule</span><span class="sr">${N}: ${esc(m.lecture)}</span>` : ''}</td>
        </tr>`;
    }

    function actifs() {
        const l = [];
        if (f.mes) l.push({k: 'mes', lib: 'Mes modules'});
        if (f.texte) l.push({k: 'texte', lib: `«${N}${f.texte}${N}»`});
        if (f.perimetre) l.push({k: 'perimetre', lib: $('f-perimetre').selectedOptions[0]?.text.replace('— ', '') ?? f.perimetre});
        [['promo', ''], ['parcours', 'parcours '], ['nature', ''], ['pole', 'pôle ']].forEach(([k, p]) => { if (f[k]) l.push({k, lib: p + f[k]}); });
        return l;
    }

    function dessiner() {
        $('f-tous').setAttribute('aria-checked', !f.mes);
        $('f-mes').setAttribute('aria-checked', f.mes);
        ['texte', 'perimetre', 'promo', 'parcours', 'nature', 'pole', 'groupe'].forEach((k) => { if ($('f-' + k).value !== f[k]) $('f-' + k).value = f[k]; });
        $('tete').innerHTML = COLS.map((c) => `<th scope="col" aria-sort="${f.tri === c.k ? (f.sens > 0 ? 'ascending' : 'descending') : 'none'}"><button type="button" data-k="${c.k}">${esc(c.lib)}<span class="lm-tri" aria-hidden="true">${f.tri === c.k ? (f.sens > 0 ? '▲' : '▼') : '↕'}</span></button></th>`).join('');
        $('tete').querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
            f.sens = f.tri === b.dataset.k ? -f.sens : 1; f.tri = b.dataset.k; garder(); dessiner();
            $('tete').querySelector(`[data-k="${b.dataset.k}"]`).focus();
        }));
        const col = COLS.find((c) => c.k === f.tri) ?? COLS[0];
        const l = visibles().sort((a, b) => { const x = col.val(a), y = col.val(b); return (x > y ? 1 : x < y ? -1 : 0) * f.sens; });
        let h = '';
        if (f.groupe) {
            const g = new Map();
            l.forEach((m) => (f.groupe === 'pole' ? [m.pole || 'Sans pôle'] : m.promos.map((p) => p.nom)).forEach((k) => {
                if (f.groupe === 'promo' && f.promo && k !== f.promo) return;
                if (!g.has(k)) g.set(k, []);
                g.get(k).push(m);
            }));
            [...g.keys()].sort().forEach((k) => {
                h += `<tr class="lm-groupe"><th colspan="${COLS.length}" scope="colgroup">${esc(k)} <span class="discret">· ${g.get(k).length} module${g.get(k).length > 1 ? 's' : ''}</span></th></tr>`;
                h += g.get(k).map((m) => ligne(m, f.groupe === 'promo' ? k : null)).join('');
            });
        } else {
            h = l.map((m) => ligne(m)).join('');
        }
        $('corps').innerHTML = h;
        $('corps').querySelectorAll('tr[data-url]').forEach((tr) => tr.addEventListener('click', (e) => { if (!e.target.closest('a')) location.href = tr.dataset.url; }));
        const a = actifs();
        $('table').hidden = !l.length;
        $('vide').hidden = l.length > 0;
        $('vide').innerHTML = f.mes && !lignes.some((m) => m.mes)
            ? `<p><strong>Vous n'enseignez dans aucun module cette année.</strong></p><p class="discret">Choisissez «${N}Tous les modules${N}» pour voir les autres.</p>`
            : `<p><strong>Aucun module ne correspond.</strong></p><p class="discret">Filtres actifs${N}: ${a.map((x) => esc(x.lib)).join(', ') || 'aucun'}.</p><button type="button" class="bouton" id="tout-effacer">Effacer tous les filtres</button>`;
        $('tout-effacer')?.addEventListener('click', effacer);
        $('compte').textContent = `${l.length} module${l.length > 1 ? 's' : ''} sur ${lignes.length}`;
        $('actifs').innerHTML = a.map((x) => `<button type="button" class="lm-filtre" data-k="${x.k}" aria-label="Retirer le filtre ${esc(x.lib)}">${esc(x.lib)} <span aria-hidden="true">×</span></button>`).join('')
            + (a.length > 1 ? '<button type="button" class="lm-lien" id="effacer">Tout effacer</button>' : '');
        $('actifs').querySelectorAll('.lm-filtre').forEach((b) => b.addEventListener('click', () => { f[b.dataset.k] = DEFAUTS[b.dataset.k]; garder(); dessiner(); $('f-texte').focus(); }));
        $('effacer')?.addEventListener('click', effacer);
    }
    // « Tout effacer » remet les filtres par défaut ; le tri et le regroupement restent
    function effacer() { f = {...DEFAUTS, groupe: f.groupe, tri: f.tri, sens: f.sens}; garder(); dessiner(); $('f-texte').focus(); }

    ['perimetre', 'promo', 'parcours', 'nature', 'pole', 'groupe'].forEach((k) => $('f-' + k).addEventListener('change', (e) => { f[k] = e.target.value; garder(); dessiner(); }));
    let minuterie;
    $('f-texte').addEventListener('input', (e) => { clearTimeout(minuterie); minuterie = setTimeout(() => { f.texte = e.target.value; garder(); dessiner(); }, 150); });
    $('filtres').addEventListener('submit', (e) => e.preventDefault());
    const bascule = (mes) => { f.mes = mes; garder(); dessiner(); };
    $('f-tous').addEventListener('click', () => bascule(false));
    $('f-mes').addEventListener('click', () => bascule(true));
    [$('f-tous'), $('f-mes')].forEach((b) => b.addEventListener('keydown', (e) => {
        if (['ArrowLeft', 'ArrowRight'].includes(e.key)) { e.preventDefault(); bascule(!f.mes); $(f.mes ? 'f-mes' : 'f-tous').focus(); }
    }));

    dessiner();
})();
