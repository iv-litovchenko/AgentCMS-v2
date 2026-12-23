<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MobileCaptureController extends AbstractController
{
    #[Route('/m/capture/panel', name: 'mobile_capture_panel', methods: ['GET'], priority: 31)]
    public function capturePanel(): Response
    {
        return $this->renderCapture();
    }

    #[Route('/m/capture', name: 'mobile_capture', methods: ['GET'], priority: 30)]
    public function capture(): Response
    {
        return $this->renderCapture();
    }

    private function renderCapture(): Response
    {
        return $this->render('mobile/capture/index.html.twig');
    }
}