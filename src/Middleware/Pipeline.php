<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;

/**
 * Middleware pipeline for processing requests.
 *
 * The pipeline executes middlewares in order, allowing each to
 * modify the request/response or short-circuit the chain.
 *
 * @package AgentPHP\Middleware
 */
class Pipeline
{
    /**
     * @var MiddlewareInterface[] The middleware stack
     */
    private array $middlewares = [];

    /**
     * @var callable|null The core handler
     */
    private $core = null;

    /**
     * Creates a new Pipeline instance.
     *
     * @param MiddlewareInterface[] $middlewares Initial middlewares
     */
    public function __construct(array $middlewares = [])
    {
        foreach ($middlewares as $middleware) {
            $this->pipe($middleware);
        }
    }

    /**
     * Creates a new pipeline.
     *
     * @return self
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * Adds a middleware to the pipeline.
     *
     * @param MiddlewareInterface $middleware The middleware to add
     *
     * @return self
     */
    public function pipe(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;

        return $this;
    }

    /**
     * Adds multiple middlewares to the pipeline.
     *
     * @param MiddlewareInterface[] $middlewares The middlewares to add
     *
     * @return self
     */
    public function through(array $middlewares): self
    {
        foreach ($middlewares as $middleware) {
            $this->pipe($middleware);
        }

        return $this;
    }

    /**
     * Prepends a middleware to the beginning of the pipeline.
     *
     * @param MiddlewareInterface $middleware The middleware to prepend
     *
     * @return self
     */
    public function prepend(MiddlewareInterface $middleware): self
    {
        array_unshift($this->middlewares, $middleware);

        return $this;
    }

    /**
     * Sets the core handler that processes the final request.
     *
     * @param callable $core The core handler
     *
     * @return self
     */
    public function then(callable $core): self
    {
        $this->core = $core;

        return $this;
    }

    /**
     * Processes a request through the pipeline.
     *
     * @param Request $request The request to process
     *
     * @return Response The response
     *
     * @throws \RuntimeException If no core handler is set
     */
    public function process(Request $request): Response
    {
        if ($this->core === null) {
            throw new \RuntimeException('No core handler set. Use then() to set the handler.');
        }

        $pipeline = $this->buildPipeline();

        return $pipeline($request);
    }

    /**
     * Processes a request with a custom handler.
     *
     * @param Request  $request The request to process
     * @param callable $handler The core handler
     *
     * @return Response The response
     */
    public function handle(Request $request, callable $handler): Response
    {
        $this->core = $handler;

        return $this->process($request);
    }

    /**
     * Builds the middleware pipeline.
     *
     * @return callable The complete pipeline
     */
    private function buildPipeline(): callable
    {
        return array_reduce(
            array_reverse($this->middlewares),
            function (callable $next, MiddlewareInterface $middleware): callable {
                return function (Request $request) use ($middleware, $next) {
                    return $middleware->process($request, $next);
                };
            },
            $this->core
        );
    }

    /**
     * Gets all middlewares in the pipeline.
     *
     * @return MiddlewareInterface[]
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * Gets the number of middlewares in the pipeline.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->middlewares);
    }

    /**
     * Checks if the pipeline is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->middlewares);
    }

    /**
     * Clears all middlewares from the pipeline.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->middlewares = [];
        $this->core = null;

        return $this;
    }

    /**
     * Creates a copy of this pipeline.
     *
     * @return self
     */
    public function copy(): self
    {
        $copy = new self();
        $copy->middlewares = $this->middlewares;
        $copy->core = $this->core;

        return $copy;
    }
}
