<?php

declare(strict_types=1);

namespace Raintyyek\Ocr\Support;

/**
 * Resolves a configured service-account key path.
 *
 * Google's SDK resolves a *relative* keyfile path against the process' current
 * working directory — which for a web request is the server's document root
 * (`public/`), not the application root. A natural-looking
 * `GOOGLE_VISION_CREDENTIALS=google-cloud-dev.json` therefore fails with
 * "Could not find keyfile". Relative paths are resolved against the Laravel
 * application root here so that configuration behaves the way it reads.
 *
 * Absolute paths, UNC paths and stream wrappers (`gs://`, `phar://`, …) are
 * passed through untouched.
 */
final class CredentialPath
{
    /** Resolve a configured path, or null when nothing is configured. */
    public static function resolve(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        if (self::isAbsolute($path)) {
            return $path;
        }

        // Outside Laravel (e.g. unit tests) leave the value as given.
        return function_exists('base_path') ? base_path($path) : $path;
    }

    /** Whether a path already points somewhere absolute and needs no rebasing. */
    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')                          // UNC share
            || (bool) preg_match('#^[A-Za-z]:[\\\\/]#', $path)        // C:\ or C:/
            || (bool) preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $path); // stream wrapper
    }
}
