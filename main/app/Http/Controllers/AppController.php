<?php

namespace App\Http\Controllers;

/** Makes the website installable on a phone. public/sw.js shows the offline page when there is no internet. */
class AppController extends Controller
{
    /** The shop, for customers. */
    public function manifest()
    {
        return $this->reply('/', t('app'), t('app'));
    }

    /** Each panel is its own app, so an installed one opens on the right page. */
    public function panelManifest(string $panel)
    {
        return $this->reply("/$panel", t("login.panels.$panel").' – '.t('app'), t("login.panels.$panel"));
    }

    public function offline()
    {
        return view('offline');
    }

    private function reply(string $start, string $name, string $short)
    {
        $icon = fn (string $file, int $size, string $purpose = 'any') => ['src' => "/images/app/$file.png", 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'id' => $start, 'name' => $name, 'short_name' => $short, 'lang' => 'bn', 'dir' => 'ltr',
            'start_url' => $start, 'scope' => '/', 'display' => 'standalone',
            'background_color' => '#F3F7F7', 'theme_color' => '#0F4C5C',
            'icons' => [$icon('icon-192', 192), $icon('icon-512', 512), $icon('maskable-512', 512, 'maskable')],
        ])->header('Content-Type', 'application/manifest+json');
    }
}
