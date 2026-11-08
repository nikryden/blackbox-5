<?php
declare(strict_types=1);

namespace BlackBox\Server;

/** Renders plain PHP templates. Templates must escape output with e(). */
final class View
{
    public function __construct(private readonly string $dir, private readonly string $basePath)
    {
    }

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = [], ?string $layout = null): string
    {
        $vars['base'] = $this->basePath;
        $content = $this->include($template, $vars);
        return $layout === null ? $content : $this->include($layout, $vars + ['content' => $content]);
    }

    /** @param array<string, mixed> $vars */
    private function include(string $template, array $vars): string
    {
        $file = $this->dir . '/' . $template . '.php';
        if (!preg_match('~^[a-z0-9/_-]+$~', $template) || !is_file($file)) {
            throw new \RuntimeException("Unknown template $template");
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
            return (string)ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
