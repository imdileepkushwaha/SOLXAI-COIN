<?php
/**
 * Removes the .php extension from page links when the web server supports clean URLs (.htaccess).
 */

function clean_urls_enabled(): bool
{
    return PHP_SAPI !== 'cli' && (!empty($_SERVER['CLEAN_URLS']) || !empty($_SERVER['REDIRECT_CLEAN_URLS']));
}

/** Turn a local page URL such as "login.php?x=1" into "login?x=1". */
function clean_url(string $url): string
{
    if (!clean_urls_enabled() || stripos($url, '.php') === false) {
        return $url;
    }
    if (!preg_match('~^([^?#]*?)\.php([?#].*)?$~s', $url, $m)) {
        return $url;
    }
    $path = $m[1];
    $tail = $m[2] ?? '';

    $origin = '';
    $appPath = rtrim((string) parse_url(APP_URL, PHP_URL_PATH), '/');
    $scriptDir = trim(str_replace('\\', '/', dirname(substr((string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), strlen((string) realpath(BASE_PATH))))), '/');
    if ($scriptDir === '.') {
        $scriptDir = '';
    }

    if (preg_match('~^(https?://[^/]+)(/.*)?$~i', $path, $abs)) {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $linkHost = strtolower(substr($abs[1], strpos($abs[1], '//') + 2));
        if ($linkHost !== $host) {
            return $url;
        }
        $origin = $abs[1];
        $path = $abs[2] ?? '';
    } elseif (preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $path)) {
        return $url;
    }

    if ($path !== '' && $path[0] === '/') {
        if ($appPath !== '' && strncasecmp($path, $appPath . '/', strlen($appPath) + 1) !== 0) {
            return $url;
        }
        $relative = ltrim(substr($path, strlen($appPath)), '/');
    } else {
        $parts = $scriptDir === '' ? [] : explode('/', $scriptDir);
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (!$parts) {
                    return $url;
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        $relative = implode('/', $parts);
    }

    if (!preg_match('~^(?:(?:admin|user|superadmin|member)/)?(?!ajax-)[A-Za-z0-9_-]+$~', $relative)
        || !is_file(BASE_PATH . '/' . $relative . '.php')) {
        return $url;
    }

    if (basename($relative) === 'index') {
        $path = substr($path, 0, -strlen('index'));
        if ($path === '') {
            $path = './';
        }
    }
    return $origin . $path . $tail;
}

/** Clean an app-root path such as "/user/login.php". */
function clean_app_path(string $path): string
{
    return clean_urls_enabled() ? (string) preg_replace('~\.php(?=$|[?#])~', '', $path) : $path;
}

function clean_urls_html(string $html): string
{
    if (stripos($html, '.php') === false) {
        return $html;
    }
    $isHtml = false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0) {
            $isHtml = stripos($header, 'text/html') !== false;
        } elseif (stripos($header, 'Content-Disposition:') === 0) {
            return $html;
        }
    }
    if (!$isHtml) {
        return $html;
    }

    $out = preg_replace_callback(
        '~(\s(?:href|action|formaction)\s*=\s*)(["\'])([^"\']*?\.php(?:[?#][^"\']*)?)\2~i',
        static fn (array $m): string => $m[1] . $m[2] . clean_url($m[3]) . $m[2],
        $html
    );
    $html = $out ?? $html;

    $out = preg_replace_callback(
        '~((?:location(?:\.href)?\s*=\s*|location\.(?:assign|replace)\(\s*|history\.(?:replace|push)State\([^,]*,[^,]*,\s*))(["\'])([^"\'\s]*?\.php)(?=[?#"\'])~',
        static fn (array $m): string => $m[1] . $m[2] . clean_url($m[3]),
        $html
    );
    return $out ?? $html;
}

function clean_urls_boot(): void
{
    if (!clean_urls_enabled()) {
        return;
    }
    header_register_callback(static function (): void {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                $target = trim(substr($header, 9));
                $clean = clean_url($target);
                if ($clean !== $target) {
                    header('Location: ' . $clean, true, http_response_code() ?: 302);
                }
            }
        }
    });
    ob_start(static fn (string $buffer): string => clean_urls_html($buffer));
}
