<?php

declare(strict_types=1);

final class Http
{
    private const MAX_JSON_BYTES = 16 * 1024;
    private const TOKEN_BYTES = 32;

    public static function get(string $configFile, callable $handler): void
    {
        self::dispatch('GET', $configFile, $handler);
    }

    public static function post(string $configFile, callable $handler): void
    {
        self::dispatch('POST', $configFile, static function (array $config, bool $secure) use ($handler): void {
            $body = self::jsonBody();
            $identity = self::identity($secure, requireCsrf: true);
            self::sendJson($handler($config, $identity, $body));
        });
    }

    private static function dispatch(string $method, string $configFile, callable $handler): void
    {
        ini_set('display_errors', '0');
        header('Cache-Control: no-store, no-transform');
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');

        try {
            require_once __DIR__ . '/GameError.php';
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
                header('Allow: ' . $method);
                throw new GameError(405, 'method_not_allowed', 'Diese HTTP-Methode ist nicht erlaubt.');
            }

            $config = self::config($configFile);
            $handler($config, self::secureTransport($config));
        } catch (GameError $error) {
            if ($error->status >= 500) {
                self::logException($error);
            }
            self::sendError($error->status, $error->errorCode, $error->playerMessage);
        } catch (Throwable $error) {
            self::logException($error);
            self::sendError(500, 'internal_error', 'Ein interner Serverfehler ist aufgetreten.');
        }
    }

    private static function config(string $file): array
    {
        // A misplaced BOM or other output in the private config must not reach the response.
        ob_start();
        try {
            $config = require $file;
            $hasOutput = ob_get_length() !== 0;
        } finally {
            ob_end_clean();
        }

        if ($hasOutput || !is_array($config)) {
            throw new RuntimeException('Invalid application configuration.');
        }
        foreach (['dsn', 'dbUser', 'dbPassword', 'catalogFile', 'clipDir'] as $key) {
            if (!is_string($config[$key] ?? null)) {
                throw new RuntimeException('Invalid string in application configuration: ' . $key);
            }
        }
        foreach (['demo', 'allowInsecureLocal'] as $key) {
            if (!is_bool($config[$key] ?? null)) {
                throw new RuntimeException('Invalid boolean in application configuration: ' . $key);
            }
        }

        return $config;
    }

    private static function secureTransport(array $config): bool
    {
        if (in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)) {
            return true;
        }

        // Require a loopback peer and loopback Host in development (also rules out DNS rebinding).
        if ($config['allowInsecureLocal'] === true
            && PHP_SAPI === 'cli-server'
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
            && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/i', $_SERVER['HTTP_HOST'] ?? '') === 1
        ) {
            return false;
        }

        throw new GameError(403, 'https_required', 'Bitte öffne SongGuessr über HTTPS.');
    }

    public static function sessionCsrf(bool $secure): string
    {
        return self::readSession($secure, true)['csrf'] ?? throw new RuntimeException('Could not initialize session.');
    }

    public static function identity(bool $secure, bool $requireCsrf = false): string
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if ($requireCsrf && !self::isToken($token)) {
            throw new GameError(403, 'csrf_invalid', 'Die Sitzung ist ungültig. Bitte lade die Seite neu.');
        }

        $session = self::readSession($secure, false);
        if ($requireCsrf && ($session === null || !hash_equals($session['csrf'], $token))) {
            throw new GameError(403, 'csrf_invalid', 'Die Sitzung ist ungültig. Bitte lade die Seite neu.');
        }
        if ($session === null) {
            throw new GameError(401, 'session_required', 'Bitte lade die Seite neu, um eine Sitzung zu öffnen.');
        }

        return $session['identity'];
    }

    /** @return array{identity: string, csrf: string}|null */
    private static function readSession(bool $secure, bool $initialize): ?array
    {
        $name = $secure ? '__Host-SongGuessr' : 'SongGuessrLocal';
        if (!$initialize && !is_string($_COOKIE[$name] ?? null)) {
            return null;
        }

        if (session_name($name) === false || !session_start([
            'use_strict_mode' => 1,
            'use_cookies' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
            'cookie_lifetime' => 0,
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_secure' => $secure ? 1 : 0,
            'cookie_httponly' => 1,
            'cookie_samesite' => 'Lax',
            'cache_limiter' => '',
        ])) {
            throw new RuntimeException('Could not start PHP session.');
        }

        try {
            $identity = $_SESSION['identity'] ?? null;
            $csrf = $_SESSION['csrf'] ?? null;
            if (!self::isToken($identity) || !self::isToken($csrf)) {
                if (!$initialize) {
                    return null;
                }
                $identity = bin2hex(random_bytes(self::TOKEN_BYTES));
                $csrf = bin2hex(random_bytes(self::TOKEN_BYTES));
                $_SESSION['identity'] = $identity;
                $_SESSION['csrf'] = $csrf;
            }

            return ['identity' => $identity, 'csrf' => $csrf];
        } finally {
            // End the PHP session before any room transaction or audio streaming.
            if (!session_write_close()) {
                throw new RuntimeException('Could not close PHP session.');
            }
        }
    }

    private static function isToken(mixed $value): bool
    {
        return is_string($value)
            && strlen($value) === 2 * self::TOKEN_BYTES
            && preg_match('/\A[0-9a-f]+\z/', $value) === 1;
    }

    private static function jsonBody(): array
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (preg_match('~\A[ \t]*application/json(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?[ \t]*\z~i', $type) !== 1) {
            throw new GameError(415, 'unsupported_media_type', 'Bitte sende JSON mit Content-Type: application/json.');
        }

        $length = (string) ($_SERVER['CONTENT_LENGTH'] ?? '');
        if ($length !== '' && preg_match('/\A[0-9]+\z/', $length) !== 1) {
            throw new GameError(400, 'invalid_request', 'Die Anfrage ist ungültig.');
        }
        if ((int) $length > self::MAX_JSON_BYTES) {
            throw new GameError(413, 'body_too_large', 'Die Anfrage ist zu groß.');
        }
        $raw = file_get_contents('php://input', false, null, 0, self::MAX_JSON_BYTES + 1);
        if ($raw === false) {
            throw new GameError(400, 'invalid_request', 'Die Anfrage konnte nicht gelesen werden.');
        }
        if (strlen($raw) > self::MAX_JSON_BYTES) {
            throw new GameError(413, 'body_too_large', 'Die Anfrage ist zu groß.');
        }
        if (($length !== '' && strlen($raw) !== (int) $length) || !str_starts_with(ltrim($raw, " \t\r\n"), '{')) {
            throw new GameError(400, 'invalid_json', 'Die Anfrage muss ein gültiges JSON-Objekt enthalten.');
        }
        try {
            return json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new GameError(400, 'invalid_json', 'Die Anfrage muss ein gültiges JSON-Objekt enthalten.');
        }
    }

    public static function stringField(array $input, string $key): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new GameError(400, 'invalid_request', 'Dieses Feld muss als Text angegeben werden: ' . $key . '.');
        }

        return $value;
    }

    public static function game(array $config): Game
    {
        require_once __DIR__ . '/Game.php';

        $dsn = rtrim($config['dsn'], ';');
        if (!str_starts_with($dsn, 'mysql:')) {
            throw new RuntimeException('A MySQL DSN is required.');
        }
        if (!str_ends_with($dsn, ';charset=utf8mb4')) {
            $dsn .= ';charset=utf8mb4';
        }
        $pdo = new PDO($dsn, $config['dbUser'], $config['dbPassword'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        $fixture = PHP_SAPI === 'cli-server' && $config['allowInsecureLocal'] && $config['demo'] ? $config : [];
        return new Game($pdo, $config, orderSongs: $fixture['orderSongs'] ?? null, clock: $fixture['clock'] ?? null);
    }

    public static function sendJson(array $payload, int $status = 200): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
    }

    private static function sendError(int $status, string $code, string $message): void
    {
        if (!headers_sent()) {
            header_remove('Content-Length');
            self::sendJson(['error' => ['code' => $code, 'message' => $message]], $status);
        }
    }

    private static function logException(Throwable $error): void
    {
        // Exception messages and traces may contain paths, DSNs or credentials.
        error_log(sprintf('[SongGuessr API] %s in %s:%d', $error::class, basename($error->getFile()), $error->getLine()));
    }

    /** @param array{path: string, mime: string} $clip */
    public static function sendClip(array $clip): void
    {
        if (preg_match('~\Aaudio/[a-z0-9][a-z0-9.+-]*\z~i', $clip['mime']) !== 1) {
            throw new RuntimeException('Invalid audio MIME type.');
        }

        // Resolve only the server-selected file to a local filesystem path, never a stream wrapper.
        $path = realpath($clip['path']);
        $input = $path !== false && is_file($path) ? @fopen($path, 'rb') : false;
        if ($input === false) {
            throw new GameError(404, 'clip_unavailable', 'Der Audioausschnitt ist nicht verfügbar.');
        }

        try {
            $stat = fstat($input);
            if ($stat === false || $stat['size'] <= 0) {
                throw new GameError(404, 'clip_unavailable', 'Der Audioausschnitt ist nicht verfügbar.');
            }
            $size = $stat['size'];
            ini_set('zlib.output_compression', '0');
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Could not open audio response stream.');
            }

            try {
                header('Content-Type: ' . $clip['mime']);
                header('Content-Length: ' . $size);
                header('Accept-Ranges: none');
                if (@stream_copy_to_stream($input, $output, $size) !== $size) {
                    // JSON cannot replace a partially sent clip; the length lets clients detect truncation.
                    error_log('[SongGuessr API] Incomplete audio response.');
                }
            } finally {
                fclose($output);
            }
        } finally {
            fclose($input);
        }
    }
}
