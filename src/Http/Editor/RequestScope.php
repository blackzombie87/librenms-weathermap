<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Editor;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Makes the Laravel request visible to the vendored editor code for the duration of a callback: the shim's
 * request helpers read `$_REQUEST`, history/assets read `$_SERVER['REQUEST_METHOD']`, and ED6 needs a native
 * session id (derived from the Laravel session, no native session cookie). Everything is restored afterwards.
 */
final class RequestScope
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(Request $request, callable $callback): mixed
    {
        $saved = [
            'REQUEST' => $_REQUEST, 'GET' => $_GET, 'POST' => $_POST, 'FILES' => $_FILES,
            'METHOD' => $_SERVER['REQUEST_METHOD'] ?? null,
        ];
        $sessionId = session_id();
        $sessionStatus = session_status();

        $query = $request->query->all();
        $post = $request->isJson() ? $request->json()->all() : $request->request->all();
        $_GET = $query;
        $_POST = $post;
        $_REQUEST = array_merge($query, $post);
        $_FILES = self::files($request);
        $_SERVER['REQUEST_METHOD'] = $request->getMethod();

        // ED6: deterministic native session id, only for the engine call. Setting it before any session_start()
        // does not send a cookie. If a native session is already active its id stays.
        if ($sessionStatus === PHP_SESSION_NONE && $request->hasSession()) {
            session_id(hash('sha256', $request->session()->getId()));
        }

        try {
            return $callback();
        } finally {
            if ($sessionStatus === PHP_SESSION_NONE && session_status() === PHP_SESSION_NONE) {
                session_id($sessionId);
            }
            $_REQUEST = $saved['REQUEST'];
            $_GET = $saved['GET'];
            $_POST = $saved['POST'];
            $_FILES = $saved['FILES'];
            if ($saved['METHOD'] === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $saved['METHOD'];
            }
        }
    }

    /**
     * @return array<string, array{name: string, type: string, tmp_name: string, error: int, size: int}>
     */
    private static function files(Request $request): array
    {
        $files = [];
        foreach ($request->files->all() as $key => $file) {
            if ($file instanceof UploadedFile) {
                $files[(string) $key] = [
                    'name' => $file->getClientOriginalName(),
                    'type' => (string) $file->getClientMimeType(),
                    'tmp_name' => $file->getPathname(),
                    // Symfony isValid() applies is_uploaded_file() (not in test mode): refuse anything else
                    'error' => $file->isValid() ? UPLOAD_ERR_OK : ($file->getError() ?: UPLOAD_ERR_NO_FILE),
                    'size' => (int) $file->getSize(),
                ];
            }
        }

        return $files;
    }
}
