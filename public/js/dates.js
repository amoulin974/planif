/* Dates des écrans « Années » et « Calendrier » : « aaaa-mm-jj », en UTC et sans heure ; une semaine est repérée par son lundi. */
window.DATES = (() => {
    const JOUR = 86400000;
    const dt = (s) => new Date(`${s}T00:00:00Z`), iso = (d) => d.toISOString().slice(0, 10), plus = (s, n) => iso(new Date(dt(s).getTime() + n * JOUR)), jour = (s) => (dt(s).getUTCDay() + 6) % 7;
    const fr = (s, o = {day: 'numeric', month: 'short'}) => new Intl.DateTimeFormat('fr-FR', {timeZone: 'UTC', ...o}).format(dt(s)), long = (s) => fr(s, {day: 'numeric', month: 'long', year: 'numeric'});
    const numSem = (s) => { const j = dt(plus(s, 3)); return Math.floor((j - Date.UTC(j.getUTCFullYear(), 0, 1)) / JOUR / 7) + 1; };
    // une année : {lundi, nbS}
    const fin = (a) => plus(a.lundi, a.nbS * 7 - 1), suite = (a) => plus(a.lundi, a.nbS * 7), sems = (a) => Array.from({length: a.nbS}, (_, i) => plus(a.lundi, i * 7));
    const ecart = (d, a) => (dt(d) - dt(suite(a))) / JOUR / 7;
    return {plus, jour, fr, long, numSem, fin, suite, sems, ecart};
})();
