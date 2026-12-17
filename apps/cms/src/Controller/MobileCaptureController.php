<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MobileCaptureController extends AbstractController
{
    #[Route('/m/capture', name: 'mobile_capture', methods: ['GET'], priority: 30)]
    public function capture(): Response
    {
        return $this->render('mobile/capture/index.html.twig');
    }
}