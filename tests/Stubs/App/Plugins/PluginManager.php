<?php

declare(strict_types=1);

namespace App\Plugins;

use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Test stub of the LibreNMS plugin manager (implements the real interface from librenms/plugin-interfaces).
 * Enabled plugin names are held in $enabled; published hooks are recorded in $hooks.
 */
class PluginManager implements PluginManagerInterface
{
    /** @var array<string, bool> */
    public array $enabled = [];

    /** @var array<string, array<string, string>> plugin => hookType => implementation */
    public array $hooks = [];

    /** @var array<string, array> */
    public array $settings = [];

    public function publishHook(string $pluginName, string $hookType, string $implementationClass): bool
    {
        $this->hooks[$pluginName][$hookType] = $implementationClass;

        return true;
    }

    public function hasHooks(string $hookType, array $args = [], ?string $plugin = null): bool
    {
        foreach ($this->hooks as $name => $types) {
            if (($plugin === null || $plugin === $name) && isset($types[$hookType])) {
                return true;
            }
        }

        return false;
    }

    public function call(string $hookType, array $args = [], ?string $plugin = null): array
    {
        return [];
    }

    public function getSettings(string $pluginName): array
    {
        return $this->settings[$pluginName] ?? [];
    }

    public function setSettings(string $pluginName, array $settings): bool
    {
        $this->settings[$pluginName] = $settings;

        return true;
    }

    public function pluginExists(string $pluginName): bool
    {
        return array_key_exists($pluginName, $this->enabled);
    }

    public function pluginEnabled(string $pluginName): bool
    {
        return $this->enabled[$pluginName] ?? false;
    }

    public function cleanupPlugins(): void
    {
    }
}
