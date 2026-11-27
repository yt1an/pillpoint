<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';

class Router
{
    public static function dispatch(): void
    {
        $module = 'dashboard';
        $controllerName = 'DashboardController';
        $action = 'index';

        // 1. Check query parameter route `?r=module/action` or `?r=module/controller/action`
        if (isset($_GET['r']) && !empty(trim($_GET['r']))) {
            $route = trim($_GET['r'], '/');
            $parts = explode('/', $route);
        } else {
            // 2. Parse from REQUEST_URI
            $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            
            // Remove script directory / base path
            $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
            $scriptDir = str_replace('\\', '/', $scriptDir);
            
            if ($scriptDir !== '/' && str_starts_with($uri, $scriptDir)) {
                $uri = substr($uri, strlen($scriptDir));
            }
            
            $route = trim($uri, '/');
            // Remove index.php if present
            if (str_starts_with($route, 'index.php')) {
                $route = trim(substr($route, 9), '/');
            }

            $parts = !empty($route) ? explode('/', $route) : [];
        }

        if (!empty($parts[0])) {
            $module = strtolower($parts[0]);
        }

        // Protect all non-auth routes
        if ($module !== 'auth' && !Auth::check()) {
            $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Please sign in to continue.']);
                exit;
            }

            header('Location: ' . BASE_URL . '/index.php?r=auth/login');
            exit;
        }

        // Determine controller and action
        $controllerClass = ucfirst($module) . 'Controller';
        if (isset($parts[1]) && !empty($parts[1])) {
            // Check if parts[1] is an action
            $rawAction = str_replace('-', '_', $parts[1]);
            // Convert snake_case to camelCase (e.g. add_batch -> addBatch)
            $action = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $rawAction))));
        }

        // Path to controller file
        $controllerFile = MODULES_PATH . "/{$module}/controllers/{$controllerClass}.php";

        if (!file_exists($controllerFile)) {
            http_response_code(404);
            $msg = "Module or Controller not found: <code>{$module}/{$controllerClass}</code>";
            include PUBLIC_PATH . '/404.php';
            return;
        }

        require_once $controllerFile;

        if (!class_exists($controllerClass)) {
            http_response_code(500);
            echo "<h1>500 Internal Server Error</h1><p>Class {$controllerClass} does not exist in file.</p>";
            return;
        }

        $controller = new $controllerClass();

        // Check action method
        if (!method_exists($controller, $action)) {
            // Check direct rawAction if different
            if (isset($rawAction) && method_exists($controller, $rawAction)) {
                $action = $rawAction;
            } else {
                http_response_code(404);
                $msg = "Action <code>{$action}</code> not found in <code>{$controllerClass}</code>";
                include PUBLIC_PATH . '/404.php';
                return;
            }
        }

        // Call the action
        $controller->$action();
    }
}
