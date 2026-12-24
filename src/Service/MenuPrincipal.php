<?php

namespace App\Service;

use App\Entity\Personne;
use Symfony\Component\Routing\RouterInterface;

/**
 * Menu principal (wireframe /wireframes/menu de l'analyse) : barre horizontale, construite selon les droits,
 * regroupée en cinq entrées au plus (24/12/2026) : Modules, Services, Formations, Bilans et exports, Administration. Une entrée n'apparaît que si son écran existe :
 * les écrans des itérations suivantes s'ajoutent d'eux-mêmes en déclarant leur route.
 *
 * « Responsable » : qui a la modification en planification sur au moins
 * une formation, ou au-dessus (service Droits).
 */
final class MenuPrincipal
{
    /** id, libellé, sous-entrées [id, libellé, route, réservé au responsable, groupe dans le volet] ; un volet réduit à une entrée devient son lien direct */
    private const ENTREES = [
        ['modules', 'Modules', [['modules', 'Modules', 'modules', false, null]]],
        ['services', 'Services', [['service', 'Mon service', 'service', false, null], ['services-tdb', 'Tableau de bord des services', 'services', true, 'Département'], ['services-enseignants', 'Enseignants', 'enseignants', true, 'Département'], ['services-fiches', 'Fiches à revoir', 'services_fiches', true, 'Département'], ['services-realise', 'Services réalisés', 'services_realises', true, 'Département'], ['services-paiement', 'Mises en paiement', 'services_paiements', true, 'Département']]],
        ['offre', 'Formations', [['maquettes', 'Maquettes', 'maquettes', false, null], ['promotions', 'Promotions', 'promotions', true, null], ['admin-formations', 'Liste des formations', 'formations', true, null]]],
        ['bilans', 'Bilans et exports', [['bilan-etudiants', 'Charge des étudiants', 'bilan_etudiants', true, 'Bilans'], ['bilan-enseignants', 'Charge des enseignants', 'bilan_enseignants', true, 'Bilans'], ['bilan-salles', 'Occupation des salles', 'bilan_salles', true, 'Bilans'], ['bilan-controles', 'Calendrier des contrôles', 'bilan_controles', true, 'Bilans'], ['bilan-maquette', 'Planif et maquette', 'bilan_maquette', true, 'Bilans'], ['bilan-budget', 'Budget', 'bilan_budget', true, 'Bilans'], ['edt-hp', 'Vers Hyperplanning (fichier CSV)', 'export_hyperplanning', true, 'Export EDT'], ['edt-controles', 'Contrôles à exporter', 'export_controles', true, 'Export EDT']]],
        ['admin', 'Administration', [['admin-calendrier', 'Calendrier', 'calendrier', true, null], ['admin-droits', 'Gérer les droits', 'personnes', true, null], ['admin-referentiels', 'Référentiels', 'referentiels', true, null], ['admin-annee', 'Années', 'annee', true, null]]],
    ];

    /** route de la page → entrée courante */
    private const COURANT = ['modules' => 'modules', 'module' => 'modules', 'personnes' => 'admin-droits', 'personne_droits' => 'admin-droits', 'formations' => 'admin-formations',
        'maquette' => 'maquettes', 'maquette_importer' => 'maquettes', 'maquette_generer' => 'maquettes', 'etape_exporter' => 'maquettes', 'etape_importer' => 'maquettes', 'promotion' => 'promotions', 'enseignants' => 'services-enseignants', 'calendrier' => 'admin-calendrier', 'referentiels' => 'admin-referentiels', 'annee' => 'admin-annee', 'modules_creer' => 'modules'];

    public function __construct(private readonly RouterInterface $router, private readonly Droits $droits, private readonly AnneeTravail $annees)
    {
    }

    public function estResponsable(Personne $p): bool
    {
        $annee = $this->annees->courante();

        return $annee ? $this->droits->modifieUneFormation($p, $annee) : $p->isAdministrateur();
    }

    /**
     * @return list<array{id: string, libelle: string, url: ?string, ici: bool, sous: list<array{id: string, libelle: string, url: string, ici: bool, groupe: ?string}>}>
     */
    public function entrees(Personne $p, ?string $route): array
    {
        $courant = self::COURANT[$route] ?? $route;
        $resp = $this->estResponsable($p);
        $menu = [];
        foreach (self::ENTREES as [$id, $libelle, $sous]) {
            $s = [];
            foreach ($sous as [$sid, $slib, $sroute, $pourResp, $groupe]) {
                if ((!$pourResp || $resp) && $this->existe($sroute)) {
                    $s[] = ['id' => $sid, 'libelle' => $slib, 'url' => $this->router->generate($sroute), 'ici' => $sid === $courant, 'groupe' => $groupe];
                }
            }
            if (1 === \count($s)) {
                $menu[] = ['sous' => []] + $s[0];
            } elseif ($s) { // aucun écran réalisé : pas d'entrée
                $menu[] = ['id' => $id, 'libelle' => $libelle, 'url' => null, 'ici' => \in_array(true, array_column($s, 'ici'), true), 'sous' => $s];
            }
        }

        return $menu;
    }

    /** « La planif » : tableau de bord des problèmes à gérer (0.2.7) pour un responsable, liste des modules sinon. */
    public function accueil(Personne $p): string
    {
        return $this->router->generate($this->estResponsable($p) && $this->existe('tableau_de_bord') ? 'tableau_de_bord' : 'modules');
    }

    /** Lien de la pastille d'année : « Changer d'année », ouvert à tous (11.1.3), quand l'écran existe ; l'écran ne propose que les années où la personne a accès. */
    public function changerAnnee(Personne $p): ?string
    {
        return $this->existe('annee') ? $this->router->generate('annee') : null;
    }

    public function aide(): ?string
    {
        return $this->existe('aide') ? $this->router->generate('aide') : null;
    }

    private function existe(?string $route): bool
    {
        return null !== $route && null !== $this->router->getRouteCollection()->get($route);
    }
}
