<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
foreach (glob(__DIR__ . '/../app/controllers/*.php') ?: [] as $controller) {
    require $controller;
}

$route = current_route();
$routes = [
    'login' => [AuthController::class, 'login'],
    'logout' => [AuthController::class, 'logout'],
    'dashboard' => [DashboardController::class, 'index'],
    'devices' => [DeviceController::class, 'index'],
    'device_new' => [DeviceController::class, 'create'],
    'device_edit' => [DeviceController::class, 'edit'],
    'devices_export' => [DeviceController::class, 'export'],
    'devices_import' => [DeviceController::class, 'import'],
    'groups' => [GroupController::class, 'index'],
    'group_new' => [GroupController::class, 'create'],
    'group_edit' => [GroupController::class, 'edit'],
    'nas' => [NasController::class, 'index'],
    'nas_new' => [NasController::class, 'create'],
    'nas_edit' => [NasController::class, 'edit'],
    'nas_config' => [NasController::class, 'config'],
    'nas_bundle' => [NasController::class, 'bundle'],
    'nas_import' => [NasController::class, 'import'],
    'auth_logs' => [LogController::class, 'auth'],
    'audit_logs' => [LogController::class, 'audit'],
    'test_auth' => [TestController::class, 'index'],
    'settings' => [SettingsController::class, 'index'],
];

$fatal = static function (int $code, string $title, string $message, string $backRoute = 'dashboard'): never {
    http_response_code($code);
    $safeBack = url($backRoute);
    $appName = (string) config('app.name', 'MAB 准入管理');
    require __DIR__ . '/../app/views/fatal.php';
    exit;
};

if (!isset($routes[$route])) {
    $fatal(404, '页面不存在', '你访问的页面不存在，或已经被移动。');
}

// CSRF protection applies to every state-changing request.
if (is_post() && !csrf_valid()) {
    $fatal(400, '页面已过期', '安全令牌无效或会话已过期，请返回后刷新页面再试。', $route === 'login' ? 'login' : 'dashboard');
}

if ($route === 'login') {
    if (Auth::user()) {
        redirect_to('dashboard');
    }
} else {
    Auth::requireLogin();
}

if ($route === 'logout' && !is_post()) {
    redirect_to('dashboard');
}

try {
    [$class, $method] = $routes[$route];
    $class::$method();
} catch (Throwable $e) {
    error_log(sprintf(
        'MAB unhandled %s at %s:%d route=%s: %s',
        $e::class,
        $e->getFile(),
        $e->getLine(),
        $route,
        $e->getMessage()
    ));
    $fatal(500, '系统错误', '处理请求时发生错误，请稍后重试或查看服务器日志。', 'dashboard');
}
