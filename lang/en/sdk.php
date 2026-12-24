<?php

return [
    'make_module' => 'Create a new module',
    'make_theme' => 'Create a new theme',
    'arguments' => [
        'module' => 'module name: lowercase Latin letters, digits and hyphens, for example my-shop',
        'theme' => 'theme name: lowercase Latin letters, digits and hyphens, for example my-theme',
        'title' => 'title for people, “My shop” by default',
    ],
    'name' => 'The name “:name” may only contain lowercase Latin letters, digits and single hyphens, and must start with a letter',
    'exists' => 'The folder already exists: :path',
    'address_taken' => 'The address /:name is already in use on this site. Choose another name',
    'module_created' => 'Module :name created in :path',
    'theme_created' => 'Theme :name created in :path',
    'next' => 'What to do next:',
    'steps' => [
        'enable' => 'enable it, or use System → Modules. The page: :url',
        'test' => 'run its tests',
        'pack' => 'pack it into a zip',
        'choose_theme' => 'Site → Settings → Theme: choose the new theme and save',
    ],
    'packed' => 'Archive: :path',
    'pack_failed' => 'Could not write the archive :path',
];
