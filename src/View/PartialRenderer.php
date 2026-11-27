<?php

declare(strict_types=1);

/**
 * Fájl: src/View/PartialRenderer.php
 * Funkció: Moduláris sablon- és partial-renderelő motor (`templates/layout.php` + `templates/partials/*.php`).
 *          Biztonságos HTML-escape (`$e`), alkönyvtár-tudatos URL építő (`$url`), `filemtime` alapú
 *          cache-busting asset segédfüggvény (`$asset`), valamint automatikus, rekurzív ES Modul
 *          `<script type="importmap">` generátor az `assets/js/` mappa összes `.js` fájljához.
 */

namespace App\View;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final readonly class PartialRenderer
{
    private string $templatesDir;
    private string $normalizedBasePath;

    public function __construct(
        private string $projectRoot,
        string $basePath = '/',
    ) {
        $this->templatesDir = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'templates';
        $trimmed = trim(str_replace('\\', '/', $basePath), '/');
        $this->normalizedBasePath = $trimmed === '' ? '' : '/' . $trimmed;
    }

    public function getBasePath(): string
    {
        return $this->normalizedBasePath === '' ? '/' : $this->normalizedBasePath;
    }

    /**
     * Biztonságos HTML entitás-escape segédfüggvény.
     */
    public function escape(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Alkönyvtár-tudatos belső alkalmazás URL előállítása.
     */
    public function url(string $path = ''): string
    {
        $clean = ltrim($path, '/');
        if ($clean === '') {
            return $this->normalizedBasePath === '' ? '/' : $this->normalizedBasePath . '/';
        }
        if (str_starts_with($clean, '?')) {
            return ($this->normalizedBasePath === '' ? '/' : $this->normalizedBasePath . '/') . $clean;
        }
        return $this->normalizedBasePath . '/' . $clean;
    }

    /**
     * Statikus asset URL előállítása `?v=<filemtime>` cache-busting paraméterrel.
     */
    public function asset(string $relativePath): string
    {
        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        $diskPath = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $mtime = is_file($diskPath) ? (int) @filemtime($diskPath) : 1;

        return $this->url($clean) . '?v=' . $mtime;
    }

    /**
     * Automatikusan feltérképezi az `assets/js/` alatti összes `.js` fájlt, és előállítja
     * a `<script type="importmap">` JSON blokkot `?v=<filemtime>` verziózással, hogy a böngésző
     * sose használjon elavult almodulokat a gyorsítótárból.
     */
    public function buildImportMapTag(): string
    {
        $jsRoot = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js';
        $imports = [];

        if (is_dir($jsRoot)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($jsRoot, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            /** @var SplFileInfo $fileInfo */
            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'js') {
                    continue;
                }

                $fullPath = $fileInfo->getPathname();
                $relFromJs = ltrim(str_replace('\\', '/', substr($fullPath, strlen($jsRoot))), '/');
                $assetRelPath = 'assets/js/' . $relFromJs;

                $versionedUrl = $this->asset($assetRelPath);
                $unversionedUrl = $this->url($assetRelPath);
                $withoutExt = preg_replace('/\.js$/i', '', $relFromJs) ?? $relFromJs;

                // Támogatjuk a bare specifiereket ('modules/app-state.js', 'modules/app-state')
                // és a relatív feloldású teljes útvonalakat ('/base/assets/js/modules/app-state.js') is
                $imports[$relFromJs] = $versionedUrl;
                $imports[$withoutExt] = $versionedUrl;
                $imports[$unversionedUrl] = $versionedUrl;
            }
        }

        ksort($imports);
        $json = json_encode(['imports' => $imports], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return "<script type=\"importmap\">\n" . ($json ?: '{"imports":{}}') . "\n</script>";
    }

    /**
     * Részsablon (`templates/partials/{name}.php`) renderelése szövegként.
     *
     * @param array<string, mixed> $data
     */
    public function renderPartial(string $partialName, array $data = []): string
    {
        $cleanName = trim(str_replace(['..', '\\'], ['', '/'], $partialName), '/');
        if (!str_ends_with($cleanName, '.php')) {
            $cleanName .= '.php';
        }

        $filePath = $this->templatesDir . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanName);
        return $this->renderFile($filePath, $data);
    }

    /**
     * Teljes oldal renderelése a `templates/layout.php` keretsablonba ágyazva.
     *
     * @param array<string, mixed> $data
     */
    public function renderLayout(string $contentPartial, array $data = []): string
    {
        $bodyContent = $this->renderPartial($contentPartial, $data);
        $layoutPath = $this->templatesDir . DIRECTORY_SEPARATOR . 'layout.php';

        return $this->renderFile($layoutPath, array_merge($data, [
            'content' => $bodyContent,
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $templateFile, array $data): string
    {
        if (!is_file($templateFile) || !is_readable($templateFile)) {
            throw new RuntimeException('Sablonfájl nem található: ' . basename($templateFile));
        }

        $renderer = $this;
        $e = static fn(mixed $val): string => $renderer->escape($val);
        $url = static fn(string $path = ''): string => $renderer->url($path);
        $asset = static fn(string $relPath): string => $renderer->asset($relPath);
        $partial = static fn(string $name, array $extra = []): string => $renderer->renderPartial($name, array_merge($data, $extra));
        $importMap = $this->buildImportMapTag();
        $basePath = $this->getBasePath();

        ob_start();
        try {
            extract($data, EXTR_SKIP);
            require $templateFile;
            return (string) ob_get_clean();
        } catch (\Throwable $t) {
            ob_end_clean();
            throw $t;
        }
    }
}