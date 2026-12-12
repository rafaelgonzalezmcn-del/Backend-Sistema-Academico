<?php

/*
|--------------------------------------------------------------------------
| Documentación de la API con Swagger (paquete darkaonline/l5-swagger)
|--------------------------------------------------------------------------
| - Ver la documentación:      http://127.0.0.1:8000/api/documentation
| - Regenerarla tras cambios:  php artisan l5-swagger:generate
|
| Las anotaciones (@OA\...) están en app/OpenApi/ (una clase por área) y en
| AuthController y UserController. El resultado se guarda en
| storage/api-docs/openapi.json.
|
| Diciembre de 2026: este archivo tenía claves que la versión instalada del
| paquete no usa ('scan', 'output') y le faltaban las que sí usa ('default',
| 'docs_json', 'excludes', 'base'), por eso el comando de generación no
| funcionaba. Se dejó con la estructura que espera el paquete y con los
| mismos títulos y rutas que ya tenía el proyecto.
*/

return [
    'default' => 'default',

    'documentations' => [
        'default' => [
            'api' => [
                'title' => 'Sistema Académico - Documentación API',
            ],

            'routes' => [
                // Dirección de la interfaz de Swagger
                'api' => 'api/documentation',
            ],

            'paths' => [
                'use_absolute_path' => env('L5_SWAGGER_USE_ABSOLUTE_PATH', true),
                'swagger_ui_assets_path' => env('L5_SWAGGER_UI_ASSETS_PATH', 'vendor/swagger-api/swagger-ui/dist/'),
                // Nombre del archivo generado (el que ya existía en el repositorio)
                'docs_json' => 'openapi.json',
                'docs_yaml' => 'openapi.yaml',
                'format_to_use_for_docs' => env('L5_FORMAT_TO_USE_FOR_DOCS', 'json'),
                // Carpetas donde se buscan las anotaciones @OA
                'annotations' => [
                    base_path('app'),
                ],
            ],
        ],
    ],

    'defaults' => [
        'routes' => [
            // Dirección del JSON generado
            'docs' => 'api/docs',
            'oauth2_callback' => 'api/oauth2-callback',
            'middleware' => [
                'api' => [],
                'asset' => [],
                'docs' => [],
                'oauth2_callback' => [],
            ],
            'group_options' => [],
        ],

        'paths' => [
            'docs' => storage_path('api-docs'),
            'views' => base_path('resources/views/vendor/l5-swagger'),
            'base' => env('L5_SWAGGER_BASE_PATH', null),
            'excludes' => [],
        ],

        'scanOptions' => [
            'default_processors_configuration' => [],
            'analyser' => null,
            'analysis' => null,
            'processors' => [],
            'pattern' => null,
            'exclude' => [
                base_path('app/Http/Controllers/Controller.php'),
            ],
            'open_api_spec_version' => env('L5_SWAGGER_OPEN_API_SPEC_VERSION', \L5Swagger\Generator::OPEN_API_DEFAULT_SPEC_VERSION),
        ],

        // El esquema de seguridad "bearerAuth" (token de Sanctum) está
        // definido con @OA\SecurityScheme en AuthController.
        'securityDefinitions' => [
            'securitySchemes' => [],
            'security' => [],
        ],

        // En true regenera la documentación en cada visita (útil solo en desarrollo)
        'generate_always' => env('L5_SWAGGER_GENERATE_ALWAYS', false),
        'generate_yaml_copy' => env('L5_SWAGGER_GENERATE_YAML_COPY', false),
        'proxy' => false,
        'additional_config_url' => null,
        'operations_sort' => env('L5_SWAGGER_OPERATIONS_SORT', null),
        'validator_url' => null,

        'ui' => [
            'display' => [
                'dark_mode' => env('L5_SWAGGER_UI_DARK_MODE', false),
                'doc_expansion' => env('L5_SWAGGER_UI_DOC_EXPANSION', 'none'),
                'filter' => env('L5_SWAGGER_UI_FILTERS', true),
            ],
            'authorization' => [
                // Recordar el token entre recargas de la página de Swagger
                'persist_authorization' => env('L5_SWAGGER_UI_PERSIST_AUTHORIZATION', true),
                'oauth2' => [
                    'use_pkce_with_authorization_code_grant' => false,
                ],
            ],
        ],

        'constants' => [
            'L5_SWAGGER_CONST_HOST' => env('L5_SWAGGER_CONST_HOST', 'http://127.0.0.1:8000'),
        ],
    ],
];
