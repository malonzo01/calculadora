<?php

namespace App\Http\Controllers;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class CpanelSetupController extends Controller
{
    private const MIN_TOKEN_LENGTH = 16;

    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 600;

    /**
     * Renderiza el panel de adecuación para entornos sin terminal y ejecuta tareas seguras bajo token.
     */
    public function handle(Request $request): Response
    {
        $expectedToken = $this->resolveExpectedToken();

        if (strlen($expectedToken) < self::MIN_TOKEN_LENGTH) {
            abort(404);
        }

        $limiter = $this->rateLimiter();
        $limiterKey = 'cpanel-setup:'.$request->ip();

        if ($request->isMethod('get')) {
            return $this->renderView([
                'results' => [],
                'error' => null,
                'hasPlaceholderKey' => $this->hasPlaceholderAppKey(),
                'hasEnvFile' => File::exists(base_path('.env')),
            ]);
        }

        if ($limiter->tooManyAttempts($limiterKey, self::MAX_ATTEMPTS)) {
            $seconds = $limiter->availableIn($limiterKey);

            return $this->renderView([
                'results' => [],
                'error' => "Demasiados intentos fallidos. Espera {$seconds} segundos antes de volver a intentarlo.",
                'hasPlaceholderKey' => $this->hasPlaceholderAppKey(),
                'hasEnvFile' => File::exists(base_path('.env')),
            ], 429);
        }

        $providedToken = (string) ($request->input('token') ?? $request->header('X-Setup-Token') ?? '');

        if (! hash_equals($expectedToken, $providedToken)) {
            $limiter->hit($limiterKey, self::DECAY_SECONDS);

            return $this->renderView([
                'results' => [],
                'error' => 'Token de adecuación inválido.',
                'hasPlaceholderKey' => $this->hasPlaceholderAppKey(),
                'hasEnvFile' => File::exists(base_path('.env')),
            ], 403);
        }

        $limiter->clear($limiterKey);

        $results = $this->executeSelectedActions($request);

        return $this->renderView([
            'results' => $results,
            'error' => null,
            'hasPlaceholderKey' => $this->hasPlaceholderAppKey(),
            'hasEnvFile' => File::exists(base_path('.env')),
        ]);
    }

    /**
     * @return list<array{label: string, status: string, detail: string}>
     */
    protected function executeSelectedActions(Request $request): array
    {
        $actions = (array) $request->input('actions', []);
        $results = [];

        if (in_array('clear_cache', $actions, true)) {
            $results[] = $this->runStep('Limpiar cachés y vistas compiladas', function (): string {
                $purged = $this->purgeCompiledFiles();
                Artisan::call('optimize:clear');
                config(['database' => require config_path('database.php')]);
                DB::purge();

                return "optimize:clear ejecutado ({$purged} archivos temporales eliminados).";
            });
        }

        if (in_array('generate_key', $actions, true)) {
            $results[] = $this->runStep('Generar APP_KEY si falta o es placeholder', function (): string {
                return $this->ensureAppKey();
            });
        }

        if (in_array('run_migrations', $actions, true)) {
            $results[] = $this->runStep('Ejecutar migraciones de base de datos', function (): string {
                Artisan::call('migrate', ['--force' => true]);

                return trim(Artisan::output()) ?: 'Migraciones aplicadas correctamente.';
            });
        }

        if (in_array('storage_link', $actions, true)) {
            $results[] = $this->runStep('Crear enlace simbólico de storage', function (): string {
                Artisan::call('storage:link');

                return trim(Artisan::output()) ?: 'Enlace public/storage creado.';
            });
        }

        if (in_array('disable_after', $actions, true)) {
            $results[] = $this->runStep('Desactivar ruta de adecuación en .env', function (): string {
                return $this->clearSetupTokenInEnv();
            });
        }

        if (in_array('build_cache', $actions, true)) {
            $results[] = $this->runStep('Compilar cachés de producción (config, route, view)', function (): string {
                Artisan::call('config:cache');
                Artisan::call('route:cache');
                Artisan::call('view:cache');

                return 'Cachés de configuración, rutas y vistas generadas.';
            });
        }

        if ($results === []) {
            $results[] = [
                'label' => 'Sin acciones seleccionadas',
                'status' => 'warning',
                'detail' => 'Selecciona al menos una tarea para ejecutar.',
            ];
        }

        return $results;
    }

