<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Autentikasi Diperlukan',
                'status' => 401,
                'detail' => 'Anda harus login dan menyertakan Authorization Bearer Token untuk mengakses endpoint ini.',
            ], 401);
        }

        if (! in_array($user->role, $roles, true)) {
            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Akses Ditolak (Forbidden)',
                'status' => 403,
                'detail' => "Pengguna '{$user->name}' dengan role '{$user->role}' tidak memiliki hak akses ke endpoint ini. Hak akses yang diizinkan: ".implode(', ', $roles).'.',
                'role_pengguna' => $user->role,
                'role_diizinkan' => $roles,
            ], 403);
        }

        return $next($request);
    }
}
