<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\Response;

/**
 * Sitemap XML publik untuk halaman utama dan katalog kursus berstatus published.
 */
class SitemapController extends Controller
{
    public function index(): Response
    {
        $staticUrls = [
            ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('courses'), 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => route('about'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => route('services.detail'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => route('testimonials'), 'changefreq' => 'weekly', 'priority' => '0.6'],
            ['loc' => route('faqs'), 'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => route('contact'), 'changefreq' => 'monthly', 'priority' => '0.5'],
        ];

        $courses = Course::query()
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->select(['slug', 'updated_at'])
            ->orderByDesc('updated_at')
            ->limit(1000)
            ->get();

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>'];
        $xml[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($staticUrls as $item) {
            $xml[] = '  <url>'
                .'<loc>'.e($item['loc']).'</loc>'
                .'<changefreq>'.$item['changefreq'].'</changefreq>'
                .'<priority>'.$item['priority'].'</priority>'
                .'</url>';
        }

        foreach ($courses as $course) {
            $lastmod = $course->updated_at?->toAtomString();
            $xml[] = '  <url>'
                .'<loc>'.e(route('courses.show', $course->slug)).'</loc>'
                .($lastmod ? '<lastmod>'.$lastmod.'</lastmod>' : '')
                .'<changefreq>weekly</changefreq>'
                .'<priority>0.8</priority>'
                .'</url>';
        }

        $xml[] = '</urlset>';

        return response(implode("\n", $xml)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
