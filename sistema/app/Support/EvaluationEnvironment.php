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

        return self::isHomologationOrigin($request) && $request->server('IBUC_HOMOLOGATION_AUTHORIZED') === '1';
    }

    public static function examplesEnabled(): bool
    {
        return self::local() && config('structure.examples_enabled');
    }

    public static function isHomologationOrigin(Request $request): bool
    {
        return app()->environment('homologation') && self::enabled() && $request->isSecure()
            && $request->getSchemeAndHttpHost() === config('structure.homologation_origin');
    }

    private static function local(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
