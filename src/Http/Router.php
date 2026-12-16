<?php

namespace RedeLivre\Http;

use RuntimeException;

final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:mixed}> */
    private array $routes = [];
    private mixed $notFoundHandler = null;

    public function get(string $pattern, mixed $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, mixed $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, mixed $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, mixed $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, mixed $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function options(string $pattern, mixed $handler): void
    {
        $this->add('OPTIONS', $pattern, $handler);
    }

    public function setNotFound(mixed $handler): void
    {
        $this->notFoundHandler = $handler;
    }

    public function add(string $method, string $pattern, mixed $handler): void
    {
        $regex = $this->compilePattern($pattern);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => $regex,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->path();
        $method = $request->method();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (!is_int($key)) {
                    $params[$key] = $value;
                }
            }

            return $this->invokeHandler($route['handler'], $request, $params);
        }

        if ($this->notFoundHandler !== null) {
            $result = $this->invokeHandler($this->notFoundHandler, $request, []);
            if ($result instanceof Response) {
                return $result;
            }
            if (is_string($result)) {
                return Response::make($result, 404);
            }
        }

        return Response::view('errors/404', ['requestedPath' => $path], 404);
    }

    private function compilePattern(string $pattern): string
    {
        $escaped = str_replace('/', '\/', $pattern);
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_-]*)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $escaped);
        return '/^' . $regex . '$/';
    }

    private function invokeHandler(mixed $handler, Request $request, array $params): Response
    {
        if (is_callable($handler)) {
            $result = call_user_func($handler, $request, $params);
        } elseif (is_string($handler) && str_contains($handler, '@')) {
            [$class, $method] = explode('@', $handler);
            if (!class_exists($class)) {
                throw new RuntimeException('Controller not found: ' . $class);
            }
            $instance = new $class(app());
            if (!method_exists($instance, $method)) {
                throw new RuntimeException('Controller method not found: ' . $method);
            }
            $result = $instance->$method($request, $params);
        } else {
            throw new RuntimeException('Invalid route handler.');
        }

        if ($result instanceof Response) {
            return $result;
        }

        if (is_string($result)) {
            return Response::make($result);
        }

        throw new RuntimeException('Route handler must return a Response or string.');
    }
}
