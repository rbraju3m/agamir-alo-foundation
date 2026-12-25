<?php

return [

    'paths' => [resource_path('views')],

    // Laravel's own default is empty when this folder does not exist yet, as in the first deployment on a server,
    // and "artisan optimize" then stops. Given as a plain path, the folder is made when the first view is compiled.
    'compiled' => env('VIEW_COMPILED_PATH', storage_path('framework/views')),

];
