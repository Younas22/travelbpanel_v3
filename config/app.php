<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    | Hosts that must not appear in search engines (comma separated). Our public
    | demo is listed by default; client installations are never affected.
    */
    'noindex_hosts' => env('NOINDEX_HOSTS', 'demo.travelbookingpanel.com'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    | Flight search form: default From / To airport codes on the home page
    | (e.g. FLIGHT_DEFAULT_FROM=DXB). Set to an empty value to leave the
    | field blank; leave the line out to keep DXB / LHE.
    */
    'flight_default_from' => env('FLIGHT_DEFAULT_FROM', 'DXB'),
    'flight_default_to' => env('FLIGHT_DEFAULT_TO', 'LHE'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    // 'locale' => env('APP_LOCALE', 'en'),
    // 'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
    // 'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    // Login page design: 'classic' (admin/auth/login) or 'flight' (admin/auth/login-flight).
    // Set LOGIN_PAGE=flight in .env to switch; /login-flight always previews the flight design.
    'login_page' => env('LOGIN_PAGE', 'classic'),

    'locale' => env('APP_LOCALE', 'nl'),           // default language Dutch
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'nl'),  // fallback bhi Dutch
    'faker_locale' => env('APP_FAKER_LOCALE', 'nl_NL'),     // faker data Dutch ke liye

    /*
    |--------------------------------------------------------------------------
    | Supported Languages
    |--------------------------------------------------------------------------
    |
    | List of supported languages for the application
    |
    */


'supported_languages' => [
    // Global / Default
    'en' => 'English',

    // Europe (high tourism)
    'fr' => 'French',        // France, Belgium, Africa
    'de' => 'German',        // Germany, Austria, Switzerland
    'es' => 'Spanish',       // Spain, Latin America
    'it' => 'Italian',       // Italy
    'pt' => 'Portuguese',    // Portugal, Brazil
    'nl' => 'Dutch',         // Netherlands
    'ru' => 'Russian',       // Russia, Eastern Europe
    'tr' => 'Turkish',       // Turkey
    'el' => 'Greek',         // Greece
    'sv' => 'Swedish',       // Scandinavia
    'no' => 'Norwegian',
    'da' => 'Danish',
    'fi' => 'Finnish',
    'pl' => 'Polish',
    'cs' => 'Czech',
    'hu' => 'Hungarian',

    // Middle East (Umrah / Hajj / Gulf travel)
    'ar' => 'Arabic',
    'fa' => 'Persian',
    'ur' => 'Urdu',

    // South Asia (mass travel)
    'hi' => 'Hindi',
    'bn' => 'Bengali',
    'pa' => 'Punjabi',
    'ta' => 'Tamil',
    'te' => 'Telugu',
    'ml' => 'Malayalam',
    'mr' => 'Marathi',
    'gu' => 'Gujarati',
    'ne' => 'Nepali',
    'si' => 'Sinhala',

    // East Asia (high outbound tourism)
    'cn' => 'Chinese',       // China
    'ja' => 'Japanese',      // Japan
    'ko' => 'Korean',

    // Southeast Asia
    'th' => 'Thai',
    'ms' => 'Malay',
    'id' => 'Indonesian',
    'vi' => 'Vietnamese',
    'km' => 'Khmer',

    // Africa (growing travel market)
    'sw' => 'Swahili',
    'am' => 'Amharic',
    'ha' => 'Hausa',

    // Others useful for international tourists
    'he' => 'Hebrew',
    'ro' => 'Romanian',
    'bg' => 'Bulgarian',
],



    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],



    'providers' => [

        /*
        * Laravel Framework Service Providers...
        */
        Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Broadcasting\BroadcastServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class,
        Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Foundation\Providers\ConsoleSupportServiceProvider::class,
        Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class,
        Illuminate\Encryption\EncryptionServiceProvider::class,
        Illuminate\Filesystem\FilesystemServiceProvider::class,
        Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        Illuminate\Hashing\HashServiceProvider::class,
        Illuminate\Mail\MailServiceProvider::class,
        Illuminate\Notifications\NotificationServiceProvider::class,
        Illuminate\Pagination\PaginationServiceProvider::class,
        Illuminate\Pipeline\PipelineServiceProvider::class,
        Illuminate\Queue\QueueServiceProvider::class,
        Illuminate\Redis\RedisServiceProvider::class,
        Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class,
        Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class,
        Illuminate\View\ViewServiceProvider::class,

        /*
        * Application Service Providers...
        */
        App\Providers\AppServiceProvider::class,
        // App\Providers\BroadcastServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
    ],

];
