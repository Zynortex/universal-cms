<?php

// Сделано из lang/uz командой cms:transliterate. Проверить носителем языка. Исправленные строки команда не меняет.
return [
    'column_manager' => [
        'heading' => 'Устунлар',
    ],
    'columns' => [
        'text' => [
            'actions' => [
                'collapse_list' => ':countтадан камроқ кўрсатиш',
                'expand_list' => ':countтадан кўпроқ кўрсатиш',
            ],
            'more_list_items' => 'ва :countтадан кўпроқ',
        ],
    ],
    'fields' => [
        'bulk_select_page' => [
            'label' => 'Оммавий амаллар учун танлаш/бекор қилиш.',
        ],
        'bulk_select_record' => [
            'label' => ':key элементи оммавий ҳаракатлари учун танлаш/бекор қилиш.',
        ],
        'bulk_select_group' => [
            'label' => 'Сарлавҳа гуруҳи учун танлаш/бекор қилиш.',
        ],
        'search' => [
            'label' => 'Қидириш',
            'placeholder' => 'Қидириш',
            'indicator' => 'Қидириш',
        ],
    ],
    'summary' => [
        'heading' => 'Хулоса',
        'subheadings' => [
            'all' => 'Барча :labelлар',
            'group' => ':group хулоса',
            'page' => 'Ушбу саҳифа',
        ],
        'summarizers' => [
            'average' => [
                'label' => 'Ўртача',
            ],
            'count' => [
                'label' => 'Ҳисоблаш',
            ],
            'sum' => [
                'label' => 'Умумий қиймат (СУМ)',
            ],
        ],
    ],
    'actions' => [
        'disable_reordering' => [
            'label' => 'Ёзувларни қайта тартиблашни тугатиш',
        ],
        'enable_reordering' => [
            'label' => 'Ёзувларни қайта тартиблаш',
        ],
        'filter' => [
            'label' => 'Фильтрлаш',
        ],
        'group' => [
            'label' => 'Гуруҳ',
        ],
        'open_bulk_actions' => [
            'label' => 'Оммавий амаллар',
        ],
        'column_manager' => [
            'label' => 'Устунларни алмаштириш',
        ],
    ],
    'empty' => [
        'heading' => ':model мавжуд эмас',
        'description' => 'Бошлаш учун :model яратинг',
    ],
    'filters' => [
        'actions' => [
            'remove' => [
                'label' => 'Фильтрни ўчириш',
            ],
            'remove_all' => [
                'label' => 'Барча фильтрларни олиб ташлаш',
                'tooltip' => 'Барча фильтрларни олиб ташлаш',
            ],
            'reset' => [
                'label' => 'Қайта ўрнатиш',
            ],
        ],
        'heading' => 'Фильтрлар',
        'indicator' => 'Фаол фильтрлар',
        'multi_select' => [
            'placeholder' => 'Барчаси',
        ],
        'select' => [
            'placeholder' => 'Барчаси',
        ],
        'trashed' => [
            'label' => 'Ўчирилган маълумотлар',
            'only_trashed' => 'Фақат ўчирилган маълумотлар',
            'with_trashed' => 'Ўчирилган маълумотлар билан',
            'without_trashed' => 'Ўчирилган маълумотларсиз',
        ],
    ],
    'grouping' => [
        'fields' => [
            'group' => [
                'label' => 'Гуруҳлаш',
                'placeholder' => 'Гуруҳлаш',
            ],
            'direction' => [
                'label' => 'Гуруҳ йўналиши',
                'options' => [
                    'asc' => 'Кўтарилиш (ASC)',
                    'desc' => 'Тушиш (DESC)',
                ],
            ],
        ],
    ],
    'reorder_indicator' => 'Маълумотларни тартибда судраб олиб ташланг.',
    'selection_indicator' => [
        'selected_count' => '1та маълумот танланган|:countта маълумотлар танланган',
        'actions' => [
            'select_all' => [
                'label' => ':count - барчасини белгилаш',
            ],
            'deselect_all' => [
                'label' => 'Барчасини белгиламаслик',
            ],
        ],
    ],
    'sorting' => [
        'fields' => [
            'column' => [
                'label' => 'Саралаш',
            ],
            'direction' => [
                'label' => 'Саралаш',
                'options' => [
                    'asc' => 'Кўтарилиш (ASC)',
                    'desc' => 'Тушиш (DESC)',
                ],
            ],
        ],
    ],
];
