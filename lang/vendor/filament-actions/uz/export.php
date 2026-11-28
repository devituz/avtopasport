<?php

return [
    'label' => ':labelni export qilish',
    'modal' => [
        'heading' => ':labelni export qilish',
        'form' => [
            'columns' => [
                'label' => 'Ustunlar',
                'actions' => [
                    'select_all' => [
                        'label' => 'Barchasini tanlash',
                    ],
                    'deselect_all' => [
                        'label' => 'Barchasini bekor qilish',
                    ],
                ],
                'form' => [
                    'is_enabled' => [
                        'label' => ':column yoqilgan',
                    ],
                    'label' => [
                        'label' => ':column belgi',
                    ],
                ],
            ],
        ],
        'actions' => [
            'export' => [
                'label' => 'Eksport',
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Export yakunlandi',
            'actions' => [
                'download_csv' => [
                    'label' => 'Yuklab olish .csv',
                ],
                'download_xlsx' => [
                    'label' => 'Yuklab olish .xlsx',
                ],
            ],
        ],
        'max_rows' => [
            'title' => 'Export qilish uchun juda katta',
            'body' => 'Bir vaqtda :count tadan ortiq qatorni eksport qilib bo\'lmaydi.',
        ],
        'no_columns' => [
            'title' => 'Ustun tanlanmagan',
            'body' => 'Eksport uchun kamida bitta ustun tanlang.',
        ],
        'started' => [
            'title' => 'Export boshlandi',
            'body' => 'Eksport boshlandi, :count ta qator fonda qayta ishlanadi. Tugagach, yuklab olish havolasi bilan bildirishnoma olasiz.',
        ],
    ],
    'file_name' => 'export-:export_id-:model',
];
