<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MobileCaptureUrlService
{
    private UrlGeneratorInterface $urlGenerator;

    private RequestStack $requestStack;

    private string $publicHttpsPort;

    private string $publicPreferredScheme;

    private string $mobileCapturePublicHost;

    private string $lanHostFile;

    public function __construct(
        UrlGeneratorInterface $urlGenerator,
        RequestStack $requestStack,
        string $publicHttpsPort,
        string $publicPreferredScheme,
        string $mobileCapturePublicHost,
        string $lanHostFile
    ) {
        $this->urlGenerator = $urlGenerator;
        $this->requestStack = $requestStack;
        $this->publicHttpsPort = $publicHttpsPort;
        $this->publicPreferredScheme = $publicPreferredScheme;
        $this->mobileCapturePublicHost = $mobileCapturePublicHost;
        $this->lanHostFile = $lanHostFile;
    }

    public function getCapturePageAbsoluteUrl(): string
    {
        $path = $this->urlGenerator->generate('mobile_capture');
        $request = $this->requestStack->getCurrentRequest();
        if ($request !== null) {
            $requestHost = $request->getHost();
            if (!$this->isLocalOnlyHost($requestHost)) {
                return $this->urlGenerator->generate(
                    'mobile_capture',
                    [],
                    UrlGeneratorInterface::ABSOLUTE_URL
                );
            }
        }

        $lanHost = $this->resolveLanHost();
        if ($lanHost !== '') {
            return $this->buildAbsoluteUrl($lanHost, $path);
        }

        return $this->urlGenerator->generate(
            'mobile_capture',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
    }

    public function isCaptureUrlLocalhostOnly(): bool
    {
        $url = $this->getCapturePageAbsoluteUrl();
        if (strpos($url, '://localhost') !== false) {
            return true;
        }
        if (strpos($url, '://127.0.0.1') !== false) {
            return true;
        }

        return false;
    }

    public function isCurrentRequestLocalOnlyHost(): bool
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return true;
        }

        return $this->isLocalOnlyHost($request->getHost());
    }

    private function resolveLanHost(): string
    {
        $fromEnv = trim($this->mobileCapturePublicHost);
        if ($fromEnv !== '') {
            return $this->normalizeHost($fromEnv);
        }

        $fromFile = $this->readLanHostFile();
        if ($fromFile !== '') {
            return $fromFile;
        }

        return '';
    }

    private function readLanHostFile(): string
    {
        $path = trim($this->lanHostFile);
        if ($path === '') {
            return '';
        }
        if (!is_readable($path)) {
            return '';
        }

        $raw = file_get_contents($path);
        if (!is_string($raw)) {
            return '';
        }

        $line = trim($raw);
        if ($line === '') {
            return '';
        }

        return $this->normalizeHost($line);
    }

    private function normalizeHost(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (strpos($trimmed, '://') !== false) {
            $parts = parse_url($trimmed);
            if (!is_array($parts)) {
                return '';
            }
            if (isset($parts['host']) && is_string($parts['host'])) {
                return trim($parts['host']);
            }

            return '';
        }

        $hostOnly = $trimmed;
        $slashPos = strpos($hostOnly, '/');
        if ($slashPos !== false) {
            $hostOnly = substr($hostOnly, 0, $slashPos);
        }

        return trim($hostOnly);
    }

    private function buildAbsoluteUrl(string $host, string $path): string
    {
        $scheme = $this->publicPreferredScheme;
        if ($scheme === '') {
            $scheme = 'https';
        }

        $url = $scheme . '://' . $host;
        $port = trim($this->publicHttpsPort);
        if ($port !== '' && $port !== '443') {
            $url .= ':' . $port;
        }

        if ($path !== '' && $path[0] !== '/') {
            $url .= '/';
        }
        $url .= $path;

        return $url;
    }

    private function isLocalOnlyHost(string $host): bool
    {
        $normalized = strtolower(trim($host));
        if ($normalized === 'localhost') {
            return true;
        }
        if ($normalized === '127.0.0.1') {
            return true;
        }
        if ($normalized === '::1') {
            return true;
        }

        return false;
    }
}