    /**
     * @param  callable(): string  $callback
     * @return array{label: string, status: string, detail: string}
     */
    protected function runStep(string $label, callable $callback): array
    {
        try {
            $detail = $callback();

            return [
                'label' => $label,
                'status' => 'ok',
                'detail' => $detail,
            ];
        } catch (Throwable $e) {
            return [
                'label' => $label,
                'status' => 'error',
                'detail' => $e->getMessage(),
            ];
        }
    }

    protected function purgeCompiledFiles(): int
    {
        $purged = 0;

        $viewsDir = storage_path('framework/views');
        if (File::isDirectory($viewsDir)) {
            foreach (File::files($viewsDir) as $file) {
                if ($file->getFilename() !== '.gitignore' && @unlink($file->getPathname())) {
                    $purged++;
                }
            }
        }

        $bootstrapCacheFiles = [
            'config.php',
            'routes-v7.php',
            'routes.php',
            'events.php',
            'compiled.php',
        ];

        foreach ($bootstrapCacheFiles as $fileName) {
            $path = base_path('bootstrap/cache/'.$fileName);
            if (File::exists($path) && @unlink($path)) {
                $purged++;
            }
        }

        return $purged;
    }

    protected function ensureAppKey(): string
    {
        $envPath = base_path('.env');
        if (! File::exists($envPath)) {
            return 'No existe el archivo .env; renombra .env.production a .env primero.';
        }

        if (! $this->hasPlaceholderAppKey()) {
            return 'Ya existe un APP_KEY válido configurado; se conservó sin cambios.';
        }

        $newKey = 'base64:'.base64_encode(random_bytes(32));
        $contents = File::get($envPath);

        if (preg_match('/^APP_KEY=.*$/m', $contents) === 1) {
            $updated = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$newKey, $contents, 1);
        } else {
            $updated = "APP_KEY={$newKey}\n".$contents;
        }

        File::put($envPath, $updated);
        putenv("APP_KEY={$newKey}");
        $_ENV['APP_KEY'] = $newKey;
        $_SERVER['APP_KEY'] = $newKey;
        config(['app.key' => $newKey]);

        return 'Nuevo APP_KEY generado y guardado en .env.';
    }

    protected function clearSetupTokenInEnv(): string
    {
        $envPath = base_path('.env');
        if (! File::exists($envPath)) {
            return 'No existe .env; no se modificó el token.';
        }

        $contents = File::get($envPath);
        if (preg_match('/^DEPLOY_SETUP_TOKEN=.*$/m', $contents) === 1) {
            $updated = (string) preg_replace('/^DEPLOY_SETUP_TOKEN=.*$/m', 'DEPLOY_SETUP_TOKEN=', $contents, 1);
            File::put($envPath, $updated);
        }

        putenv('DEPLOY_SETUP_TOKEN=');
        $_ENV['DEPLOY_SETUP_TOKEN'] = '';
        $_SERVER['DEPLOY_SETUP_TOKEN'] = '';
        config(['app.deploy_setup_token' => '']);

        return 'DEPLOY_SETUP_TOKEN vaciado en .env. Esta ruta quedará cerrada (404).';
    }

    protected function resolveExpectedToken(): string
    {
        $configured = (string) config('app.deploy_setup_token', '');

        if (! app()->runningUnitTests() && File::exists(base_path('.env'))) {
            $envContents = File::get(base_path('.env'));
            if (preg_match('/^DEPLOY_SETUP_TOKEN=(.*)$/m', $envContents, $matches) === 1) {
                $envToken = trim($matches[1], " \t\n\r\0\x0B\"'");

                return $envToken;
            }

            return '';
        }

        return $configured;
    }

    protected function hasPlaceholderAppKey(): bool
    {
        $key = (string) config('app.key', '');

        return $key === '' || str_starts_with($key, 'base64:REEMPLAZAR');
    }

    protected function rateLimiter(): RateLimiter
    {
        $store = app()->runningUnitTests()
            ? Cache::store()
            : Cache::store('file');

        return new RateLimiter($store);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function renderView(array $data, int $status = 200): Response
    {
        return response()
            ->view('cpanel-setup', $data, $status)
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}
