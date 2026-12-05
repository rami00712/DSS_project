<?php
namespace DSS;

/**
 * Minimal router — the only dependency-free routing we need.
 *
 * Routes are declared as [METHOD, PATH-REGEX, HANDLER]. The router extracts
 * named URL parameters (`:id`) and forwards them positionally to the handler.
 */
final class Router
{
    /** @var array<int, array{0:string, 1:string, 2:callable|array{0:class-string,1:string}}> */
    private array $routes = [];

    /** Accept closures and controller class/method pairs. */
    public function add(string $method, string $path, $handler): void
    {
        $controllerPair = is_array($handler)
            && count($handler) === 2
            && is_string($handler[0])
            && is_string($handler[1])
            && class_exists($handler[0])
            && method_exists($handler[0], $handler[1]);
        if (!$controllerPair && !is_callable($handler)) {
            throw new \InvalidArgumentException('Route handler must be callable or a controller class/method pair.');
        }
        $this->routes[] = [strtoupper($method), $this->compile($path), $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        foreach ($this->routes as [$routeMethod, $regex, $handler]) {
            if ($routeMethod !== $method) {
                continue;
            }
            if (preg_match($regex, $path, $matches)) {
                $args = [];
                foreach ($matches as $k => $v) {
                    if (!is_int($k)) {
                        $args[] = $v;
                    }
                }
                try {
                    if (is_array($handler) && is_string($handler[0])) {
                        $controllerClass = $handler[0];
                        $controllerMethod = $handler[1];
                        $handler = [new $controllerClass(), $controllerMethod];
                    }
                    $handler(...$args);
                } catch (ValidationException $e) {
                    Response::error($e->getMessage(), 422, $e->errors);
                } catch (NotFoundException $e) {
                    Response::error($e->getMessage(), 404);
                } catch (HttpException $e) {
                    Response::error($e->getMessage(), $e->statusCode);
                } catch (\Throwable $e) {
                    $debug = (getenv('APP_ENV') === 'development');
                    Response::error(
                        $debug ? ($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()) : 'Internal server error.',
                        500
                    );
                }
                return;
            }
        }
        Response::error('Route not found: ' . $method . ' ' . $path, 404);
    }

    private function compile(string $path): string
    {
        $regex = preg_replace_callback('#:([a-zA-Z_]+)#', function ($m) {
            return '(?P<' . $m[1] . '>[^/]+)';
        }, $path);
        return '#^' . $regex . '$#';
    }
}

class ValidationException extends \RuntimeException
{
    public array $errors = [];
    public function __construct(string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->errors = $errors;
    }
}

class NotFoundException extends \RuntimeException {}
class HttpException extends \RuntimeException
{
    public int $statusCode = 400;
    public function __construct(string $message, int $statusCode = 400)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
    }
}
