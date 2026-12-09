<?php

return [
    'title' => 'Dashboard',
    'subtitle' => 'COD progress from :from to :to',

    'filters' => [
        'year' => 'Year',
        'period' => 'Period',
        'annual' => 'Yearly',
        'semester' => 'Half-yearly',
        'month' => 'Monthly',
        'custom' => 'Custom',
        'semester_label' => 'Half-year',
        'semester_1' => '1st half-year',
        'semester_2' => '2nd half-year',
        'month_label' => 'Month',
        'from' => 'From',
        'to' => 'To',
        'site' => 'Site',
        'department' => 'Department in charge',
        'all_sites' => 'All sites',
        'all_departments' => 'All departments',
        'group' => 'Grouping',
        'group_site' => 'By site',
        'group_department' => 'By department',
    ],

    'cards' => [
        'global' => 'Overall progress',
        'tft' => 'TFT progress',
        'hmd' => 'HMD progress',
        'custom' => 'Progress for the filters',
        'detail' => ':done handled out of :created created',
        'no_data' => 'No COD in this period',
        'gauge_aria' => ':title: :value',
        'gauge_aria_empty' => ':title: no COD in this period',
    ],

    'breakdown' => [
        'title_site' => 'Progress by site',
        'title_department' => 'Progress by department in charge',
        'label_site' => 'Site',
        'label_department' => 'Department',
        'created' => 'Created',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
        'pending' => 'Pending',
        'advancement' => 'Progress',
        'unassigned' => 'Not assigned',
        'empty' => 'No COD matches the filters in this period.',
    ],

    'charts' => [
        'monthly_title' => 'COD created per month in :year',
        'monthly_series' => 'COD created',
        'monthly_empty' => 'No COD created in :year for these filters.',
        'status_title' => 'Breakdown by status',
        'status_empty' => 'No COD to break down in this period.',
        'status_link_label' => 'View CODs with status :label (:total)',
    ],
];
