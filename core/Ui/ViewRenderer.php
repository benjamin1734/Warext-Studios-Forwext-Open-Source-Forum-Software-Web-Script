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
    public function __construct(private string $viewsRoot)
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

        $path = rtrim($this->viewsRoot, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $template) . '.php';
        if (!is_file($path) || is_link($path)) {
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
