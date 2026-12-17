<?php

namespace App\Service;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MobileCaptureUrlService
{
    private UrlGeneratorInterface $urlGenerator;

    public function __construct(UrlGeneratorInterface $urlGenerator)
    {
        $this->urlGenerator = $urlGenerator;
    }

    public function getCapturePageAbsoluteUrl(): string
    {
        return $this->urlGenerator->generate(
            'mobile_capture',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
    }
}