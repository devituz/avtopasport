<?php

return [
    'single' => [
        'label' => 'Qayta tiklash',
        'modal' => [
            'heading' => ':labelni qayta tiklash',
            'actions' => [
                'restore' => [
                    'label' => 'Qayta tiklash',
                ],
            ],
        ],
        'notifications' => [
            'restored' => [
                'title' => 'Qayta tiklandi',
            ],
        ],
    ],
    'multiple' => [
        'label' => 'Tanlangan elementlarni qayta tiklash',
        'modal' => [
            'heading' => ':labelni qayta tiklash',
            'actions' => [
                'restore' => [
                    'label' => 'Qayta tiklash',
                ],
            ],
        ],
        'notifications' => [
            'restored' => [
                'title' => 'Qayta tiklandi',
            ],
            'restored_partial' => [
                'title' => ':total tadan :count tasi tiklandi',
                'missing_authorization_failure_message' => ':count tasini tiklashga ruxsatingiz yo\'q.',
                'missing_processing_failure_message' => ':count tasini tiklab bo\'lmadi.',
            ],
            'restored_none' => [
                'title' => 'Tiklab bo\'lmadi',
                'missing_authorization_failure_message' => ':count tasini tiklashga ruxsatingiz yo\'q.',
                'missing_processing_failure_message' => ':count tasini tiklab bo\'lmadi.',
            ],
        ],
    ],
];
