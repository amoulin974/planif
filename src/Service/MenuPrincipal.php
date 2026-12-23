<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Menu principal (décision du 22/12/2026, wireframe /wireframes/menu de l'analyse) : barre horizontale,
 * regroupée par objet, construite selon les droits. Une entrée n'apparaît que si son écran existe :
 * les écrans des itérations suivantes s'ajoutent d'eux-mêmes en déclarant leur route.
 *
 * Ordre : les entrées de l'enseignant d'abord (mêmes positions pour tous), puis celles du responsable
 * dans l'ordre de l'année. « Responsable » : qui a la modification en planification sur au moins
 * une formation, ou au-dessus (service Droits).
 */
final class MenuPrincipal
{
    /** id, libellé, route, réservé au responsable, sous-entrées [id, libellé, route] */
    private const ENTREES = [
        ['modules', 'Modules', 'modules', false, []],
        ['service', 'Mon service', 'service', false, []],
        ['maquettes', 'Maquettes', 'maquettes', false, []],
        ['promotions', 'Promotions', 'promotions', true, []],
        ['edt', 'Export EDT', null, true, [['edt-hp', 'Vers Hyperplanning (fichier CSV)', 'export_hyperplanning'], ['edt-controles', 'Contrôles à exporter', 'export_controles']]],
        ['services', 'Services', null, true, [['services-tdb', 'Tableau de bord des services', 'services'], ['services-fiches', 'Fiches à revoir', 'services_fiches'], ['services-realise', 'Services réalisés', 'services_realises'], ['services-paiement', 'Mises en paiement', 'services_paiements']]],
        ['bilans', 'Bilans', null, true, [['bilan-etudiants', 'Charge des étudiants', 'bilan_etudiants'], ['bilan-enseignants', 'Charge des enseignants', 'bilan_enseignants'], ['bilan-salles', 'Occupation des salles', 'bilan_salles'], ['bilan-controles', 'Calendrier des contrôles', 'bilan_controles'], ['bilan-maquette', 'Planif et maquette', 'bilan_maquette'], ['bilan-budget', 'Budget', 'bilan_budget']]],
        ['admin', 'Administration', null, true, [['admin-formations', 'Formations', 'formations'], ['admin-calendrier', 'Calendrier', 'calendrier'], ['admin-droits', 'Gérer les droits', 'personnes'], ['admin-referentiels', 'Référentiels', 'referentiels'], ['admin-annee', "Changer d'année", 'annee']]],
    ];

    /** route de la page → entrée courante */
    private const COURANT = ['modules' => 'modules', 'module' => 'modules', 'personnes' => 'admin-droits', 'personne_droits' => 'admin-droits', 'formations' => 'admin-formations'];

    public function __construct(private readonly RouterInterface $router, private readonly Droits $droits, private readonly EntityManagerInterface $em)
    {
    }

    public function estResponsable(Personne $p): bool
    {
        $annee = $this->em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);

        return $annee ? $this->droits->modifieUneFormation($p, $annee) : $p->isAdministrateur();
    }

    /**
     * @return list<array{id: string, libelle: string, url: ?string, ici: bool, sous: list<array{id: string, libelle: string, url: string, ici: bool}>}>
     */
    public function entrees(Personne $p, ?string $route): array
    {
        $courant = self::COURANT[$route] ?? $route;
        $resp = $this->estResponsable($p);
        $menu = [];
        foreach (self::ENTREES as [$id, $libelle, $nomRoute, $pourResp, $sous]) {
            if ($pourResp && !$resp) {
                continue;
            }
            $s = [];
            foreach ($sous as [$sid, $slib, $sroute]) {
                if ($this->existe($sroute)) {
                    $s[] = ['id' => $sid, 'libelle' => $slib, 'url' => $this->router->generate($sroute), 'ici' => $sid === $courant];
                }
            }
            $url = $nomRoute && $this->existe($nomRoute) ? $this->router->generate($nomRoute) : null;
            if (!$url && !$s) {
                continue; // écran pas encore réalisé
            }
            $menu[] = ['id' => $id, 'libelle' => $libelle, 'url' => $url, 'ici' => $id === $courant || \in_array(true, array_column($s, 'ici'), true), 'sous' => $s];
        }

        return $menu;
    }

    /** « La planif » : tableau de bord des problèmes à gérer (0.2.7) pour un responsable, liste des modules sinon. */
    public function accueil(Personne $p): string
    {
        return $this->router->generate($this->estResponsable($p) && $this->existe('tableau_de_bord') ? 'tableau_de_bord' : 'modules');
    }

    /** Lien de la pastille d'année : « Changer d'année », pour qui peut la changer, quand l'écran existe. */
    public function changerAnnee(Personne $p): ?string
    {
        return $this->estResponsable($p) && $this->existe('annee') ? $this->router->generate('annee') : null;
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
