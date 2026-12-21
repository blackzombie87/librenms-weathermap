<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Editor;

/**
 * Captured outcome of one engine action (ED5).
 */
final class EditorResult
{
    /**
     * @param  array<string, mixed>|null  $pageData  set for the editor page actions only
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $contentType,
        public readonly string $body,
        public readonly ?array $pageData = null,
    ) {}
}
