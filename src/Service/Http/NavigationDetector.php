<?php declare(strict_types=1);

namespace App\Service\Http;

use Symfony\Component\HttpFoundation\Request;

final readonly class NavigationDetector
{
    public function isNavigation(Request $request): bool
    {
        $fetchDestination = $request->headers->get('Sec-Fetch-Dest');
        if ($fetchDestination !== null) {
            return $fetchDestination === 'document';
        }

        return str_contains((string) $request->headers->get('Accept', ''), 'text/html');
    }
}
