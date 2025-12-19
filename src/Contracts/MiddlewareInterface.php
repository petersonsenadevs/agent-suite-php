<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

/**
 * Interface for middleware implementations.
 *
 * Middleware can intercept and modify requests/responses in the processing pipeline.
 * Common use cases include logging, caching, rate limiting, and retry logic.
 *
 * @package AgentPHP\Contracts
 */
interface MiddlewareInterface
{
    /**
     * Processes a request through the middleware.
     *
     * The middleware can:
     * - Modify the request before passing it to the next handler
     * - Modify the response after receiving it from the next handler
     * - Short-circuit the pipeline by returning a response directly
     * - Perform side effects like logging or metrics collection
     *
     * Example implementation:
     * ```php
     * public function process($request, callable $next)
     * {
     *     // Pre-processing
     *     $this->logger->info('Request started', ['request' => $request]);
     *
     *     // Call next middleware/handler
     *     $response = $next($request);
     *
     *     // Post-processing
     *     $this->logger->info('Request completed', ['response' => $response]);
     *
     *     return $response;
     * }
     * ```
     *
     * @param mixed    $request The incoming request object (AgentPHP\Core\Request)
     * @param callable $next    The next handler in the pipeline
     *
     * @return mixed The response object (AgentPHP\Core\Response)
     *
     * @throws \AgentPHP\Exceptions\AgentException If processing fails
     */
    public function process($request, callable $next);
}
