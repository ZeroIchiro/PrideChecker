<?php
declare(strict_types=1);
/**
 * PrideChecker — Routing.
 *
 * Deklarative Routentabelle (Methode, Muster, Handler, Guard) statt
 * if-Ketten. Muster unterstützen {slug} und {id}. POST-Anfragen werden
 * vor dem Handler zentral gegen CSRF geprüft.
 */

namespace PC;

final class Router
{
    public static function dispatch(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = self::requestPath();

        // Admin-Bereich darf nie durch Zwischenspeicher (Proxies, Browser-
        // Rückknopf) ausgeliefert werden.
        if (str_starts_with($path, '/admin')) {
            header('Cache-Control: no-store, max-age=0');
        }

        $allowed = [];

        foreach (Routes::all() as [$routeMethod, $pattern, $handler, $guard]) {
            $regex = self::compile($pattern);
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            if ($routeMethod !== '*' && $routeMethod !== $method) {
                $allowed[] = $routeMethod;
                continue;
            }

            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            if ($method === 'POST' && !Csrf::check()) {
                // 403 (statt 419): nicht alle PHP-/Apache-Kombinationen
                // akzeptieren inoffizielle Statuscodes als http_response_code.
                self::fail(403, \pc_t('Sicherheitstoken ungültig oder abgelaufen. Bitte Seite neu laden.'));
                return;
            }

            if ($guard !== null && !Auth::guard($guard)) {
                return; // Auth::guard() hat bereits geantwortet (Redirect/403).
            }

            [$class, $fn] = $handler;
            (new $class())->$fn($params);
            return;
        }

        if ($allowed !== []) {
            self::fail(405, \pc_t('Methode nicht erlaubt.'), ['Allow' => implode(', ', array_unique($allowed))]);
            return;
        }

        self::fail(404, \pc_t('Diese Seite existiert nicht.'));
    }

    /** Ermittelt den pfadbezogenen Routenpfad unterhalb der Installations-URL. */
    public static function requestPath(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $path = rawurldecode($path);

        $base = pc_base_path();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, strlen('/index.php'));
        }

        $path = '/' . ltrim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    private static function compile(string $pattern): string
    {
        $regex = preg_replace('~\{slug\}~', '(?P<slug>[^/]+)', $pattern);
        $regex = preg_replace('~\{type\}~', '(?P<type>[a-z_]+)', (string) $regex);
        $regex = preg_replace('~\{id\}~', '(?P<id>\d+)', (string) $regex);
        return '~^' . $regex . '$~u';
    }

    /** Einheitliche Fehlerantwort (HTML oder JSON je nach Accept-Header). */
    public static function fail(int $status, string $message, array $headers = []): void
    {
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }
        http_response_code($status);

        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (str_contains($accept, 'application/json') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', '+json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => true, 'status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
            return;
        }

        pc_render('error', ['message' => $message, 'status' => $status], "Fehler $status");
    }
}
