<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Hooks;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

/**
 * Menu entry, visible to viewers (`global-read`). The link target is the SinglePageHook page,
 * see resources/views/menu.blade.php.
 */
final class MenuEntry implements MenuEntryHook
{
    public function authorize(Authenticatable $user): bool
    {
        return Gate::forUser($user)->allows('global-read');
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function handle(string $pluginName): array
    {
        return ["$pluginName::menu", []];
    }
}
