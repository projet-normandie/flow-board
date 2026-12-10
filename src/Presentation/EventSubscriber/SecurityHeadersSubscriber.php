<?php

declare(strict_types=1);

namespace App\Presentation\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds browser security headers to every response. A header already set by a
 * controller (e.g. on attachment downloads) is left untouched.
 *
 * The CSP only holds directives that cannot break the current scripts and styles
 * (Vue, Quill, EasyAdmin): it blocks framing (clickjacking), plugins, <base>
 * hijacking and form submissions to other sites.
 */
class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    private const array HEADERS = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'",
    ];

    private const string HSTS = 'max-age=31536000';

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        foreach (self::HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        // Only in prod: HSTS on a local HTTPS dev server would stick in the browser.
        if ($this->environment === 'prod' && $event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', self::HSTS);
        }
    }
}
