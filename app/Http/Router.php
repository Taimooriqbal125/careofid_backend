<?php

declare(strict_types=1);

namespace CareOfID\Http;

use Closure;

final class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];

    /** @var array<string, list<array{regex: string, parameters: list<string>, handler: callable}>> */
    private array $dynamicRoutes = [];

    public function get(string $path, callable $handler): void
    {
        $this->routes['GET'][$path] = $handler;
    }

    public function post(string $path, callable $handler): void
    {
        $this->routes['POST'][$path] = $handler;
    }

    public function put(string $path, callable $handler): void
    {
        $this->routes['PUT'][$path] = $handler;
    }

    public function patch(string $path, callable $handler): void
    {
        $this->routes['PATCH'][$path] = $handler;
    }

    public function delete(string $path, callable $handler): void
    {
        $this->routes['DELETE'][$path] = $handler;
    }

    public function getPattern(string $pattern, callable $handler): void
    {
        $this->pattern('GET', $pattern, $handler);
    }

    public function postPattern(string $pattern, callable $handler): void
    {
        $this->pattern('POST', $pattern, $handler);
    }

    public function putPattern(string $pattern, callable $handler): void
    {
        $this->pattern('PUT', $pattern, $handler);
    }

    public function patchPattern(string $pattern, callable $handler): void
    {
        $this->pattern('PATCH', $pattern, $handler);
    }

    public function deletePattern(string $pattern, callable $handler): void
    {
        $this->pattern('DELETE', $pattern, $handler);
    }

    private function pattern(string $method, string $pattern, callable $handler): void
    {
        $parameters = [];
        $parts = explode('/', trim($pattern, '/'));
        $regexParts = array_map(static function (string $part) use (&$parameters): string {
            if (preg_match('/^\{([a-z][a-z0-9_]*)\}$/', $part, $matches)) {
                $parameters[] = $matches[1];
                return '([^/]+)';
            }
            return preg_quote($part, '#');
        }, $parts);
        $this->dynamicRoutes[$method][] = [
            'regex' => '#^/' . implode('/', $regexParts) . '$#D',
            'parameters' => $parameters,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $handler = $this->routes[$request->method][$request->path] ?? null;

        if ($handler === null) {
            foreach ($this->dynamicRoutes[$request->method] ?? [] as $route) {
                if (!preg_match($route['regex'], $request->path, $matches)) {
                    continue;
                }
                array_shift($matches);
                $params = array_combine($route['parameters'], array_map('rawurldecode', $matches));
                $request = $request->withRouteParams(is_array($params) ? $params : []);
                $handler = $route['handler'];
                break;
            }
        }

        if ($handler === null) {
            if (str_starts_with($request->path, '/api/')) {
                return Response::apiError('not_found', 'API endpoint not found.', 404);
            }
            return NotFoundResponse::page();
        }

        $response = $handler($request);

        if (!$response instanceof Response) {
            throw new \LogicException('Route handlers must return a Response.');
        }

        return $response;
    }
}
