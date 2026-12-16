<?php

namespace RedeLivre\Support;

use RuntimeException;

final class View
{
    private string $basePath;

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/');
    }

    public function render(string $template, array $data = []): string
    {
        $layout = $data['_layout'] ?? 'layouts/main';
        unset($data['_layout']);

        $pagePath = $this->resolvePath('pages/' . $template . '.php');
        $layoutPath = $this->resolvePath($layout . '.php');

        $content = $this->capture($pagePath, $data);
        $layoutData = array_merge($data, [
            'content' => $content,
            'page' => $template,
            'pageTitle' => PageTitle::forPage($template, $data, (string)config('app.name', 'Rede Livre')),
        ]);

        return $this->capture($layoutPath, $layoutData);
    }

    public function component(string $component, array $data): string
    {
        return $this->capture($this->resolvePath('components/' . $component . '.php'), $data);
    }

    private function resolvePath(string $relative): string
    {
        $full = $this->basePath . '/' . ltrim($relative, '/');
        if (!is_file($full)) {
            throw new RuntimeException('View file not found: ' . $relative);
        }
        return $full;
    }

    private function capture(string $file, array $data = []): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return ob_get_clean();
    }
}
