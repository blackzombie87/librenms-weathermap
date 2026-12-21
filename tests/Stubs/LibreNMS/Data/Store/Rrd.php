<?php

declare(strict_types=1);

namespace LibreNMS\Data\Store;

use LibreNMS\RRD\RrdPath;

/**
 * Test stub. Only name(), portName() and safeName() are real; filenameString/safeName mimic LibreNMS.
 */
class Rrd
{
    public static function safeName(string $name): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9,._\-]/', '_', $name);
    }

    public static function safeDescr(string $descr): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9,._\-:\/ ]/', ' ', $descr);
    }

    /**
     * @param  string|string[]  $filename
     */
    private static function filenameString(array|string $filename): string
    {
        if (is_array($filename)) {
            $filename = implode('-', array_filter($filename, fn ($p) => $p !== '' && $p !== null));
        }

        return $filename;
    }

    /**
     * Get the name of the port rrd file.  For alternate rrd, specify the suffix.
     */
    public function portName(int $port_id, ?string $suffix = null): string
    {
        return "port-id$port_id" . (empty($suffix) ? '' : '-' . $suffix);
    }

    /**
     * Public function to return the RRD filename for a given host and file
     */
    public function name(string $hostname, array|string $filename): RrdPath
    {
        return RrdPath::make($hostname, self::filenameString($filename) . '.rrd');
    }
}
