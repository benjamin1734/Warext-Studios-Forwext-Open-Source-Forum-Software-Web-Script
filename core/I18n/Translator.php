<?php

declare(strict_types=1);

namespace Forwext\Core\I18n;

use InvalidArgumentException;

/**
 * Key-based localization translator with lazy file loading and parameter interpolation.
 */
final class Translator
{
    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    public function __construct(
        private readonly string $langRoot,
        private readonly string $defaultLocale = 'tr',
    ) {
        if ($langRoot === '') {
            throw new InvalidArgumentException('Language root directory may not be empty.');
        }
    }

    /**
     * @param array<string, scalar> $parameters
     */
    public function translate(string $domain, string $key, array $parameters = [], ?string $locale = null): string
    {
        $targetLocale = $this->normalizeLocale($locale ?? $this->defaultLocale);
        $catalog = $this->catalog($targetLocale, $domain);
        $template = $catalog[$key] ?? $this->catalog($this->defaultLocale, $domain)[$key] ?? $key;

        if ($parameters === []) {
            return $template;
        }

        $replacements = [];
        foreach ($parameters as $param => $value) {
            $replacements['{' . $param . '}'] = (string) $value;
        }

        return strtr($template, $replacements);
    }

    /**
     * Translate a count using the one/other forms used by the supported
     * Turkish and English catalogs. Other plural systems need their own rules.
     *
     * @param array<string, scalar> $parameters
     */
    public function plural(string $domain, string $key, int $count, array $parameters = [], ?string $locale = null): string
    {
        $form = $count === 1 ? 'one' : 'other';
        $parameters['count'] = $count;
        return $this->translate($domain, $key . '.' . $form, $parameters, $locale);
    }

    /** @return array<string, string> */
    public function catalog(string $locale, string $domain): array
    {
        $safeLocale = $this->normalizeLocale($locale);
        if (preg_match('/\A[a-z0-9_-]{1,64}\z/D', $domain) !== 1) {
            throw new InvalidArgumentException('Invalid translation domain.');
        }

        $cacheKey = $safeLocale . ':' . $domain;
        if (isset($this->loaded[$cacheKey])) {
            return $this->loaded[$cacheKey];
        }

        $path = rtrim($this->langRoot, '/\\') . DIRECTORY_SEPARATOR . $safeLocale . DIRECTORY_SEPARATOR . $domain . '.php';
        if (!is_file($path) || is_link($path)) {
            return $this->loaded[$cacheKey] = [];
        }

        $data = require $path;
        if (!is_array($data)) {
            return $this->loaded[$cacheKey] = [];
        }

        $filtered = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $filtered[$k] = $v;
            }
        }

        return $this->loaded[$cacheKey] = $filtered;
    }

    private function normalizeLocale(string $locale): string
    {
        $clean = strtolower(trim($locale));
        return preg_match('/\A[a-z]{2}(?:-[a-z0-9]{2,8})?\z/D', $clean) === 1
            ? $clean
            : $this->defaultLocale;
    }
}
