<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Settings → System info: application, server, PHP, extensions, database,
 * disk space and directory permissions. Read-only. Secrets are never shown: no passwords,
 * no APP_KEY, the license key only masked, phpinfo() without environment / request variables.
 */
class SystemInfoController extends Controller
{
    /** Extensions this project needs (Laravel + suppliers + WebBeds SQLite + images + PDFs). */
    private const CRITICAL = [
        'openssl'   => 'Encryption, HTTPS calls to suppliers and payment gateways',
        'pdo'       => 'Database access',
        'pdo_mysql' => 'MySQL database',
        'pdo_sqlite'=> 'WebBeds city database (database/webbeds.db)',
        'mbstring'  => 'Multi-byte text (Arabic, Urdu, Chinese…)',
        'tokenizer' => 'Laravel framework',
        'xml'       => 'XML supplier APIs (WebBeds, Sabre)',
        'dom'       => 'XML / HTML parsing',
        'ctype'     => 'Laravel framework',
        'json'      => 'JSON APIs',
        'curl'      => 'Supplier and payment gateway API calls',
        'fileinfo'  => 'File uploads (passports, images)',
        'bcmath'    => 'Accurate money calculations',
        'gd'        => 'Image resizing',
        'zip'       => 'Imports / exports',
        'intl'      => 'Number, date and currency formatting',
        'sodium'    => 'Modern encryption',
        'filter'    => 'Input validation',
        'session'   => 'User sessions',
    ];

    private const RECOMMENDED_INI = [
        // key => [minimum, unit-type, why]
        'memory_limit'        => ['256M', 'bytes', 'Large supplier responses (flight search)'],
        'max_execution_time'  => [120, 'seconds', 'Supplier booking / ticketing calls can take up to 2 minutes'],
        'upload_max_filesize' => ['10M', 'bytes', 'Passport / document uploads'],
        'post_max_size'       => ['12M', 'bytes', 'Must be larger than upload_max_filesize'],
        'max_input_vars'      => [3000, 'number', 'Big admin forms (settings, translations)'],
    ];

    public function index()
    {
        return view('admin-nova.system-info.index', [
            'app'         => $this->application(),
            'server'      => $this->server(),
            'phpConfig'   => $this->phpConfig(),
            'critical'    => $this->critical(),
            'extensions'  => $this->extensions(),
            'database'    => $this->database(),
            'disk'        => $this->disk(),
            'permissions' => $this->permissions(),
        ]);
    }

