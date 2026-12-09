<?php

return [
    'title' => 'Tableau de bord',
    'subtitle' => "État d'avancement des COD du :from au :to",

    'filters' => [
        'year' => 'Année',
        'period' => 'Période',
        'annual' => 'Annuelle',
        'semester' => 'Semestrielle',
        'month' => 'Mensuelle',
        'custom' => 'Personnalisée',
        'semester_label' => 'Semestre',
        'semester_1' => '1er semestre',
        'semester_2' => '2e semestre',
        'month_label' => 'Mois',
        'from' => 'Du',
        'to' => 'Au',
        'site' => 'Site',
        'department' => 'Département en charge',
        'all_sites' => 'Tous les sites',
        'all_departments' => 'Tous les départements',
        'group' => 'Regroupement',
        'group_site' => 'Par site',
        'group_department' => 'Par département',
    ],

    'cards' => [
        'global' => "État d'avancement global",
        'tft' => "État d'avancement TFT",
        'hmd' => "État d'avancement HMD",
        'custom' => "État d'avancement selon filtres",
        'detail' => ':done traitées sur :created créées',
        'no_data' => 'Aucune COD sur la période',
        'gauge_aria' => ':title : :value',
        'gauge_aria_empty' => ':title : aucune COD sur la période',
    ],

    'breakdown' => [
        'title_site' => 'Avancement par site',
        'title_department' => 'Avancement par département en charge',
        'label_site' => 'Site',
        'label_department' => 'Département',
        'created' => 'Créées',
        'closed' => 'Clôturées',
        'cancelled' => 'Annulées',
        'pending' => 'En attente',
        'advancement' => 'Avancement',
        'unassigned' => 'Non affectée',
        'empty' => 'Aucune COD ne correspond aux filtres sur cette période.',
    ],

    'charts' => [
        'monthly_title' => 'COD créées par mois en :year',
        'monthly_series' => 'COD créées',
        'monthly_empty' => 'Aucune COD créée en :year pour ces filtres.',
        'status_title' => 'Répartition par statut',
        'status_empty' => 'Aucune COD à répartir sur cette période.',
        'status_link_label' => 'Voir les COD au statut :label (:total)',
    ],
];
