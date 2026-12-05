<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\App;
use App\Core\ConfigException;
use App\Core\Logger;

/** Runs one API request: boot, load route files, dispatch, send. */
final class Kernel
{
    public static function handle(?string $routesDir = null, ?Request $request = null): void
    {
        ErrorHandler::register();
        header('X-Request-Id: ' . App::requestId());
        try {
            App::boot();
        } catch (ConfigException $e) {
            // Safe: the message names missing settings but never prints a value.
            Logger::error('Configuration problem: ' . $e->getMessage());
            (new Response(500, ['ok' => false, 'error' => [
                'code' => 'not_configured',
                'message' => 'The server is not set up correctly. The shop owner should check the private/.env file.',
                'request_id' => App::requestId(),
            ]]))->send();
            return;
        } catch (\Throwable $e) {
            // Anything else in boot is logged with its file and line, never shown to the visitor.
            Logger::error('Start-up failed: ' . $e::class . ': ' . $e->getMessage(), [
                'file' => basename($e->getFile()),
                'line' => $e->getLine(),
            ]);
            (new Response(500, ['ok' => false, 'error' => [
                'code' => 'server_error',
                'message' => 'The server could not start. The shop owner should check the error log.',
                'request_id' => App::requestId(),
            ]]))->send();
            return;
        }
        ErrorHandler::setDebug(!App::isProduction());

        $router = new Router();
        foreach (glob(($routesDir ?? APP_PATH . '/routes') . '/*.php') ?: [] as $file) {
            try {
                $register = require $file;   // each route file returns function (Router $router): void
                if (is_callable($register)) {
                    $register($router);
                }
            } catch (\Throwable $e) {
                // One damaged or out-of-date route file must not take the whole API down.
                // The log names the file and the line, so it can be uploaded again.
                Logger::error('Route file failed: ' . basename($file) . ' - ' . $e::class . ': ' . $e->getMessage(), [
                    'file' => basename($file),
                    'line' => $e->getLine(),
                ]);
            }
        }
        try {
            $request ??= Request::fromGlobals();
        } catch (\Throwable $e) {
            Logger::error('Could not read the request: ' . $e->getMessage());
            $request = new Request(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), '/');
        }
        try {
            $response = $router->dispatch($request);
        } catch (\Throwable $e) {
            $response = ErrorHandler::toResponse($e);
        }
        $response->headers['X-Request-Id'] = App::requestId();
        $response->send($request->method === 'HEAD');
    }
}
