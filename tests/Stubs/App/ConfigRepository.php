<?php

declare(strict_types=1);

namespace App;

/**
 * Test stub of the LibreNMS config repository behind the LibrenmsConfig facade.
 * Real signatures: get(string $key, mixed $default = null), set(), has(), getOsSetting().
 */
class ConfigRepository
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(array $values = [])
    {
        $this->values = $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value, bool $persist = false): bool
    {
        $this->values[$key] = $value;

        return true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function getOsSetting(?string $os, string $key, mixed $default = null): mixed
    {
        return $this->values['os'][$os][$key] ?? $default;
    }
}
