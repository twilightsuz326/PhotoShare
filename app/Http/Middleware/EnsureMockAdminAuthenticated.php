<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMockAdminAuthenticated
{
    private const SESSION_USER_ID_KEY = 'mock_admin_user_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->get(config('mock_admin.session_key'), false)) {
            return new JsonResponse(['message' => 'Unauthenticated.'], 401);
        }

        $adminUser = $this->resolveAdminUser($request);
        if (!$adminUser || $adminUser->is_locked) {
            $this->clearAdminSession($request);
            return new JsonResponse(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }

    private function resolveAdminUser(Request $request): ?AdminUser
    {
        $adminUserId = (int) $request->session()->get(self::SESSION_USER_ID_KEY);
        if ($adminUserId > 0) {
            $user = AdminUser::query()->find($adminUserId);
            if ($user) {
                return $user;
            }
        }

        $sessionEmail = (string) $request->session()->get(config('mock_admin.session_email_key'), '');
        if ($sessionEmail === '') {
            return null;
        }

        return AdminUser::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($sessionEmail))])
            ->first();
    }

    private function clearAdminSession(Request $request): void
    {
        $request->session()->forget([
            config('mock_admin.session_key'),
            config('mock_admin.session_email_key'),
            self::SESSION_USER_ID_KEY,
        ]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