    /** phpinfo() for the "PHP information" section — without environment and request variables (secrets). */
    public function phpinfo()
    {
        ob_start();
        phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES | INFO_LICENSE);
        $html = (string) ob_get_clean();
        // keep only the body, page is shown inside our own layout (iframe)
        if (preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $m)) $html = $m[1];
        $style = '<style>body{font:13px/1.45 system-ui,sans-serif;margin:0;padding:16px;color:#111827;background:#fff}'
            . 'table{border-collapse:collapse;width:100%;margin:0 0 18px;table-layout:fixed}td,th{border:1px solid #E5E7EB;padding:6px 10px;vertical-align:top;word-break:break-word;text-align:left}'
            . '.e{background:#F8FAFC;font-weight:600;width:32%}.h{background:#EFF6FF}.v{background:#fff}h1,h2{font-size:15px;margin:22px 0 8px}img{display:none}hr{display:none}a{color:#2563EB}</style>';
        return response('<!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex">' . $style . '</head><body>' . $html . '</body></html>')
            ->header('X-Frame-Options', 'SAMEORIGIN')->header('Cache-Control', 'no-store');
    }

    // ─────────────────────────────────────────────────────────────

    private function application(): array
    {
        $license = app(\App\Services\LicenseGuard::class);
        $key = $license->licenseKey();
        $masked = $key ? preg_replace('/^([A-Z0-9]{4})-[A-Z0-9]{4}-[A-Z0-9]{4}-([A-Z0-9]{4})$/', '$1-••••-••••-$2', $key) : null;
        $cert = null;
        try {
            $cert = $license->savedCertificate(request()->getHost());
        } catch (\Throwable $e) {
        }
        $git = $this->git();

        return [
            'Application name' => getSetting('business_name', 'main') ?: config('app.name'),
            'APP_NAME (.env)'  => config('app.name'),
            'Version'          => $git['version'] ?? 'Not tracked',
            'Last update'      => $git['date'] ?? '—',
            'Laravel version'  => app()->version(),
            'PHP version'      => PHP_VERSION,
            'Environment'      => app()->environment(),
            'Debug mode'       => config('app.debug') ? ['On — turn off on the live site (APP_DEBUG=false)', 'warn'] : ['Off', 'ok'],
            'Site URL'         => url('/'),
            'APP_URL (.env)'   => config('app.url') . (rtrim((string) config('app.url'), '/') !== rtrim(url('/'), '/') ? ' (differs from the site URL — scheduled jobs use APP_URL)' : ''),
            'Timezone'         => config('app.timezone') . ' · now ' . now()->format('Y-m-d H:i:s T'),
            'PHP timezone'     => date_default_timezone_get(),
            'Locale'           => app()->getLocale(),
            'License key'      => $masked ? [$masked, $license->isConfigured() ? 'ok' : 'warn'] : ['Not set', 'bad'],
            'License status'   => $cert ? ['Valid' . (!empty($cert['exp']) ? ' · certificate until ' . date('Y-m-d', (int) $cert['exp']) : ''), 'ok'] : ['No valid certificate saved', 'warn'],
            'Cache driver'     => config('cache.default'),
            'Session driver'   => config('session.driver'),
            'Queue driver'     => config('queue.default'),
            'Mail driver'      => config('mail.default'),
            'Config cached'    => app()->configurationIsCached() ? 'Yes' : 'No',
            'Routes cached'    => app()->routesAreCached() ? 'Yes' : 'No',
            'Maintenance mode' => app()->isDownForMaintenance() ? ['On', 'warn'] : ['Off', 'ok'],
        ];
    }

    private function server(): array
    {
        $ip = $_SERVER['SERVER_ADDR'] ?? (gethostbyname(gethostname()) ?: null);
        return [
            'Operating system' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')',
            'Hostname'         => gethostname() ?: '—',
            'Server software'  => $_SERVER['SERVER_SOFTWARE'] ?? '—',
            'Server IP'        => $ip ?: '—',
            'Server port'      => $_SERVER['SERVER_PORT'] ?? '—',
            'Protocol'         => request()->secure() ? ['HTTPS', 'ok'] : ['HTTP — use HTTPS on the live site', 'warn'],
            'PHP SAPI'         => PHP_SAPI,
            'PHP binary'       => PHP_BINARY,
            'Run as user'      => function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '—') : get_current_user(),
            'Document root'    => $_SERVER['DOCUMENT_ROOT'] ?? '—',
            'Project path'     => base_path(),
            'Server time'      => date('Y-m-d H:i:s T'),
            'Your IP'          => request()->ip(),
        ];
    }

    private function phpConfig(): array
    {
        $rows = [];
        foreach (self::RECOMMENDED_INI as $key => [$min, $type, $why]) {
            $val = ini_get($key);
            $ok = match ($type) {
                'bytes'   => $val === '-1' || $this->bytes($val) >= $this->bytes((string) $min),
                'seconds' => (int) $val === 0 || (int) $val >= $min,
                default   => (int) $val >= $min,
            };
            $rows[$key] = ['value' => $val === '-1' ? 'Unlimited' : ($type === 'seconds' && (int) $val === 0 ? 'Unlimited' : $val), 'min' => $min, 'why' => $why, 'ok' => $ok];
        }
        $plain = [
            'max_input_time', 'max_file_uploads', 'default_socket_timeout', 'allow_url_fopen', 'display_errors', 'log_errors', 'error_reporting',
            'date.timezone', 'serialize_precision', 'precision', 'session.gc_maxlifetime', 'opcache.enable', 'opcache.memory_consumption', 'short_open_tag', 'file_uploads',
        ];
        foreach ($plain as $key) {
            $val = ini_get($key);
            $note = match ($key) {
                'display_errors' => in_array(strtolower((string) $val), ['1', 'on', 'stdout'], true) ? 'Turn off on the live site' : null,
                'serialize_precision' => (string) $val !== '-1' ? 'Recommended -1 (PKFARE prices are sent safely either way)' : null,
                'opcache.enable' => !$val ? 'Turn on for speed' : null,
                'allow_url_fopen' => !$val ? 'Needed for some downloads' : null,
                default => null,
            };
            $rows[$key] = ['value' => $val === false ? 'Not set' : ($val === '' ? 'Off / empty' : ($val === '1' ? 'On' : $val)), 'min' => null, 'why' => $note, 'ok' => $note === null];
        }
        $rows['disable_functions'] = ['value' => ini_get('disable_functions') ?: 'None', 'min' => null, 'why' => null, 'ok' => true];
        return $rows;
    }

    private function critical(): array
    {
        $out = [];
        foreach (self::CRITICAL as $ext => $why) {
            $loaded = extension_loaded($ext);
            $out[$ext] = ['why' => $why, 'loaded' => $loaded, 'version' => $loaded ? (phpversion($ext) ?: PHP_VERSION) : null];
        }
        return $out;
    }

    private function extensions(): array
    {
        $list = get_loaded_extensions();
        natcasesort($list);
        return collect($list)->mapWithKeys(fn ($e) => [$e => phpversion($e) ?: ''])->all();
    }

    private function database(): array
    {
        $info = ['ok' => false];
        try {
            $conn = DB::connection();
            $name = $conn->getDatabaseName();
            $pdo = $conn->getPdo();
            $vars = collect(DB::select("SHOW VARIABLES WHERE Variable_name IN ('version','version_comment','character_set_database','collation_database','max_connections','max_allowed_packet','time_zone','innodb_buffer_pool_size','wait_timeout')"))
                ->pluck('Value', 'Variable_name');
            $tables = collect(DB::select('SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, DATA_LENGTH + INDEX_LENGTH AS size, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC', [$name]));
            $threads = collect(DB::select("SHOW STATUS WHERE Variable_name IN ('Threads_connected','Uptime')"))->pluck('Value', 'Variable_name');
            $info = [
                'ok' => true,
                'rows' => [
                    'Driver'            => $conn->getDriverName(),
                    'Server'            => trim(($vars['version_comment'] ?? '') . ' ' . ($vars['version'] ?? $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION))),
                    'Host'              => config('database.connections.' . config('database.default') . '.host') . ':' . config('database.connections.' . config('database.default') . '.port'),
                    'Database name'     => $name,
                    'Username'          => config('database.connections.' . config('database.default') . '.username'),
                    'Charset / collation' => ($vars['character_set_database'] ?? '—') . ' / ' . ($vars['collation_database'] ?? '—'),
                    'Tables'            => number_format($tables->count()),
                    'Total rows (approx.)' => number_format($tables->sum('row_count')),
                    'Database size'     => $this->human($tables->sum('size')),
                    'Max connections'   => ($vars['max_connections'] ?? '—') . ' (now ' . ($threads['Threads_connected'] ?? '?') . ' connected)',
                    'Max packet'        => isset($vars['max_allowed_packet']) ? $this->human((int) $vars['max_allowed_packet']) : '—',
                    'DB time zone'      => $vars['time_zone'] ?? '—',
                    'DB uptime'         => isset($threads['Uptime']) ? $this->duration((int) $threads['Uptime']) : '—',
                    'Migrations'        => $this->migrations(),
                ],
                'largest' => $tables->take(12)->map(fn ($t) => ['name' => $t->name, 'rows' => (int) $t->row_count, 'size' => $this->human((int) $t->size), 'engine' => $t->engine])->all(),
            ];
        } catch (\Throwable $e) {
            $info['error'] = 'Could not read the database: ' . class_basename($e);
        }
        // WebBeds SQLite file (not uploaded through git — kept on the server)
        $sqlite = database_path('webbeds.db');
        $info['sqlite'] = is_file($sqlite) ? $this->human((int) filesize($sqlite)) : null;
        return $info;
    }

    private function migrations(): array|string
    {
        try {
            $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'));
            $ran = DB::table('migrations')->pluck('migration');
            $pending = $files->diff($ran)->count();
            return $pending ? [number_format($ran->count()) . ' ran · ' . $pending . ' pending — run php artisan migrate', 'warn'] : [number_format($ran->count()) . ' ran · all up to date', 'ok'];
        } catch (\Throwable $e) {
            return '—';
        }
    }

    private function disk(): array
    {
        $path = base_path();
        $total = @disk_total_space($path) ?: 0;
        $free = @disk_free_space($path) ?: 0;
        $used = max(0, $total - $free);
        $folders = [];
        foreach ([
            'storage/logs' => storage_path('logs'),
            'storage/framework/cache' => storage_path('framework/cache'),
            'storage/framework/sessions' => storage_path('framework/sessions'),
            'storage/framework/views' => storage_path('framework/views'),
            'storage/app' => storage_path('app'),
            'public/uploads' => public_path('uploads'),
            'public/assets' => public_path('assets'),
        ] as $label => $dir) {
            if (is_dir($dir)) $folders[$label] = $this->dirSize($dir);
        }
        $log = storage_path('logs/laravel.log');
        return [
            'total' => $this->human($total), 'free' => $this->human($free), 'used' => $this->human($used),
            'percent' => $total ? round($used / $total * 100, 1) : 0,
            'folders' => collect($folders)->map(fn ($s) => ['size' => $this->human($s['bytes']), 'files' => $s['files'], 'capped' => $s['capped'], 'bytes' => $s['bytes']])->all(),
            'log' => is_file($log) ? $this->human((int) filesize($log)) : null,
        ];
    }

    private function permissions(): array
    {
        $out = [];
        foreach ([
            'storage' => storage_path(),
            'storage/app' => storage_path('app'),
            'storage/logs' => storage_path('logs'),
            'storage/framework' => storage_path('framework'),
            'storage/framework/cache' => storage_path('framework/cache'),
            'storage/framework/sessions' => storage_path('framework/sessions'),
            'storage/framework/views' => storage_path('framework/views'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
            'public/uploads' => public_path('uploads'),
            'database' => database_path(),
            '.env' => base_path('.env'),
        ] as $label => $p) {
            $exists = file_exists($p);
            $out[$label] = [
                'exists'   => $exists,
                'perms'    => $exists ? substr(sprintf('%o', fileperms($p)), -4) : null,
                'writable' => $exists && is_writable($p),
                'needs'    => $label !== '.env' && $label !== 'database',
            ];
        }
        return $out;
    }

    // ───────────────────────────── helpers ─────────────────────────────

    private function git(): array
    {
        $head = base_path('.git/HEAD');
        if (!is_file($head)) return [];
        try {
            $ref = trim((string) file_get_contents($head));
            $hash = $ref;
            if (str_starts_with($ref, 'ref: ')) {
                $refFile = base_path('.git/' . substr($ref, 5));
                $hash = is_file($refFile) ? trim((string) file_get_contents($refFile)) : '';
                if (!$hash && is_file(base_path('.git/packed-refs'))) {
                    foreach (file(base_path('.git/packed-refs')) as $line) {
                        if (str_ends_with(trim($line), substr($ref, 5))) { $hash = strtok($line, ' '); break; }
                    }
                }
            }
            $branch = str_starts_with($ref, 'ref: refs/heads/') ? substr($ref, 16) : 'detached';
            $date = is_file(base_path('.git/' . substr($ref, 5))) ? date('Y-m-d H:i', filemtime(base_path('.git/' . substr($ref, 5)))) : null;
            return ['version' => $hash ? $branch . ' @ ' . substr($hash, 0, 7) : null, 'date' => $date];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Folder size — stops after 20,000 files so the page stays fast. */
    private function dirSize(string $dir): array
    {
        $bytes = 0; $files = 0; $capped = false;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) { $bytes += $f->getSize(); $files++; }
                if ($files >= 20000) { $capped = true; break; }
            }
        } catch (\Throwable $e) {
        }
        return ['bytes' => $bytes, 'files' => $files, 'capped' => $capped];
    }

    private function bytes(string|false $v): int
    {
        $v = trim((string) $v);
        if ($v === '') return 0;
        $n = (float) $v;
        return (int) match (strtoupper(substr($v, -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n };
    }

    private function human(int|float $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
        return round($b, $i ? 1 : 0) . ' ' . $u[$i];
    }

    private function duration(int $s): string
    {
        $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60);
        return ($d ? $d . 'd ' : '') . ($h ? $h . 'h ' : '') . $m . 'm';
    }
}
