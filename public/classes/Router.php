<?php
declare(strict_types=1);

/**
 * MARKAZ front controller router.
 * Public pages resolve to HTML; public API routes resolve only to forwarding
 * scripts under public/api. No arbitrary PHP file is executed by route guess.
 */
final class Router
{
    private string $root;

    public function __construct(string $documentRoot)
    {
        $real = realpath($documentRoot);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException('Invalid public document root.');
        }
        $this->root = rtrim($real, DIRECTORY_SEPARATOR);
    }

    public function handle(): void
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
            $this->notFound();
        }

        $decoded = rawurldecode($path);
        if (str_contains($decoded, "\0") || str_contains($decoded, '\\') ||
            preg_match('#(?:^|/)\\.{1,2}(?:/|$)#', $decoded)) {
            $this->forbidden();
        }

        $route = trim($decoded, '/');
        if ($route === '') {
            $route = 'index';
        } elseif ($route === 'home') {
            $this->redirect('/');
        }

        // Preserve compatibility with old API URLs and canonicalize them.
        if (preg_match('/^api\\/(.+?)\\.php$/i', $route, $legacyApi)) {
            $this->redirect('/api/' . $legacyApi[1]);
        }
        if (str_starts_with($route, 'api/')) {
            $this->dispatchApi(substr($route, 4));
            return;
        }

        // Old HTML URLs redirect to their clean canonical page URL.
        if (preg_match('/\\.html$/i', $route)) {
            $this->redirect('/' . substr($route, 0, -5));
        }
        if (preg_match('#\\.[a-z0-9]+(?:/|$)#i', $route)) {
            $this->forbidden();
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            http_response_code(405);
            exit;
        }

        $real = realpath($this->root . DIRECTORY_SEPARATOR . $route . '.html');
        if ($real === false || !is_file($real)) {
            $real = realpath($this->root . DIRECTORY_SEPARATOR . $route . DIRECTORY_SEPARATOR . 'index.html');
        }
        if ($real === false || !str_starts_with($real, $this->root . DIRECTORY_SEPARATOR) || !is_file($real)) {
            $this->notFound();
        }

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        if ($method === 'HEAD') exit;
        readfile($real);
        exit;
    }

    private function dispatchApi(string $relative): void
    {
        if ($relative === '' || preg_match('/\\.[a-z0-9]+$/i', $relative) ||
            str_contains($relative, '..') || str_contains($relative, '\\')) {
            $this->forbidden();
        }

        $apiRoot = realpath($this->root . DIRECTORY_SEPARATOR . 'api');
        $real = realpath($this->root . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . $relative . '.php');
        if ($real === false || $apiRoot === false ||
            !str_starts_with($real, $apiRoot . DIRECTORY_SEPARATOR) || !is_file($real)) {
            $this->notFound();
        }

        require $real;
        exit;
    }

    private function redirect(string $location): never
    {
        $query = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY);
        if (is_string($query) && $query !== '') $location .= '?' . $query;
        header('Location: ' . $location, true, 308);
        exit;
    }

    private function forbidden(): never
    {
        http_response_code(403);
        $page = $this->root . DIRECTORY_SEPARATOR . '403.shtml';
        if (is_file($page)) readfile($page); else echo '403 - Forbidden';
        exit;
    }

    private function notFound(): never
    {
        http_response_code(404);
        $page = $this->root . DIRECTORY_SEPARATOR . '404.shtml';
        if (is_file($page)) readfile($page); else echo '404 - Page Not Found';
        exit;
    }
}
