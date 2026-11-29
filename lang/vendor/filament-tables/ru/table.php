<?php

declare(strict_types=1);

// Filament'ning ru tarjimasida yo'q kalitlar (paket ru faylini to'ldiradi, almashtirmaydi).
return [
    'column_manager' => [
        'position' => 'Позиция :position из :count.',
        'position_in_group' => 'Позиция :position из :count в группе :group.',
        'reordered' => 'Столбец :column перемещён на позицию :position из :count.',
        'reordered_deferred' => 'Столбец :column перемещён на позицию :position из :count. Примените столбцы, чтобы сохранить изменения.',
        'reordered_in_group' => 'Столбец :column перемещён на позицию :position из :count в группе :group.',
        'reordered_in_group_deferred' => 'Столбец :column перемещён на позицию :position из :count в группе :group. Примените столбцы, чтобы сохранить изменения.',
        'actions' => [
            'move_up' => [
                'label' => 'Переместить :column вверх',
            ],
            'move_down' => [
                'label' => 'Переместить :column вниз',
            ],
            'reorder' => [
                'label' => 'Изменить порядок столбца',
            ],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Сохранение...',
            'saved' => 'Изменение сохранено.',
            'failure' => 'Не удалось подтвердить сохранение. Обновите страницу и попробуйте снова.',
            'unavailable' => 'Эту запись больше нельзя изменить.',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'Да',
                'false' => 'Нет',
            ],
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'Изменить порядок записи :key',
        ],
        'move_record_up' => [
            'label' => 'Переместить :label вверх',
        ],
        'move_record_down' => [
            'label' => 'Переместить :label вниз',
        ],
        'toggle_record_content' => [
            'label' => 'Развернуть/свернуть запись :key',
        ],
    ],
    'loading' => 'Загрузка...',
    'reordering' => [
        'position' => ':label, позиция :position из :count.',
        'moved' => ':label перемещён на позицию :position из :count.',
    ],
    'result_count' => '{0} Нет результатов|{1} :count результат|[2,4] :count результата|[5,*] :count результатов',
];
