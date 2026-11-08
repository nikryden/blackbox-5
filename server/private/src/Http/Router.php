<?php
declare(strict_types=1);

namespace BlackBox\Server\Http;

/** Minimal router: "/games/{code}" patterns, 404 and 405 handling. */
final class Router
{
    /** @var list<array{string, string, callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '~^' . preg_replace('~\{(\w+)\}~', '(?P<$1>[^/]+)', $pattern) . '$~';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (!preg_match($regex, $request->path, $matches)) {
                continue;
            }
            $method = $method === 'GET' && $request->method === 'HEAD' ? 'HEAD' : $method;
            if ($method !== $request->method) {
                $allowed[] = $method;
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return $handler($request, $params);
        }
        if ($allowed !== []) {
            throw new HttpError(405, 'Method not allowed', '', [], ['Allow' => implode(', ', array_unique($allowed))]);
        }
        throw HttpError::notFound();
    }
}
