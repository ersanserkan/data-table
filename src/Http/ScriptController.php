<?php

namespace ErsanSerkan\DataTable\Http;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScriptController
{
    /**
     * Serve the package's script. Its address carries a hash of the file, so it can be kept forever.
     */
    public function __invoke(): BinaryFileResponse
    {
        return response()->file(self::path(), [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Get the address of the script, which changes whenever the file does.
     */
    public static function url(): string
    {
        static $hash = null;

        $hash ??= substr((string) md5_file(self::path()), 0, 8);

        return route('data-table.script', ['id' => $hash]);
    }

    private static function path(): string
    {
        return __DIR__.'/../../resources/js/data-table.js';
    }
}
