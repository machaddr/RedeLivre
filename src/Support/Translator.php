<?php

namespace RedeLivre\Support;

use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator as SymfonyTranslator;

final class Translator
{
    private SymfonyTranslator $engine;
    /** @var array<string,string> */
    private array $supportedLocales;
    private string $fallbackLocale;
    private string $instanceLocale;
    private string $currentLocale;

    public function __construct(array $supportedLocales, string $instanceLocale, string $fallbackLocale, string $languagePath)
    {
        $this->supportedLocales = $this->normalizeLocales($supportedLocales);
        $this->fallbackLocale = $this->sanitizeLocale($fallbackLocale) ?: 'en';
        if (!isset($this->supportedLocales[$this->fallbackLocale])) {
            $this->supportedLocales[$this->fallbackLocale] = strtoupper($this->fallbackLocale);
        }

        $instance = $this->sanitizeLocale($instanceLocale);
        $this->instanceLocale = isset($this->supportedLocales[$instance]) ? $instance : $this->fallbackLocale;
        $this->currentLocale = $this->instanceLocale;

        $this->engine = new SymfonyTranslator($this->fallbackLocale);
        $this->engine->setFallbackLocales(array_values(array_unique([$this->fallbackLocale, 'en'])));
        $this->engine->addLoader('php', new PhpFileLoader());
        $this->loadResources($languagePath);
    }

    /**
     * @param array<string,string> $locales
     * @return array<string,string>
     */
    private function normalizeLocales(array $locales): array
    {
        $normalized = [];
        foreach ($locales as $code => $label) {
            $sanitized = $this->sanitizeLocale(is_string($code) ? $code : (string)$label);
            if ($sanitized === '') {
                continue;
            }
            $normalized[$sanitized] = is_string($label) && $label !== '' ? $label : strtoupper($sanitized);
        }
        if (empty($normalized)) {
            $normalized['en'] = 'English';
        }
        return $normalized;
    }

    private function sanitizeLocale(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $value) ? $value : '';
    }

    private function loadResources(string $languagePath): void
    {
        foreach (array_unique([...array_keys($this->supportedLocales), 'en']) as $locale) {
            $file = rtrim($languagePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $locale . '/messages.php';
            if (is_file($file)) {
                // Symfony loads the selected catalogue lazily, including any locale fallback.
                $this->engine->addResource('php', $file, $locale);
            }
        }
    }

    public function supportedLocales(): array
    {
        return $this->supportedLocales;
    }

    public function locale(): string
    {
        return $this->currentLocale;
    }

    public function fallbackLocale(): string
    {
        return $this->fallbackLocale;
    }

    public function instanceLocale(): string
    {
        return $this->instanceLocale;
    }

    public function hasLocale(?string $locale): bool
    {
        if ($locale === null) {
            return false;
        }
        $normalized = $this->sanitizeLocale($locale);
        return $normalized !== '' && isset($this->supportedLocales[$normalized]);
    }

    public function setLocale(string $locale): void
    {
        $normalized = $this->hasLocale($locale) ? $this->sanitizeLocale($locale) : $this->instanceLocale;
        $this->currentLocale = $normalized;
        $this->engine->setLocale($normalized);
    }

    public function setInstanceLocale(string $locale): void
    {
        $normalized = $this->hasLocale($locale) ? $this->sanitizeLocale($locale) : $this->instanceLocale;
        $this->instanceLocale = $normalized;
        if ($this->currentLocale === $this->instanceLocale || !$this->hasLocale($this->currentLocale)) {
            $this->setLocale($this->instanceLocale);
        }
    }

    public function translate(string $key, array $replace = [], ?string $locale = null, ?string $default = null): string
    {
        $resolvedLocale = $locale && $this->hasLocale($locale) ? $this->sanitizeLocale($locale) : $this->currentLocale;
        $line = $this->engine->trans($key, [], null, $resolvedLocale);
        if ($line === $key && $locale !== null && $locale !== $resolvedLocale && $this->hasLocale($locale)) {
            $line = $this->engine->trans($key, [], null, $locale);
        }
        if ($line === $key && $default !== null) {
            $line = $default;
        }
        foreach ($replace as $search => $value) {
            $line = str_replace(':' . $search, (string)$value, $line);
        }
        return $line;
    }

    public function resolvePreferredLocale(?string $preferred): string
    {
        if ($this->hasLocale($preferred)) {
            return $this->sanitizeLocale((string)$preferred);
        }
        return $this->instanceLocale;
    }

    public function resolveFromHeader(?string $header): ?string
    {
        if (!$header) {
            return null;
        }
        $best = null;
        $weight = 0.0;
        foreach (explode(',', strtolower($header)) as $candidate) {
            if (!preg_match('/^\s*([a-z]{2,3}(?:-[a-z0-9]{2,8}){0,3})(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/', $candidate, $match)) {
                continue;
            }
            $quality = (float)($match[2] ?? 1);
            if ($quality <= $weight) continue;
            $parts = explode('-', $match[1]);
            $language = $parts[0];
            $alias = match ($language) {
                'nb' => 'no',
                'ji' => 'yi',
                'zh' => array_intersect(['hant', 'tw', 'hk', 'mo'], $parts) ? 'zh-hant' : 'zh-hans',
                'sr' => in_array('latn', $parts, true) ? 'sr-latn' : 'sr',
                default => $language,
            };
            foreach ([$match[1], $alias, $language] as $choice) {
                if ($this->hasLocale($choice)) {
                    $weight = $quality;
                    $best = $choice;
                    break;
                }
            }
        }
        return $best;
    }
}
