<?php

declare(strict_types=1);

namespace App\Presentation\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LocaleController extends AbstractController
{
    private const array SUPPORTED_LOCALES = ['en', 'fr'];

    #[Route('/locale/{locale}', name: 'app_switch_locale', methods: ['GET'])]
    public function switchLocale(string $locale, Request $request): Response
    {
        if (in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $request->getSession()->set('_locale', $locale);
        }

        return $this->redirect($this->sameSiteReferer($request) ?? '/');
    }

    /**
     * The Referer, only when it points back to this site: a relative path, or an
     * absolute http(s) URL on the current host.
     */
    private function sameSiteReferer(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        if ($referer === null || $referer === '') {
            return null;
        }

        if (str_starts_with($referer, '/') && !str_starts_with($referer, '//') && !str_starts_with($referer, '/\\')) {
            return $referer;
        }

        $parts = parse_url($referer);
        $isSameHost = \is_array($parts)
            && \in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && ($parts['host'] ?? null) === $request->getHost();

        return $isSameHost ? $referer : null;
    }
}
