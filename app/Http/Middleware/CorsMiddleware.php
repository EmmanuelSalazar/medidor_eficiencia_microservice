<?php

namespace App\Http\Middleware;

use Closure;

class CorsMiddleware
{
    public function handle($request, Closure $next)
    {
        // Si la solicitud es OPTIONS (el preflight), respondemos con los headers CORS
        if ($request->isMethod('OPTIONS')) {
            return response('', 200)
                ->header('Access-Control-Allow-Origin', '*') // Permite cualquier dominio
                ->header('Access-Control-Allow-Methods', 'POST, GET, OPTIONS, PUT, DELETE') // Métodos permitidos
                ->header('Access-Control-Allow-Headers', 'Content-Type, X-Auth-Token, Origin, Authorization');
        }

        // Para cualquier otra solicitud (POST, GET, etc.), adjuntamos los headers CORS
        $response = $next($request);
        return $response
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'POST, GET, OPTIONS, PUT, DELETE')
            ->header('Access-Control-Allow-Headers', 'Content-Type, X-Auth-Token, Origin, Authorization');
    }
}