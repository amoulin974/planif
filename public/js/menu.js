/* Menu principal (repris de public/js/wireframe-menu.js du dépôt analysePlanif, partie comportement).
   Navigation à volets : boutons avec aria-expanded (pas de rôle menu) ; un seul volet ouvert ; Échap le ferme
   et rend le focus au bouton ; un clic ailleurs, ou le focus qui quitte le menu, le ferme. */
(() => {
    const nav = document.getElementById('mp');
    if (!nav) return;
    const contenu = (b) => document.getElementById(b.getAttribute('aria-controls'));
    function basculer(b, ouvrir) {
        b.setAttribute('aria-expanded', String(ouvrir));
        if (b.classList.contains('mp-tout')) nav.classList.toggle('mp-ouvert', ouvrir); else contenu(b).hidden = !ouvrir;
    }
    function fermer(sauf) {
        nav.querySelectorAll('button[aria-expanded="true"]').forEach((b) => {
            // le bouton « Menu » reste ouvert quand on ouvre un volet de sa liste
            if (b === sauf || (sauf && b.classList.contains('mp-tout') && contenu(b).contains(sauf))) return;
            basculer(b, false);
        });
    }
    nav.querySelectorAll('button[aria-controls]').forEach((b) => b.addEventListener('click', () => {
        const ouvrir = b.getAttribute('aria-expanded') !== 'true';
        fermer(b);
        basculer(b, ouvrir);
    }));
    nav.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const ouvert = [...nav.querySelectorAll('button[aria-expanded="true"]')].pop();
        if (!ouvert) return;
        e.stopPropagation();
        basculer(ouvert, false);
        ouvert.focus();
    });
    document.addEventListener('click', (e) => { if (!nav.contains(e.target)) fermer(null); });
    nav.addEventListener('focusout', (e) => { if (!e.relatedTarget || !nav.contains(e.relatedTarget)) fermer(null); });
    // lien d'évitement : vers #contenu s'il existe, sinon le premier titre de la page
    const evit = nav.previousElementSibling;
    if (evit?.classList.contains('mp-evitement')) evit.addEventListener('click', (e) => {
        const cible = document.getElementById('contenu') || document.querySelector('main h1');
        if (!cible) return;
        e.preventDefault();
        if (!cible.hasAttribute('tabindex')) cible.setAttribute('tabindex', '-1');
        cible.focus();
    });
})();
