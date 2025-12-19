<?php

declare(strict_types=1);

namespace AgentPHP\Framework\Symfony;

use AgentPHP\Framework\Symfony\DependencyInjection\AgentExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Symfony bundle for AgentPHP.
 *
 * Integrates AgentPHP with Symfony's dependency injection container.
 *
 * @package AgentPHP\Framework\Symfony
 */
class AgentBundle extends Bundle
{
    /**
     * Gets the extension.
     *
     * @return ExtensionInterface|null
     */
    public function getContainerExtension(): ?ExtensionInterface
    {
        if ($this->extension === null) {
            $this->extension = new AgentExtension();
        }

        return $this->extension;
    }

    /**
     * Gets the bundle path.
     *
     * @return string
     */
    public function getPath(): string
    {
        return \dirname(__DIR__, 2) . '/Framework/Symfony';
    }
}
