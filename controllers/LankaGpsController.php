<?php
/**
 * JCC.LK - LankaGPS Solutions (Traccar REST API) Controller
 *
 * Authenticates server-side ONLY (credentials never exposed to browser/customers),
 * pulls real-time device & position telemetry from server.lankagpssolutions.lk,
 * converts knots -> km/h and UTC -> Asia/Colombo, and stores rows in `gps_positions`.
 */

declare(strict_types=1);

class LankaGpsController
{
    public static function config(): array
    {
        return [
            'enabled'       => get_setting('traccar_enabled', '0') === '1',
            'base_url'      => rtrim(trim(get_setting('traccar_base_url', 'https://server.lankagpssolutions.lk')), '/'),
            'username'      => trim(get_setting('traccar_username', '')),
            'password'      => get_setting('traccar_password', ''),
            'cache_seconds' => max(10, min(300, (int)get_setting('traccar_cache_seconds', '10'))),
            'last_sync'     => get_setting('traccar_last_sync', ''),
            'last_error'    => get_setting('traccar_last_error', ''),
        ];
    }

    public static function isConfigured(): bool
    {
        $c = self::config();
        return $c['enabled'] && $c['base_url'] !== '' && $c['username'] !== '' && $c['password'] !== '';
    }

    private static function saveSetting(string $key, string $val): void
    {
        db()->prepare(
            "INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'gps')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        )->execute([$key, $val]);
    }

    private static function normalizeReg(string $reg): string
    {
        return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', $reg));
    }

    private static function apiGet(array $cfg, string $path): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'error' => 'PHP cURL extension missing.'];
        }
        $ch = curl_init($cfg['base_url'] . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $cfg['username'] . ':' . $cfg['password'],
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_USERAGENT      => 'JCC-ERP-GPS/1.0',
        ]);
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['ok' => false, 'code' => $code, 'error' => 'Connection failed: ' . $err];
        }
        if ($code === 401 || $code === 403) {
            return ['ok' => false, 'code' => $code, 'error' => 'LankaGPS login rejected. Check username/password in Admin GPS settings.'];
        }
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'code' => $code, 'error' => 'LankaGPS API returned HTTP ' . $code];
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'code' => $code, 'error' => 'Invalid JSON returned by LankaGPS server.'];
        }
        return ['ok' => true, 'code' => $code, 'data' => $decoded];
    }

    private static function toColomboTime(string $isoUtc): string
    {
        try {
            $dt = new DateTime($isoUtc);
            $dt->setTimezone(new DateTimeZone('Asia/Colombo'));
            return $dt->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return date('Y-m-d H:i:s');
        }
    }

    /**
     * Lightweight cached OpenStreetMap reverse-geocoding (3s max timeout, never breaks sync).
     */
    private static function reverseGeocode(float $lat, float $lng): ?string
    {
        try {
            $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=16&lat='
                . urlencode((string)$lat) . '&lon=' . urlencode((string)$lng);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_USERAGENT      => 'JCC-Lanka-Express-Tracker/1.0 (https://www.jcc.lk)',
            ]);
            $raw = (string)curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code !== 200 || $raw === '') {
                return null;
            }
            $data = json_decode($raw, true);
            $disp = trim((string)($data['display_name'] ?? ''));
            return $disp !== '' ? mb_substr($disp, 0, 250) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Syncs live Traccar positions into MySQL `gps_positions` when stale or forced.
     */
    public static function sync(bool $force = false): array
    {
        $cfg = self::config();
        if (!self::isConfigured()) {
            return ['ok' => false, 'skipped' => true, 'error' => 'LankaGPS integration is disabled or missing credentials.'];
        }

        if (!$force && $cfg['last_sync'] !== '') {
            $elapsed = time() - (int)strtotime($cfg['last_sync']);
            if ($elapsed >= 0 && $elapsed < $cfg['cache_seconds']) {
                return ['ok' => true, 'cached' => true, 'last_sync' => $cfg['last_sync'], 'updated' => 0];
            }
        }

        $devRes = self::apiGet($cfg, '/api/devices');
        if (!$devRes['ok']) {
            self::saveSetting('traccar_last_error', $devRes['error']);
            return $devRes;
        }
        $posRes = self::apiGet($cfg, '/api/positions');
        if (!$posRes['ok']) {
            self::saveSetting('traccar_last_error', $posRes['error']);
            return $posRes;
        }

        $devicesById = [];
        foreach ($devRes['data'] as $dev) {
            if (is_array($dev) && isset($dev['id'])) {
                $devicesById[(int)$dev['id']] = $dev;
            }
        }

        $buses = db()->query('SELECT id, bus_code, registration_no, gps_device_id FROM buses')->fetchAll();
        $updated = 0;
        $matched = [];

        foreach ($posRes['data'] as $pos) {
            if (!is_array($pos)) {
                continue;
            }
            $devId = (int)($pos['deviceId'] ?? 0);
            $dev = $devicesById[$devId] ?? null;
            if (!$dev) {
                continue;
            }
            $lat = $pos['latitude'] ?? null;
            $lng = $pos['longitude'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng)) {
                continue;
            }
            $lat = (float)$lat;
            $lng = (float)$lng;
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
                continue;
            }

            $imei = trim((string)($dev['uniqueId'] ?? ''));
            $nameNorm = self::normalizeReg((string)($dev['name'] ?? ''));

            $busId = 0;
            foreach ($buses as $b) {
                if ($imei !== '' && trim((string)($b['gps_device_id'] ?? '')) === $imei) {
                    $busId = (int)$b['id'];
                    break;
                }
                if ($nameNorm !== '' && str_contains(self::normalizeReg((string)$b['registration_no']), $nameNorm)) {
                    $busId = (int)$b['id'];
                    break;
                }
            }
            if ($busId <= 0) {
                continue;
            }

            if ($imei !== '') {
                db()->prepare("UPDATE buses SET gps_device_id = ? WHERE id = ? AND (gps_device_id IS NULL OR gps_device_id = '')")
                    ->execute([$imei, $busId]);
            }

            $fixIso = (string)($pos['fixTime'] ?? $pos['deviceTime'] ?? $pos['serverTime'] ?? '');
            $recordedAt = $fixIso !== '' ? self::toColomboTime($fixIso) : date('Y-m-d H:i:s');
            // Traccar returns speed in knots -> convert to km/h
            $speedKmh = is_numeric($pos['speed'] ?? null) ? round(((float)$pos['speed']) * 1.852, 2) : 0.0;
            $heading = is_numeric($pos['course'] ?? null) ? round((float)$pos['course'], 2) : null;
            $attrs = is_array($pos['attributes'] ?? null) ? $pos['attributes'] : [];
            $sats = is_numeric($attrs['sat'] ?? null) ? (int)$attrs['sat'] : null;
            $motion = !empty($attrs['motion']);
            $ignition = !empty($attrs['ignition']);
            $devStatus = trim((string)($dev['status'] ?? 'offline'));
            if ($motion || $speedKmh > 2) {
                $journeyStatus = 'moving';
            } elseif ($ignition) {
                $journeyStatus = 'idle';
            } else {
                $journeyStatus = 'parked';
            }

            $dupStmt = db()->prepare('SELECT id, location_text FROM gps_positions WHERE bus_id = ? AND recorded_at = ? LIMIT 1');
            $dupStmt->execute([$busId, $recordedAt]);
            $existing = $dupStmt->fetch();

            $locText = trim((string)($pos['address'] ?? ''));
            if ($locText === '' && !$existing) {
                // Only reverse-geocode on brand-new points so repeat syncs stay super fast
                $locText = self::reverseGeocode($lat, $lng) ?? '';
            } elseif ($locText === '' && $existing) {
                $locText = (string)($existing['location_text'] ?? '');
            }

            if (!$existing) {
                db()->prepare(
                    'INSERT INTO gps_positions (bus_id, device_id, latitude, longitude, speed_kmh, heading, journey_status, location_text, satellites, device_status, source, recorded_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $busId, $imei ?: null, $lat, $lng, $speedKmh, $heading, $journeyStatus,
                    $locText !== '' ? $locText : null, $sats, ucfirst($devStatus), 'lankagps', $recordedAt,
                ]);
                $updated++;
            }

            $matched[] = [
                'bus_id'        => $busId,
                'v_no'          => trim((string)($dev['name'] ?? '')),
                'latitude'      => $lat,
                'longitude'     => $lng,
                'speed_kmh'     => $speedKmh,
                'device_status' => ucfirst($devStatus),
                'recorded_at'   => $recordedAt,
            ];
        }

        $now = date('Y-m-d H:i:s');
        self::saveSetting('traccar_last_sync', $now);
        self::saveSetting('traccar_last_error', '');

        return ['ok' => true, 'cached' => false, 'last_sync' => $now, 'updated' => $updated, 'vehicles' => $matched];
    }
}
