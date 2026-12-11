<?php
declare(strict_types=1);

final class GoLiveGate {
    /**
     * @param array<int,array<string,mixed>> $devices
     * @param array<int,array<string,mixed>> $routes
     * @return array{ready:bool,ready_android_count:int,enabled_route_count:int,healthy_route_count:int,distinct_route_device_count:int,duplicate_endpoints:array<string,array<int,string>>,errors:array<int,string>}
     */
    public static function evaluate(array $devices, array $routes, int $now, int $heartbeatTtl, int $requiredRoutes = 10): array {
        $readyAndroid = [];
        foreach ($devices as $device) {
            if (strtoupper((string)($device['source_type'] ?? '')) !== 'ANDROID') continue;
            if ((int)($device['active'] ?? 0) !== 1) continue;
            $heartbeat = trim((string)($device['last_heartbeat_at'] ?? ''));
            $ts = $heartbeat !== '' ? (strtotime($heartbeat . ' UTC') ?: 0) : 0;
            if ($ts > 0 && ($now - $ts) <= $heartbeatTtl && ($now - $ts) >= -300) {
                $readyAndroid[(int)($device['id'] ?? 0)] = true;
            }
        }

        $enabled = [];
        $healthy = [];
        $endpointMap = [];
        foreach ($routes as $route) {
            if ((int)($route['enabled'] ?? 0) !== 1 || (int)($route['route_enabled'] ?? 0) !== 1) continue;
            $enabled[] = $route;
            $deviceId = (int)($route['sms_device_row_id'] ?? 0);
            $last4 = trim((string)($route['route_account_last4'] ?? ''));
            $isHealthy = $deviceId > 0
                && isset($readyAndroid[$deviceId])
                && (int)($route['sms_device_active'] ?? 0) === 1
                && (int)($route['sms_device_health_ok'] ?? 0) === 1
                && strtoupper((string)($route['sms_device_source_type'] ?? '')) === 'ANDROID'
                && preg_match('/^\d{4}$/', $last4) === 1;
            if (!$isHealthy) continue;
            $healthy[] = $route;
            $endpoint = $deviceId . '|' . $last4;
            $endpointMap[$endpoint][] = (string)($route['code'] ?? ('route-' . ($route['id'] ?? '?')));
        }

        $duplicates = array_filter($endpointMap, static fn(array $names): bool => count($names) > 1);
        $distinctRouteDevices = [];
        foreach ($healthy as $route) {
            $distinctRouteDevices[(int)($route['sms_device_row_id'] ?? 0)] = true;
        }
        unset($distinctRouteDevices[0]);
        $errors = [];
        if (count($readyAndroid) < $requiredRoutes) $errors[] = "Need at least {$requiredRoutes} READY Android SIM routes; found " . count($readyAndroid) . '.';
        if (count($enabled) !== $requiredRoutes) $errors[] = "Need exactly {$requiredRoutes} enabled QR routes for this 5-phone/10-SIM rollout; found " . count($enabled) . '.';
        if (count($healthy) !== $requiredRoutes) $errors[] = "Need exactly {$requiredRoutes} healthy QR routes; found " . count($healthy) . '.';
        if (count($distinctRouteDevices) !== $requiredRoutes) $errors[] = "Need {$requiredRoutes} distinct Android SIM device rows across healthy QR routes; found " . count($distinctRouteDevices) . '.';
        if ($duplicates) $errors[] = 'Duplicate physical SMS-device/account endpoints are mapped to multiple QR routes.';

        return [
            'ready' => !$errors,
            'ready_android_count' => count($readyAndroid),
            'enabled_route_count' => count($enabled),
            'healthy_route_count' => count($healthy),
            'distinct_route_device_count' => count($distinctRouteDevices),
            'duplicate_endpoints' => $duplicates,
            'errors' => $errors,
        ];
    }
}
