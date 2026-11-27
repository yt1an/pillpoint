<?php
declare(strict_types=1);

require_once CORE_PATH . '/Auth.php';

abstract class Controller
{
    /**
     * Render a module view, optionally wrapped in the master layout
     */
    protected function view(string $module, string $view, array $data = [], bool $layout = true): void
    {
        // Extract data for the view
        extract($data);
        $currentUser = Auth::user();

        $viewPath = MODULES_PATH . "/{$module}/views/{$view}.php";
        if (!file_exists($viewPath)) {
            http_response_code(500);
            echo "<h1>Error</h1><p>View file not found: <code>{$viewPath}</code></p>";
            return;
        }

        if ($layout) {
            // Buffer view output
            ob_start();
            include $viewPath;
            $content = ob_get_clean();

            // Include master layout template
            $layoutPath = PUBLIC_PATH . '/layout.php';
            if (file_exists($layoutPath)) {
                include $layoutPath;
            } else {
                echo $content;
            }
        } else {
            include $viewPath;
        }
    }

    /**
     * Send JSON response
     */
    protected function json(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Redirect to another URL or route
     */
    protected function redirect(string $url): void
    {
        header("Location: {$url}");
        exit;
    }

    /**
     * Parse incoming JSON request body
     */
    protected function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if (empty($raw)) {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Check if request is AJAX
     */
    protected function isAjax(): bool
    {
        return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
    }
}
