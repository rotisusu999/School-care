<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - fitur umum HELPERS
|--------------------------------------------------------------------------
*/


if (!function_exists('sc_text_length')) {
    /** Count UTF-8 characters, with a safe fallback when mbstring is unavailable. */
    function sc_text_length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }

        $matched = preg_match_all('/./us', $value, $characters);
        return $matched === false ? strlen($value) : $matched;
    }
}

if (!function_exists('sc_text_substr')) {
    /** Extract UTF-8 characters, with a safe fallback when mbstring is unavailable. */
    function sc_text_substr(string $value, int $start, ?int $length = null): string
    {
        if (function_exists('mb_substr')) {
            return $length === null
                ? mb_substr($value, $start, null, 'UTF-8')
                : mb_substr($value, $start, $length, 'UTF-8');
        }

        if (preg_match_all('/./us', $value, $characters) === false) {
            return $length === null
                ? substr($value, $start)
                : substr($value, $start, $length);
        }

        return implode('', array_slice($characters[0], $start, $length));
    }
}

if (!function_exists('e')) {

    /**
     * Escape a value before writing it into HTML.
     */
    function e($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

if (!function_exists('redirect')) {

    /**
     * Redirect to a local, same-origin URL only.
     */
    function redirect(string $url): void
    {
        if (
            $url === '' ||
            str_contains($url, '\\') ||
            preg_match('/[\x00-\x1F\x7F]/', $url) ||
            preg_match('#\A/{2,}#', $url)
        ) {
            throw new InvalidArgumentException(
                'URL redirect tidak valid.'
            );
        }

        $parts = parse_url($url);

        if (
            $parts === false ||
            isset($parts['scheme']) ||
            isset($parts['host']) ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port'])
        ) {
            throw new InvalidArgumentException(
                'Redirect eksternal tidak diizinkan.'
            );
        }

        header('Location: ' . $url, true, 302);
        exit;
    }
}

if (!function_exists('abort_request')) {

    /**
     * Stop the current request with an HTTP status.
     */
    function abort_request(
        int $statusCode,
        string $message
    ): void {
        http_response_code($statusCode);

        header('Content-Type: text/plain; charset=UTF-8');

        exit($message);
    }
}
