<?php

namespace App\Http;

use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ErrorController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * Подмена error_controller: для 404 всегда наш шаблон, даже при APP_DEBUG=1.
 */
class CmsErrorController
{
    private Environment $twig;

    private ErrorController $symfonyErrorController;

    public function __construct(Environment $twig, ErrorController $symfonyErrorController)
    {
        $this->twig = $twig;
        $this->symfonyErrorController = $symfonyErrorController;
    }

    public function __invoke(\Throwable $exception): Response
    {
        $statusCode = $this->resolveStatusCode($exception);
        if ($statusCode !== 404) {
            return $this->symfonyErrorController->__invoke($exception);
        }

        $message = $this->resolve404Message($exception);

        try {
            $html = $this->twig->render('errors/not_found.html.twig', [
                'message' => $message,
            ]);
        } catch (\Throwable $renderException) {
            $html = $this->minimal404Html($message);
        }

        return new Response($html, 404);
    }

    private function resolveStatusCode(\Throwable $exception): int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }

        if ($exception instanceof FlattenException) {
            return $exception->getStatusCode();
        }

        return 500;
    }

    private function resolve404Message(\Throwable $exception): string
    {
        $message = 'Страница не найдена.';
        if ($exception instanceof NotFoundHttpException) {
            $exceptionMessage = $exception->getMessage();
            if ($exceptionMessage !== '' && $exceptionMessage !== 'Not Found') {
                if (str_starts_with($exceptionMessage, 'No route found')) {
                    $message = 'Страница не найдена.';
                } else {
                    $message = $exceptionMessage;
                }
            }
        } elseif ($exception instanceof HttpExceptionInterface) {
            $exceptionMessage = $exception->getMessage();
            if ($exceptionMessage !== '' && $exceptionMessage !== 'Not Found') {
                $message = $exceptionMessage;
            }
        } elseif ($exception->getMessage() !== '') {
            $message = $exception->getMessage();
        }

        return $message;
    }

    private function minimal404Html(string $message): string
    {
        $safe = htmlspecialchars($message, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        return '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>404</title></head><body>'
            . '<h1>404</h1><p>' . $safe . '</p></body></html>';
    }
}