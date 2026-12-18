<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class WebAppManifestController extends AbstractController
{
    #[Route('/site.webmanifest', name: 'web_app_manifest', methods: ['GET'], priority: 40)]
    public function manifest(): Response
    {
        $title = trim((string) $this->getParameter('app.cms_site_title'));
        if ($title === '') {
            $title = 'Agent CMS';
        }

        $shortName = $title;
        if (strlen($shortName) > 12) {
            $shortName = 'CMS';
        }

        $payload = [
            'name' => $title,
            'short_name' => $shortName,
            'start_url' => '/m/capture',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#fafafa',
            'theme_color' => '#fafafa',
            'lang' => 'ru',
            'icons' => [
                [
                    'src' => '/favicon.png',
                    'sizes' => '32x32',
                    'type' => 'image/png',
                ],
                [
                    'src' => '/apple-touch-icon.png',
                    'sizes' => '180x180',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/pwa-icon-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/pwa-icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
            ],
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Response($json, Response::HTTP_OK, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    #[Route('/sw.js', name: 'pwa_service_worker', methods: ['GET'], priority: 40)]
    public function serviceWorker(): BinaryFileResponse
    {
        $projectDir = (string) $this->getParameter('kernel.project_dir');
        $path = $projectDir . '/public/sw.js';
        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'sw.js');
        $response->headers->set('Content-Type', 'application/javascript; charset=utf-8');
        $response->headers->set('Service-Worker-Allowed', '/');
        $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');

        return $response;
    }
}