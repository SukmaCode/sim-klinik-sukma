<?php

namespace App\Modules\Billing\Cloud\Http\Middleware;

use App\Modules\Billing\Cloud\Models\ServiceClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCloudServiceClient
{
    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        $rawKey = trim((string) $request->header('X-Clinic-Client-Key', ''));
        if ($rawKey === '') {
            return response()->json(['message' => 'Header X-Clinic-Client-Key wajib disertakan.'], 401);
        }

        $keyHash = hash('sha256', $rawKey);

        $client = ServiceClient::query()
            ->with('clinic')
            ->where('api_key_hash', $keyHash)
            ->where('is_active', true)
            ->first();

        if (! $client || ! $client->clinic || ! $client->clinic->is_active) {
            return response()->json(['message' => 'Kredensial klien cloud tidak valid atau nonaktif.'], 401);
        }

        if ($client->expires_at && $client->expires_at->isPast()) {
            return response()->json(['message' => 'Kredensial klien cloud telah kedaluwarsa.'], 401);
        }

        if ($requiredScope !== null && ! $client->hasScope($requiredScope)) {
            return response()->json(['message' => "Scope '{$requiredScope}' tidak diizinkan untuk klien ini."], 403);
        }

        $client->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('cloud_client', $client);
        $request->attributes->set('cloud_clinic', $client->clinic);

        return $next($request);
    }
}
