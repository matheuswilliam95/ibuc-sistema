<?php

namespace App\Support;

use Illuminate\Http\Request;

final class EvaluationEnvironment
{
    public static function enabled(): bool
    {
        return self::local() || (app()->environment('homologation')
            && config('structure.demo_enabled')
            && ! config('app.debug')
            && str_starts_with((string) config('structure.homologation_origin'), 'https://')
            && config('structure.homologation_origin') === rtrim((string) config('app.url'), '/'));
    }

    public static function allowsRequest(Request $request): bool
    {
        if (self::local()) {
            return in_array($request->ip(), ['127.0.0.1', '::1'], true);
        }

        return self::enabled() && $request->isSecure()
            && $request->getSchemeAndHttpHost() === config('structure.homologation_origin')
            && $request->server('IBUC_HOMOLOGATION_AUTHORIZED') === '1';
    }

    private static function local(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
