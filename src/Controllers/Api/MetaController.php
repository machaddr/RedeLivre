<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;

final class MetaController extends ApiController
{
    public function handlePreflight(Request $request, array $params = []): Response
    {
        return parent::preflight();
    }

    public function fallback(Request $request, array $params = []): Response
    {
        return $this->notFound('Endpoint not found.');
    }

    public function locales(Request $request, array $params = []): Response
    {
        $translator = $this->app->translator();
        $locales = [];
        foreach ($translator->supportedLocales() as $code => $label) {
            $locales[] = [
                'code' => $code,
                'label' => $label,
            ];
        }

        return $this->json([
            'locales' => $locales,
            'default' => $this->app->config('app.default_locale', 'en'),
        ]);
    }

    public function timezones(Request $request, array $params = []): Response
    {
        $user = $this->authenticateOptional($request);
        if ($user instanceof Response) {
            $user = null;
        }
        $timezones = \RedeLivre\Support\Timezones::all();
        $defaultTimezone = $this->app->config('app.default_timezone', 'UTC');
        $activeTimezone = $defaultTimezone;
        if ($user && !empty($user['user']['timezone'])) {
            $activeTimezone = $user['user']['timezone'];
        } elseif ($request->header('X-Timezone')) {
            $candidate = trim((string)$request->header('X-Timezone'));
            if (\RedeLivre\Support\Timezones::isValid($candidate)) {
                $activeTimezone = $candidate;
            }
        }

        return $this->json([
            'timezones' => $timezones,
            'default' => $defaultTimezone,
            'active' => \RedeLivre\Support\Timezones::resolve($activeTimezone, $defaultTimezone),
        ]);
    }
}
