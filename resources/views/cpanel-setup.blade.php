<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Adecuación cPanel · Calculadora Capybaras Digitales</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #161E11;
            color: #FDFBF7;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 560px;
            background: #213414;
            border: 1px solid #3c5d23;
            border-radius: 20px;
            padding: 28px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
        }
        h1 { margin: 0 0 6px; font-size: 20px; color: #f6be3b; }
        p.sub { margin: 0 0 20px; font-size: 13px; color: #d8ddd3; line-height: 1.5; }
        .status-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 18px;
            font-size: 12px;
        }
        .pill {
            padding: 5px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
        }
        .pill.warn { border-color: #DAA520; color: #f6be3b; }
        label.field-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 6px;
            color: #dce6d1;
        }
        input[type="password"] {
            width: 100%;
            padding: 11px 14px;
            border-radius: 10px;
            border: 1px solid #4a6b32;
            background: #121b0c;
            color: #ffffff;
            font-size: 14px;
            margin-bottom: 16px;
        }
        .checks {
            display: grid;
            gap: 10px;
            margin-bottom: 20px;
            padding: 14px;
            border-radius: 12px;
            background: rgba(0, 0, 0, 0.22);
        }
        .check-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: 13px;
            line-height: 1.4;
            cursor: pointer;
        }
        .check-item input { margin-top: 2px; accent-color: #DAA520; }
        button {
            width: 100%;
            padding: 13px 18px;
            border: 0;
            border-radius: 12px;
            background: #835425;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover { background: #9c6630; }
        .alert {
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 16px;
        }
        .alert.error { background: rgba(220, 38, 38, 0.2); border: 1px solid #ef4444; color: #fecaca; }
        .results { display: grid; gap: 8px; margin-bottom: 18px; }
        .res-item {
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 12px;
            background: rgba(0, 0, 0, 0.28);
            border-left: 4px solid #4ade80;
        }
        .res-item.error { border-left-color: #ef4444; }
        .res-item.warning { border-left-color: #f6be3b; }
        .res-item strong { display: block; margin-bottom: 2px; }
        .note {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            font-size: 12px;
            color: #cbd5c0;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>Adecuación de Producción · cPanel</h1>
        <p class="sub">
            Ejecuta tareas de inicialización y limpieza de caché sin acceso SSH.
        </p>

        <div class="status-row">
            <span class="pill {{ $hasEnvFile ? '' : 'warn' }}">
                {{ $hasEnvFile ? '.env detectado' : 'Falta .env' }}
            </span>
            <span class="pill {{ $hasPlaceholderKey ? 'warn' : '' }}">
                {{ $hasPlaceholderKey ? 'APP_KEY pendiente' : 'APP_KEY configurado' }}
            </span>
        </div>

        @if (!empty($error))
            <div class="alert error">{{ $error }}</div>
        @endif

        @if (!empty($results))
            <div class="results">
                @foreach ($results as $item)
                    <div class="res-item {{ $item['status'] }}">
                        <strong>{{ $item['label'] }}</strong>
                        <span>{{ $item['detail'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('cpanel.setup') }}">
            <label class="field-label" for="token">DEPLOY_SETUP_TOKEN</label>
            <input type="password" id="token" name="token" required autocomplete="off"
                placeholder="Pega el token configurado en tu .env">

            <div class="checks">
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="clear_cache" checked>
                    <span><strong>Limpiar cachés previas</strong> (optimize:clear, vistas compiladas y bootstrap/cache)</span>
                </label>
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="generate_key" {{ $hasPlaceholderKey ? 'checked' : '' }}>
                    <span><strong>Generar APP_KEY</strong> (solo si está vacío o con placeholder)</span>
                </label>
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="run_migrations">
                    <span><strong>Ejecutar migraciones</strong> (<code>migrate --force</code> en MySQL)</span>
                </label>
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="storage_link">
                    <span><strong>Crear enlace <code>public/storage</code></strong> (opcional si cPanel permite symlinks)</span>
                </label>
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="build_cache" checked>
                    <span><strong>Cachear producción</strong> (config:cache, route:cache y view:cache)</span>
                </label>
                <label class="check-item">
                    <input type="checkbox" name="actions[]" value="disable_after">
                    <span><strong>Desactivar esta ruta al finalizar</strong> (vacía <code>DEPLOY_SETUP_TOKEN</code> en <code>.env</code>)</span>
                </label>
            </div>

            <button type="submit">Ejecutar adecuación</button>
        </form>

        <div class="note">
            <strong>Importante:</strong> cuando finalices la adecuación, elimina o deja vacío
            <code>DEPLOY_SETUP_TOKEN=</code> en tu archivo <code>.env</code> de cPanel para desactivar esta ruta (responderá <code>404</code>).
        </div>
    </div>
</body>
</html>
