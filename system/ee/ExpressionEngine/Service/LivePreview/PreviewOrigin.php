<?php

namespace ExpressionEngine\Service\LivePreview;

class PreviewOrigin
{
    /**
     * Format an HTTP origin as browsers send it, including only nondefault ports.
     *
     * @param string|null $value An origin, site URL, or configured domain.
     * @param string|null $scheme Alternate HTTP scheme for a configured domain.
     * @return string|null The normalized origin, or null if the host is missing.
     */
    public static function normalize($value, $scheme = null)
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (strpos($value, '//') === 0) {
            $value = (ee('Request')->isEncrypted() ? 'https:' : 'http:') . $value;
        } elseif (! preg_match('#^https?://#i', $value)) {
            $value = (ee('Request')->isEncrypted() ? 'https://' : 'http://') . $value;
        }

        $parts = parse_url($value);
        if (! $parts || empty($parts['host'])) {
            return null;
        }

        $scheme = $scheme ?: strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if (strpos($host, ':') !== false && $host[0] !== '[') {
            $host = '[' . $host . ']';
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;
        if (isset($parts['port']) && $parts['port'] !== $defaultPort) {
            $host .= ':' . $parts['port'];
        }

        return $scheme . '://' . $host;
    }

    /**
     * Check the normalized preview origin against configured site and preview domains.
     *
     * @param string|null $origin A normalized HTTP origin.
     * @return bool Whether this origin is configured for Live Preview.
     */
    public static function isAllowed($origin)
    {
        $parts = $origin === null ? null : parse_url($origin);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $urls = ee('Model')->get('Config')
            ->filter('key', 'IN', ['base_url', 'site_url', 'cp_url'])
            ->all()
            ->pluck('parsed_value');
        $extraDomains = ee('Config')->getFile()->get('allowed_preview_domains');
        if (! empty($extraDomains)) {
            $urls = array_merge($urls, is_array($extraDomains) ? $extraDomains : explode(',', $extraDomains));
        }

        $origins = [$origin];
        if ($parts['host'] === 'localhost' || $parts['host'] === '127.0.0.1') {
            $alias = $parts['host'] === 'localhost' ? '127.0.0.1' : 'localhost';
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            $origins[] = $parts['scheme'] . '://' . $alias . $port;
        }

        foreach ($urls as $url) {
            // Configured domains allow HTTP and HTTPS using the configured port, if supplied.
            if (in_array(self::normalize($url, $parts['scheme']), $origins, true)) {
                return true;
            }
        }

        return false;
    }
}
