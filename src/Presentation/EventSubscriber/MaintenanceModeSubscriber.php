<?php

declare(strict_types=1);

namespace App\Presentation\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Serves a static 503 page while var/maintenance.lock exists (toggled by the deploy
 * script around the var/cache/prod rebuild), instead of letting requests hit a
 * half-rebuilt container. Deliberately has no dependency beyond plain scalars so it
 * keeps working even when the rest of the container is in that half-rebuilt state.
 */
class MaintenanceModeSubscriber implements EventSubscriberInterface
{
    private const PAGE = <<<'HTML'
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <title>Site under maintenance</title>
            <style>
                body { font-family: sans-serif; text-align: center; padding: 4rem 1rem; }
                h1 { font-size: 1.5rem; }
            </style>
        </head>
        <body>
            <h1>We'll be back in a few minutes</h1>
            <p>The site is being updated. Please try again shortly.</p>
        </body>
        </html>
        HTML;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/maintenance.lock')]
        private readonly string $lockFilePath,
        #[Autowire('%env(MAINTENANCE_ALLOWED_IPS)%')]
        private readonly string $allowedIps = '',
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Priority high enough to run before routing, locale and security listeners.
        return [
            KernelEvents::REQUEST => [['onKernelRequest', 1000]],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !is_file($this->lockFilePath)) {
            return;
        }

        $clientIp = $event->getRequest()->getClientIp();

        if (null !== $clientIp && in_array($clientIp, $this->allowedIpList(), true)) {
            return;
        }

        $event->setResponse(new Response(self::PAGE, Response::HTTP_SERVICE_UNAVAILABLE, [
            'Retry-After' => '60',
        ]));
        $event->stopPropagation();
    }

    /**
     * @return string[]
     */
    private function allowedIpList(): array
    {
        if ('' === $this->allowedIps) {
            return [];
        }

        return array_map('trim', explode(',', $this->allowedIps));
    }
}
