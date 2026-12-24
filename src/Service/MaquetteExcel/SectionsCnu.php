<?php

namespace App\Service\MaquetteExcel;

/** Sections du Conseil national des universités, nomenclature nationale. */
final class SectionsCnu
{
    public const LIBELLES = [
        '01' => 'Droit privé et sciences criminelles', '02' => 'Droit public', '03' => 'Histoire du droit et des institutions', '04' => 'Science politique', '05' => 'Sciences économiques',
        '06' => 'Sciences de gestion et du management', '07' => 'Sciences du langage', '08' => 'Langues et littératures anciennes', '09' => 'Langue et littérature françaises', '10' => 'Littératures comparées',
        '11' => 'Études anglophones', '12' => 'Études germaniques et scandinaves', '13' => 'Études slaves et baltes', '14' => 'Études romanes', '15' => 'Langues, littératures et cultures africaines, asiatiques et d\'autres aires linguistiques',
        '16' => 'Psychologie et ergonomie', '17' => 'Philosophie', '18' => 'Architecture, arts appliqués, arts plastiques, arts du spectacle, esthétique, musicologie, sciences de l\'art', '19' => 'Sociologie, démographie',
        '20' => 'Anthropologie biologique, ethnologie, préhistoire', '21' => 'Histoire, civilisations, archéologie et art des mondes anciens et médiévaux', '22' => 'Histoire et civilisations : mondes modernes, monde contemporain, art, musique',
        '23' => 'Géographie physique, humaine, économique et régionale', '24' => 'Aménagement de l\'espace, urbanisme', '25' => 'Mathématiques', '26' => 'Mathématiques appliquées et applications des mathématiques', '27' => 'Informatique',
        '28' => 'Milieux denses et matériaux', '29' => 'Constituants élémentaires', '30' => 'Milieux dilués et optique', '31' => 'Chimie théorique, physique, analytique', '32' => 'Chimie organique, minérale, industrielle', '33' => 'Chimie des matériaux',
        '34' => 'Astronomie, astrophysique', '35' => 'Structure et évolution de la Terre et des autres planètes', '36' => 'Terre solide : géodynamique des enveloppes supérieures, paléobiosphère', '37' => 'Météorologie, océanographie physique et physique de l\'environnement',
        '60' => 'Mécanique, génie mécanique, génie civil', '61' => 'Génie informatique, automatique et traitement du signal', '62' => 'Énergétique, génie des procédés', '63' => 'Génie électrique, électronique, photonique et systèmes',
        '64' => 'Biochimie et biologie moléculaire', '65' => 'Biologie cellulaire', '66' => 'Physiologie', '67' => 'Biologie des populations et écologie', '68' => 'Biologie des organismes', '69' => 'Neurosciences',
        '70' => 'Sciences de l\'éducation et de la formation', '71' => 'Sciences de l\'information et de la communication', '72' => 'Épistémologie, histoire des sciences et des techniques', '73' => 'Cultures et langues régionales',
        '74' => 'Sciences et techniques des activités physiques et sportives', '76' => 'Théologie catholique', '77' => 'Théologie protestante',
    ];

    /** « 6 », 6 ou « 06 Sciences de gestion » : « 06 » ; '' si vide ; null si la section n'existe pas. */
    public static function code(string $t): ?string
    {
        if ('' === $t) {
            return '';
        }
        $c = preg_match('/^(\d{1,2})(?:\.0+)?(?:\D.*)?$/us', $t, $m) ? str_pad($m[1], 2, '0', \STR_PAD_LEFT) : '';

        return isset(self::LIBELLES[$c]) ? $c : null;
    }

    public static function libelle(?string $code): string
    {
        return self::LIBELLES[$code ?? ''] ?? '';
    }
}
