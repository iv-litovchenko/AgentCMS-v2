<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

class NotFoundExceptionSubscriber implements EventSubscriberInterface
{
    private Environment $twig;

    public function __construct(Environment $twig)
    {
        $this->twig = $twig;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // После FrameworkBundle ErrorListener (-128), иначе в dev остаётся Symfony Exception.
            KernelEvents::EXCEPTION => ['onKernelException', -512],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $throwable = $event->getThrowable();
        if (!$throwable instanceof HttpExceptionInterface) {
            return;
        }

        if ($throwable->getStatusCode() !== 404) {
            return;
        }

        $message = 'Страница не найдена.';
        if ($throwable instanceof NotFoundHttpException) {
            $exceptionMessage = $throwable->getMessage();
            if ($exceptionMessage !== '' && $exceptionMessage !== 'Not Found') {
                if (str_starts_with($exceptionMessage, 'No route found')) {
                    $message = 'Страница не найдена.';
                } else {
                    $message = $exceptionMessage;
                }
            }
        } elseif ($throwable->getMessage() !== '') {
            $message = $throwable->getMessage();
        }

        try {
            $html = $this->twig->render('errors/not_found.html.twig', [
                'message' => $message,
            ]);
        } catch (\Throwable $renderException) {
            $safe = htmlspecialchars($message, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
            $html = '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>404</title></head><body>'
                . '<h1>404</h1><p>' . $safe . '</p></body></html>';
        }

        $event->setResponse(new Response($html, 404));
    }
}
