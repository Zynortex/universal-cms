<?php

return [
    'make_module' => 'Yangi modul yaratish',
    'make_theme' => 'Yangi mavzu yaratish',
    'arguments' => [
        'module' => 'modul nomi: kichik lotin harflari, raqamlar va defis, masalan my-shop',
        'theme' => 'mavzu nomi: kichik lotin harflari, raqamlar va defis, masalan my-theme',
        'title' => 'odamlar uchun nom, odatda «My shop»',
    ],
    'name' => '«:name» nomida faqat kichik lotin harflari, raqamlar va yakka defislar bo‘lishi mumkin, u harfdan boshlanishi kerak',
    'exists' => 'Bunday papka allaqachon bor: :path',
    'address_taken' => '/:name manzili bu saytda band. Boshqa nom tanlang',
    'module_created' => ':name moduli :path papkasida yaratildi',
    'theme_created' => ':name mavzusi :path papkasida yaratildi',
    'next' => 'Keyingi qadamlar:',
    'steps' => [
        'enable' => 'yoqish, yoki «Tizim → Modullar». Sahifa: :url',
        'test' => 'testlarni ishga tushirish',
        'pack' => 'zip yig‘ish',
        'choose_theme' => '«Sayt → Sozlamalar → Mavzu»: yangi mavzuni tanlang va saqlang',
    ],
    'packed' => 'Arxiv: :path',
    'pack_failed' => ':path arxivini yozib bo‘lmadi',
];
