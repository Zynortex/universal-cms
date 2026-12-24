<?php

namespace App\Http\Controllers;

use App\Cms\Sitemap;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SitemapController
{
    /** Весь список одним файлом, а на большом сайте оглавление: его части открываются по адресу /sitemap.xml?part=... */
    public function __invoke(Request $request, Sitemap $sitemap): Response
    {
        $part = $request->query('part');

        if (is_string($part) && $part !== '') {
            $urls = $sitemap->part($part);
            abort_if($urls === [], 404);
        } elseif ($parts = $sitemap->parts()) {
            return $this->xml('cms.sitemap-index', ['parts' => $parts]);
        }

        return $this->xml('cms.sitemap', ['urls' => $urls ?? $sitemap->all()]);
    }

    /** @param  array<string, mixed>  $data */
    protected function xml(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
