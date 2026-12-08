<?php

namespace App\Support;

class PageRegistry
{
    /**
     * @return array<string, array{label: string, pages: array<string, string>}>
     */
    public static function sections(): array
    {
        return config('pages.sections', []);
    }

    /**
     * Daftar semua halaman: key (route prefix) => label.
     *
     * @return array<string, string>
     */
    public static function pages(): array
    {
        $pages = [];

        foreach (static::sections() as $section) {
            foreach (($section['pages'] ?? []) as $key => $label) {
                $pages[$key] = $label;
            }
        }

        return $pages;
    }

    /**
     * Daftar permission "page.*" untuk semua halaman terdaftar.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return array_map(
            fn (string $key) => static::permissionFor($key),
            array_keys(static::pages())
        );
    }

    public static function permissionFor(string $pageKey): string
    {
        return 'page.' . $pageKey;
    }

    /**
     * Terjemahkan nama route menjadi permission halaman.
     * Contoh: "invoices.outstanding" => "page.invoices".
     */
    public static function permissionForRoute(?string $routeName): ?string
    {
        if (! $routeName) {
            return null;
        }

        $prefix = explode('.', $routeName)[0];

        return array_key_exists($prefix, static::pages())
            ? static::permissionFor($prefix)
            : null;
    }
}
