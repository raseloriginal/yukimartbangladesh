<?php

namespace App\Http\Controllers;

/** Makes the website installable on a phone. public/sw.js shows the offline page when there is no internet. */
class AppController extends Controller
{
    /** The panels: one app for everyone who logs in. */
    public function manifest()
    {
        return $this->reply(t('app'), '/', t('app'));
    }

    /** A customer installs the shop, not the login page. */
    public function shopManifest()
    {
        return $this->reply(app('shop')->name, '/'.app('shop')->slug, app('shop')->name);
    }

    public function offline()
    {
        return view('offline');
    }

    private function reply(string $name, string $start, string $short)
    {
        $icon = fn (string $file, int $size, string $purpose = 'any') => ['src' => "/images/app/$file.png", 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'id' => $start, 'name' => $name, 'short_name' => $short, 'lang' => 'bn', 'dir' => 'ltr',
            'start_url' => $start, 'scope' => $start, 'display' => 'standalone',
            'background_color' => '#F3F7F7', 'theme_color' => '#0F4C5C',
            'icons' => [$icon('icon-192', 192), $icon('icon-512', 512), $icon('maskable-512', 512, 'maskable')],
        ])->header('Content-Type', 'application/manifest+json');
    }
}
