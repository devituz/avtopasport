<?php

return [
    'label' => ':labelni import qilish',
    'modal' => [
        'heading' => ':labelni import qilish',
        'form' => [
            'file' => [
                'label' => 'Fayl',
                'placeholder' => 'CSV faylini yuklang',
                'rules' => [
                    'duplicate_columns' => '{0} Faylda bittadan ortiq boʻsh ustun sarlavhasi boʻlmasligi kerak.|{1,*} Faylda ikki nusxadagi ustun sarlavhalari boʻlmasligi kerak: :columns.',
                ],
            ],
            'columns' => [
                'label' => 'Ustunlar',
                'placeholder' => 'Ustunni tanlang',
            ],
        ],
        'actions' => [
            'download_example' => [
                'label' => 'Na\'muna CSV faylni yuklab oling',
            ],
            'import' => [
                'label' => 'Import',
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Import yakunlandi',
            'actions' => [
                'download_failed_rows_csv' => [
                    'label' => 'Xato qatorlar haqidagi ma\'lumotni yuklab olish',
                ],
            ],
        ],
        'max_rows' => [
            'title' => 'Yuklangan CSV fayl juda katta',
            'body' => 'Bir vaqtda :count tadan ortiq qatorni import qilib bo\'lmaydi.',
        ],
        'started' => [
            'title' => 'Import boshlandi',
            'body' => 'Import boshlandi, :count ta qator fonda qayta ishlanadi.',
        ],
    ],
    'example_csv' => [
        'file_name' => ':importer-example',
    ],
    'failure_csv' => [
        'file_name' => 'import-:import_id-:csv_name-failed-rows',
        'error_header' => 'xatolik',
        'system_error' => 'Tizim xatosi, yordam xizmatiga murojaat qiling.',
        'column_mapping_required_for_new_record' => ':attribute ustuni fayldagi ustunga moslashtirilmagan, lekin u yangi yozuvlar yaratish uchun talab qilinadi.',
    ],
];
