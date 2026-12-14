<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class PageRenderStatsSubscriber implements EventSubscriberInterface
{
    public const REQUEST_STARTED_AT = 'cms.page_render_started_at';

    public const PLACEHOLDER_SIZE = '__ACMS_STAT_SIZE__';

    public const PLACEHOLDER_TIME = '__ACMS_STAT_TIME__';

    public const PLACEHOLDER_LINES = '__ACMS_STAT_LINES__';

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 4096],
            KernelEvents::RESPONSE => ['onKernelResponse', -128],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $event->getRequest()->attributes->set(self::REQUEST_STARTED_AT, microtime(true));
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        if (!$this->isHtmlDocumentResponse($response)) {
            return;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return;
        }

        if (strpos($content, self::PLACEHOLDER_SIZE) === false) {
            return;
        }

        $request = $event->getRequest();
        $startedAt = $request->attributes->get(self::REQUEST_STARTED_AT);
        if (!is_float($startedAt)) {
            $startedAt = microtime(true);
        }

        $durationMs = (microtime(true) - $startedAt) * 1000.0;
        $lineCount = substr_count($content, "\n") + 1;
        if ($lineCount < 1) {
            $lineCount = 1;
        }

        $content = str_replace(self::PLACEHOLDER_TIME, $this->formatDurationMs($durationMs), $content);
        $content = str_replace(self::PLACEHOLDER_LINES, $this->formatGroupedInteger($lineCount), $content);
        $content = str_replace(self::PLACEHOLDER_SIZE, $this->formatBytes(strlen($content)), $content);

        $response->setContent($content);
    }

    private function isHtmlDocumentResponse(Response $response): bool
    {
        $contentType = $response->headers->get('Content-Type', '');
        if ($contentType !== '' && stripos($contentType, 'text/html') !== false) {
            return true;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return false;
        }

        if (strncmp($content, '<!DOCTYPE', 9) === 0) {
            return true;
        }

        if (strncmp($content, '<html', 5) === 0) {
            return true;
        }

        return false;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return (string) $bytes . ' B';
        }

        if ($bytes < 1048576) {
            $kib = $bytes / 1024.0;

            return number_format($kib, 1, '.', '') . ' KiB';
        }

        $mib = $bytes / 1048576.0;

        return number_format($mib, 2, '.', '') . ' MiB';
    }

    private function formatGroupedInteger(int $value): string
    {
        return number_format($value, 0, '.', ' ');
    }

    private function formatDurationMs(float $durationMs): string
    {
        if ($durationMs < 1000.0) {
            return number_format($durationMs, 0, '.', '') . ' ms';
        }

        $seconds = $durationMs / 1000.0;

        return number_format($seconds, 2, '.', '') . ' s';
    }
}