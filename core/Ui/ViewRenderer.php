<?php

declare(strict_types=1);

namespace Forwext\Core\Ui;

use InvalidArgumentException;
use RuntimeException;

/**
 * Lightweight, auto-escaping PHP template renderer for views under resources/views.
 */
final readonly class ViewRenderer
{
    public function __construct(private string $viewsRoot, private ?string $themeViewsRoot = null)
    {
        if ($viewsRoot === '') {
            throw new InvalidArgumentException('Views root directory may not be empty.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        if (preg_match('/\A[a-z0-9_\/-]{1,128}\z/iD', $template) !== 1 || str_contains($template, '..')) {
            throw new InvalidArgumentException('Template path is invalid.');
        }

        $relative = str_replace('/', DIRECTORY_SEPARATOR, $template) . '.php';
        $path = null;
        foreach ([$this->themeViewsRoot, $this->viewsRoot] as $root) {
            if ($root === null || $root === '') {
                continue;
            }
            $base = realpath($root);
            $candidate = $base === false ? false : realpath($base . DIRECTORY_SEPARATOR . $relative);
            if ($candidate === false || !is_file($candidate)) {
                continue;
            }
            $prefix = rtrim($base, '/\\') . DIRECTORY_SEPARATOR;
            $inside = DIRECTORY_SEPARATOR === '\\'
                ? str_starts_with(strtolower($candidate), strtolower($prefix))
                : str_starts_with($candidate, $prefix);
            if (!$inside) {
                throw new RuntimeException('View template is outside its root.');
            }
            $path = $candidate;
            break;
        }
        if ($path === null) {
            throw new RuntimeException('View template could not be found.');
        }

        $e = static fn (mixed $value): string => self::escape($value);

        ob_start();
        try {
            (static function (string $__viewPath, array $__viewData, callable $e): void {
                extract($__viewData, EXTR_SKIP);
                require $__viewPath;
            })($path, $data, $e);

            return (string) ob_get_clean();
        } catch (\Throwable $failure) {
            ob_end_clean();
            throw $failure;
        }
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
