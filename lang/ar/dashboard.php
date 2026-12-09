<?php

return [
    'title' => 'لوحة المتابعة',
    'subtitle' => 'تقدُّم البطاقات من :from إلى :to',

    'filters' => [
        'year' => 'السنة',
        'period' => 'الفترة',
        'annual' => 'سنوية',
        'semester' => 'نصف سنوية',
        'month' => 'شهرية',
        'custom' => 'مخصَّصة',
        'semester_label' => 'السداسي',
        'semester_1' => 'السداسي الأول',
        'semester_2' => 'السداسي الثاني',
        'month_label' => 'الشهر',
        'from' => 'من',
        'to' => 'إلى',
        'site' => 'الموقع',
        'department' => 'القسم المكلَّف',
        'all_sites' => 'كل المواقع',
        'all_departments' => 'كل الأقسام',
        'group' => 'التجميع',
        'group_site' => 'حسب الموقع',
        'group_department' => 'حسب القسم',
    ],

    'cards' => [
        'global' => 'التقدُّم الإجمالي',
        'tft' => 'تقدُّم TFT',
        'hmd' => 'تقدُّم HMD',
        'custom' => 'التقدُّم حسب عوامل التصفية',
        'detail' => 'عولجت :done من أصل :created',
        'no_data' => 'لا توجد بطاقات في هذه الفترة',
        'gauge_aria' => ':title: :value',
        'gauge_aria_empty' => ':title: لا توجد بطاقات في هذه الفترة',
    ],

    'breakdown' => [
        'title_site' => 'التقدُّم حسب الموقع',
        'title_department' => 'التقدُّم حسب القسم المكلَّف',
        'label_site' => 'الموقع',
        'label_department' => 'القسم',
        'created' => 'المُنشأة',
        'closed' => 'المُغلَقة',
        'cancelled' => 'المُلغاة',
        'pending' => 'قيد الانتظار',
        'advancement' => 'التقدُّم',
        'unassigned' => 'غير مُعيَّنة',
        'empty' => 'لا توجد بطاقات تطابق عوامل التصفية في هذه الفترة.',
    ],

    'charts' => [
        'monthly_title' => 'البطاقات المُنشأة شهريًا في :year',
        'monthly_series' => 'البطاقات المُنشأة',
        'monthly_empty' => 'لم تُنشأ أي بطاقة في :year وفق عوامل التصفية هذه.',
        'status_title' => 'التوزيع حسب الحالة',
        'status_empty' => 'لا توجد بطاقات لتوزيعها في هذه الفترة.',
        'status_link_label' => 'عرض بطاقات الحالة :label (:total)',
    ],
];
