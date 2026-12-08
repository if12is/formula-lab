<?php

namespace App\Support\Access;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The one way the app says 403: a page visit gets the refusal screen in the app's own look, a data request gets JSON. Used by field visibility (U-07) and area access (U-01). */
final class ForbiddenResponse
{
    public static function make(Request $request, string $message): SymfonyResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse(['message' => $message], 403);
        }

        return Inertia::render('Errors/Forbidden', ['message' => $message])->toResponse($request)->setStatusCode(403);
    }
}
